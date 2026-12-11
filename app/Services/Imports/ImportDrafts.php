<?php

namespace App\Services\Imports;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * 取り込み（計画・課題）でプレビューに読んだ中身を、登録まで利用者ごとに 30 分だけ保存する（同じファイルをもう一度送らせない）。
 * 鍵に利用者の ID を含めるので、ほかの利用者の下書きは読めない。中身の形は取り込みごとの子クラスが決める。
 */
abstract class ImportDrafts
{
    public const TTL_MINUTES = 30;

    /** 取り込みの種類ごとの鍵の頭（plan-import など） */
    abstract protected function prefix(): string;

    /**
     * @param  array<string, mixed>  $draft
     */
    public function put(User $user, array $draft): string
    {
        $token = Str::random(40);
        Cache::put($this->key($user, $token), $draft, now()->addMinutes(self::TTL_MINUTES));

        return $token;
    }

    public function forget(User $user, string $token): void
    {
        Cache::forget($this->key($user, $token));
    }

    /**
     * 保存した中身（期限切れ・知らない token なら null）。形の確かめは子クラスで行う。
     *
     * @return array<mixed>|null
     */
    protected function read(User $user, string $token): ?array
    {
        $draft = Cache::get($this->key($user, $token));

        return is_array($draft) ? $draft : null;
    }

    /**
     * @param  array<mixed>  $draft
     * @return list<string>
     */
    protected static function strings(array $draft, string $field): array
    {
        return is_array($draft[$field] ?? null) ? array_values(array_filter($draft[$field], 'is_string')) : [];
    }

    private function key(User $user, string $token): string
    {
        return "{$this->prefix()}:{$user->id}:{$token}";
    }
}
