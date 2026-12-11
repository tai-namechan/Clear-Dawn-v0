<?php

namespace App\Services\PlanImport;

use App\Models\User;
use App\Services\Imports\ImportDrafts;

/**
 * 計画の取り込みの下書き（プレビューで読んだ計画）。
 */
final class PlanImportDrafts extends ImportDrafts
{
    protected function prefix(): string
    {
        return 'plan-import';
    }

    /**
     * @param  array{plan: array<mixed>|null, errors: list<string>, warnings: list<string>}  $draft  plan は検証を通った JSON（通らなければ null）。warnings は保存されない項目
     */
    public function put(User $user, array $draft): string
    {
        return parent::put($user, $draft);
    }

    /**
     * @return array{plan: array<mixed>|null, errors: list<string>, warnings: list<string>}|null 期限切れ・知らない token なら null
     */
    public function get(User $user, string $token): ?array
    {
        $draft = $this->read($user, $token);

        if ($draft === null || ! array_key_exists('plan', $draft) || ! is_array($draft['errors'] ?? null)) {
            return null;
        }

        return [
            'plan' => is_array($draft['plan']) ? $draft['plan'] : null,
            'errors' => self::strings($draft, 'errors'),
            'warnings' => self::strings($draft, 'warnings'),
        ];
    }
}
