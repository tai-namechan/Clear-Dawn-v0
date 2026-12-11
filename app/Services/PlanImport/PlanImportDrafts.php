<?php

namespace App\Services\PlanImport;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * プレビューで読んだ計画を、登録まで利用者ごとに 30 分だけ保存する（同じファイルをもう一度送らせない）。
 * 鍵に利用者の ID を含めるので、ほかの利用者の下書きは読めない。
 */
final class PlanImportDrafts
{
    public const TTL_MINUTES = 30;

    /**
     * @param  array{plan: array<mixed>|null, errors: list<string>, warnings: list<string>}  $draft  plan は検証を通った JSON（通らなければ null）。warnings は保存されない項目
     */
    public function put(User $user, array $draft): string
    {
        $token = Str::random(40);
        Cache::put($this->key($user, $token), $draft, now()->addMinutes(self::TTL_MINUTES));

        return $token;
    }

    /**
     * @return array{plan: array<mixed>|null, errors: list<string>, warnings: list<string>}|null 期限切れ・知らない token なら null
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
        ];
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
