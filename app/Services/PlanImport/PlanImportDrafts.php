<?php

namespace App\Services\PlanImport;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * プレビューで読んだ計画を、登録まで利用者ごとに 30 分だけ保存する（同じファイルをもう一度送らせない）。
 * 鍵に利用者の ID を含めるので、ほかの利用者の下書きは読めない。
 *
 * プレビューを表示するたびに、そのとき見せた登録先（ImportPlanService::targetSnapshot）も覚える。期限は読み込んだときから数える。
 */
final class PlanImportDrafts
{
    public const TTL_MINUTES = 30;

    /**
     * @param  array{plan: array<mixed>|null, errors: list<string>, warnings: list<string>, target?: array<string, mixed>|null}  $draft  plan は検証を通った JSON（通らなければ null）。warnings は保存されない項目、target はプレビューで見せた登録先
     */
    public function put(User $user, array $draft): string
    {
        $token = Str::random(40);
        $expiresAt = CarbonImmutable::now()->addMinutes(self::TTL_MINUTES);
        Cache::put($this->key($user, $token), [...$draft, 'expiresAt' => $expiresAt->getTimestamp()], $expiresAt);

        return $token;
    }

    /**
     * @return array{plan: array<mixed>|null, errors: list<string>, warnings: list<string>, target: array<string, mixed>|null}|null 期限切れ・知らない token なら null
     */
    public function get(User $user, string $token): ?array
    {
        $draft = Cache::get($this->key($user, $token));

        if (! is_array($draft) || ! array_key_exists('plan', $draft) || ! is_array($draft['errors'] ?? null)) {
            return null;
        }

        return [
            'plan' => is_array($draft['plan']) ? $draft['plan'] : null,
            'errors' => array_values(array_filter($draft['errors'], 'is_string')),
            'warnings' => is_array($draft['warnings'] ?? null) ? array_values(array_filter($draft['warnings'], 'is_string')) : [],
            'target' => is_array($draft['target'] ?? null) ? $draft['target'] : null,
        ];
    }

    /**
     * プレビューで今見せた登録先を覚える（登録のときに比べる）。期限は延ばさない。
     *
     * @param  array<string, mixed>  $target
     */
    public function rememberTarget(User $user, string $token, array $target): void
    {
        $key = $this->key($user, $token);
        $draft = Cache::get($key);

        if (! is_array($draft) || ! is_int($draft['expiresAt'] ?? null) || $draft['expiresAt'] <= time()) {
            return;
        }

        Cache::put($key, [...$draft, 'target' => $target], CarbonImmutable::createFromTimestamp($draft['expiresAt']));
    }

    public function forget(User $user, string $token): void
    {
        Cache::forget($this->key($user, $token));
    }

    private function key(User $user, string $token): string
    {
        return "plan-import:{$user->id}:{$token}";
    }
}
