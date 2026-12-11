<?php

namespace App\Services\IssueImport;

use App\Models\User;
use App\Services\Imports\ImportDrafts;

/**
 * 課題の取り込みの下書き（プレビューで読んで検証を通った課題）。
 */
final class IssueImportDrafts extends ImportDrafts
{
    protected function prefix(): string
    {
        return 'issue-import';
    }

    /**
     * @param  array{issues: list<array{key: string|null, parent: string|null, attributes: array<string, mixed>}>|null, errors: list<string>, warnings: list<string>}  $draft
     */
    public function put(User $user, array $draft): string
    {
        return parent::put($user, $draft);
    }

    /**
     * @return array{issues: list<array{key: string|null, parent: string|null, attributes: array<string, mixed>}>|null, errors: list<string>, warnings: list<string>}|null
     */
    public function get(User $user, string $token): ?array
    {
        $draft = $this->read($user, $token);

        if ($draft === null || ! array_key_exists('issues', $draft) || ! is_array($draft['errors'] ?? null)) {
            return null;
        }

        /** @var list<array{key: string|null, parent: string|null, attributes: array<string, mixed>}>|null $issues 検証を通ったものだけを保存している */
        $issues = is_array($draft['issues']) ? array_values($draft['issues']) : null;

        return [
            'issues' => $issues,
            'errors' => self::strings($draft, 'errors'),
            'warnings' => self::strings($draft, 'warnings'),
        ];
    }
}
