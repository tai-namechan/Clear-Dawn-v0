<?php

namespace App\Domain\Connectors\Google;

use App\Domain\Connectors\ConnectorStatus;
use App\Domain\Connectors\Jobs\DisconnectGoogleCalendarJob;
use App\Domain\Connectors\Jobs\SyncGoogleCalendarJob;
use App\Domain\Kioku\Models\Connector;
use App\Domain\Yoyu\Models\YoyuCalendarEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Socialite\Two\User as OAuthUser;

/**
 * Google カレンダー連携の接続（OAuth の結果の保存）と解除。
 *
 * 連携は利用者ごとに1行（connectors）。接続・解除のたびに connection_version（世代）を進め、
 * 実行中の同期・解除ジョブが古い世代なら何も書き込まずに終わるようにする。
 */
final class GoogleCalendarConnectionService
{
    /** 予定の読み取りに必要な権限。 */
    public const CALENDAR_SCOPE = 'https://www.googleapis.com/auth/calendar.readonly';

    /** Google がトークンの有効期限を返さなかったときに仮定する秒数。 */
    private const DEFAULT_TOKEN_LIFETIME_SECONDS = 3600;

    /**
     * OAuth で許可された権限に、予定の読み取りが含まれるか。
     * Google が権限を返さなかった場合は true（トークンの有効性は同期時に確かめる）。
     */
    public function calendarScopeGranted(OAuthUser $oauthUser): bool
    {
        $scopes = $this->stringList($oauthUser->approvedScopes, []);

        return $scopes === [] || in_array(self::CALENDAR_SCOPE, $scopes, true);
    }

    /**
     * OAuth の結果を保存し、同期ジョブを投入する。
     *
     * - 同じ Google アカウントで繋ぎ直したときは、予定のキャッシュと更新用トークンを引き継ぐ。
     * - 別のアカウントに切り替えたときは、前のアカウントのキャッシュとトークンを消す。
     * - 更新用トークンが手に入らないときは、裏で同期できないため「再認可が必要」のエラー状態で保存し、
     *   null を返す（同期ジョブは投入しない）。
     *
     * @return Connector|null 同期を始めた連携。更新用トークンが無く同期できないときは null
     */
    public function connect(User $user, OAuthUser $oauthUser): ?Connector
    {
        $externalId = (string) $oauthUser->getId();
        // Socialite の PHPDoc の型は楽観的なので、Google から来た値は信用しない。
        $refreshToken = $this->nullableString($oauthUser->refreshToken ?: null);

        $connector = DB::transaction(function () use ($user, $oauthUser, $externalId, $refreshToken): ?Connector {
            $existing = Connector::query()
                ->withoutUserScope()
                ->where('user_id', $user->id)
                ->where('source_type', Connector::SOURCE_GOOGLE_CALENDAR)
                ->lockForUpdate()
                ->first();

            $sameAccount = $existing !== null && $existing->external_account_id === $externalId;

            // OAuth で書き込むたびに世代を進め、前の世代の同期・解除ジョブを無効にする。
            $nextVersion = $existing === null ? 1 : $existing->nextConnectionVersion();

            if ($existing !== null && ! $sameAccount) {
                // アカウントの切り替え: 前のアカウントのキャッシュとトークンはもう使えない。
                YoyuCalendarEvent::query()
                    ->withoutUserScope()
                    ->where('connector_id', $existing->id)
                    ->delete();
                $existing->update(['refresh_token' => null]);
            }

            $effectiveRefresh = $refreshToken ?? ($sameAccount ? $existing->refresh_token : null);

            // アカウントを切り替えたら同期の鮮度もリセットする（同じアカウントならキャッシュを残す）。
            $freshnessReset = $sameAccount ? [] : [
                'last_synced_at' => null,
                'last_sync_attempt_at' => null,
            ];

            $key = ['user_id' => $user->id, 'source_type' => Connector::SOURCE_GOOGLE_CALENDAR];

            if ($effectiveRefresh === null) {
                Connector::query()->withoutUserScope()->updateOrCreate($key, [
                    'external_account_id' => $externalId,
                    'external_account_email' => $oauthUser->getEmail(),
                    'access_token' => null,
                    'refresh_token' => null,
                    'token_expires_at' => null,
                    'status' => ConnectorStatus::Error->value,
                    'connection_version' => $nextVersion,
                    'last_error_code' => 'reauthorization_required',
                    'last_error_at' => now(),
                    ...$freshnessReset,
                ]);

                return null;
            }

            return Connector::query()->withoutUserScope()->updateOrCreate($key, [
                'external_account_id' => $externalId,
                'external_account_email' => $oauthUser->getEmail(),
                'access_token' => $oauthUser->token,
                'refresh_token' => $effectiveRefresh,
                'token_expires_at' => now()->addSeconds($this->positiveIntOr($oauthUser->expiresIn, self::DEFAULT_TOKEN_LIFETIME_SECONDS)),
                'scopes' => $this->stringList($oauthUser->approvedScopes, [self::CALENDAR_SCOPE]),
                'status' => ConnectorStatus::Syncing->value,
                'connection_version' => $nextVersion,
                'last_error_code' => null,
                'last_error_at' => null,
                ...$freshnessReset,
            ]);
        });

        if ($connector !== null) {
            SyncGoogleCalendarJob::dispatch($connector->id, (int) $connector->connection_version);
        }

        return $connector;
    }

    /**
     * 接続解除を始める（実際のトークン失効とキャッシュ削除はジョブで行う）。
     *
     * 世代を進めて解除中にすることで、実行中の同期が解除後に状態・トークン・キャッシュを
     * 書き戻せないようにする。すでに解除中、または別の操作で世代が変わっていれば何もしない。
     */
    public function disconnect(Connector $connector): void
    {
        $version = (int) $connector->connection_version;
        $nextVersion = $version + 1;

        $updated = Connector::query()
            ->withoutUserScope()
            ->whereKey($connector->id)
            ->where('status', '!=', ConnectorStatus::Revoking->value)
            ->where('connection_version', $version)
            ->update([
                'status' => ConnectorStatus::Revoking->value,
                'connection_version' => $nextVersion,
            ]);

        if ($updated === 1) {
            DisconnectGoogleCalendarJob::dispatch($connector->id, $nextVersion);
        }
    }

    /**
     * 空でない文字列ならその値、それ以外は null。
     */
    private function nullableString(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * 正の整数ならその値、それ以外は既定値。
     */
    private function positiveIntOr(mixed $value, int $default): int
    {
        return is_int($value) && $value > 0 ? $value : $default;
    }

    /**
     * 文字列だけを取り出した配列。配列でない・文字列が1つも無いときは既定値。
     *
     * @param  list<string>  $default
     * @return list<string>
     */
    private function stringList(mixed $value, array $default): array
    {
        if (! is_array($value)) {
            return $default;
        }

        $strings = array_values(array_filter($value, fn ($item): bool => is_string($item)));

        return $strings === [] ? $default : $strings;
    }
}
