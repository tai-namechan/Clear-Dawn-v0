<?php

namespace App\Http\Controllers\Yoyu;

use App\Domain\Connectors\Calendar\CalendarSyncCoordinator;
use App\Domain\Connectors\Google\GoogleCalendarConnectionService;
use App\Domain\Kioku\Models\Connector;
use App\Domain\Yoyu\Services\YoyuPreferenceService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Yoyu\UpdateYoyuTravelLeadRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use Laravel\Socialite\Two\User as OAuthUser;
use Throwable;

/**
 * ヨユウの設定画面（移動時間・Google カレンダー連携）。
 *
 * 連携の保存・解除の業務処理は GoogleCalendarConnectionService が持ち、
 * ここは Google との往復と画面への受け渡しだけを担当する。
 */
class CalendarConnectionController extends Controller
{
    /**
     * ヨユウの設定画面（移動時間の余白・カレンダー連携の状態）を表示する。
     */
    public function settings(Request $request, YoyuPreferenceService $preferences): Response
    {
        $connector = $this->connectorFor($request);

        return Inertia::render('Yoyu/Settings', [
            'calendarConnection' => $this->connectionProps($connector),
            'googleEnabled' => (bool) config('services.google.calendar_enabled'),
            'travelLead' => $preferences->travelLeadFor($request->user()),
        ]);
    }

    /**
     * 予定の前の支度・余白の時間を保存する。
     */
    public function updateTravelLead(
        UpdateYoyuTravelLeadRequest $request,
        YoyuPreferenceService $preferences,
    ): RedirectResponse {
        $data = $request->validated();
        $preferences->upsertTravelLead(
            $request->user(),
            (int) $data['prep_minutes'],
            (int) $data['buffer_minutes'],
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => '支度・余白時間を保存しました。']);

        return redirect()->route('yoyu.settings');
    }

    /**
     * Google の認可画面へ送る（カレンダーの読み取り権限、更新用トークンを求める）。
     */
    public function connect(Request $request): RedirectResponse
    {
        abort_unless((bool) config('services.google.calendar_enabled'), 404);

        $driver = Socialite::driver('google');
        abort_unless($driver instanceof AbstractProvider, 500);

        return $driver
            ->scopes([GoogleCalendarConnectionService::CALENDAR_SCOPE])
            ->with([
                'access_type' => 'offline',
                'prompt' => 'consent select_account',
                'include_granted_scopes' => 'true',
            ])
            ->redirect();
    }

    /**
     * Google からの戻り先。OAuth の結果を保存して同期を始める。
     * キャンセル・権限不足・更新用トークンなしは、設定画面に理由を出して戻す。
     */
    public function callback(Request $request, GoogleCalendarConnectionService $connections): RedirectResponse
    {
        abort_unless((bool) config('services.google.calendar_enabled'), 404);

        try {
            /** @var OAuthUser $oauthUser */
            $oauthUser = Socialite::driver('google')->user();
        } catch (Throwable) {
            // 拒否・state 不一致。Google 側の詳細は画面に出さない。
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Google連携がキャンセルされました。']);

            return redirect()->route('yoyu.settings');
        }

        if (! $connections->calendarScopeGranted($oauthUser)) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'カレンダーの読み取り権限が許可されませんでした。']);

            return redirect()->route('yoyu.settings');
        }

        $connector = $connections->connect($request->user(), $oauthUser);

        Inertia::flash('toast', $connector === null
            ? ['type' => 'error', 'message' => 'Googleから更新用トークンを取得できませんでした。もう一度接続してください。']
            : ['type' => 'success', 'message' => 'Googleカレンダーを接続しました。同期しています…']);

        return redirect()->route('yoyu.settings');
    }

    /**
     * カレンダーの同期をすぐに始める。
     */
    public function sync(Request $request, CalendarSyncCoordinator $coordinator): RedirectResponse
    {
        $dispatched = $coordinator->forceSync($request->user());

        Inertia::flash('toast', $dispatched
            ? ['type' => 'success', 'message' => '同期を開始しました。']
            : ['type' => 'info', 'message' => 'Googleカレンダーが接続されていません。']);

        return redirect()->route('yoyu.settings');
    }

    /**
     * 接続解除を始める（実際の解除はジョブで行う）。
     */
    public function disconnect(Request $request, GoogleCalendarConnectionService $connections): RedirectResponse
    {
        $connector = $this->connectorFor($request);

        if ($connector !== null) {
            $connections->disconnect($connector);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Googleカレンダーの接続を解除しています…']);

        return redirect()->route('yoyu.settings');
    }

    private function connectorFor(Request $request): ?Connector
    {
        return Connector::query()
            ->withoutUserScope()
            ->where('user_id', $request->user()->id)
            ->where('source_type', Connector::SOURCE_GOOGLE_CALENDAR)
            ->first();
    }

    /**
     * @return array<string, mixed>|null
     */
    private function connectionProps(?Connector $connector): ?array
    {
        if ($connector === null) {
            return null;
        }

        return [
            'status' => $connector->status,
            'account_email' => $connector->external_account_email,
            'last_synced_at' => $connector->last_synced_at?->toIso8601String(),
            'last_error_code' => $connector->last_error_code,
        ];
    }
}
