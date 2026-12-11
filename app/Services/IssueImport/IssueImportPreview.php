<?php

namespace App\Services\IssueImport;

use App\Enums\IssueStatus;

/**
 * 取り込む前に見せる要約（docs/product/issue-import.md「画面の流れ」3）。検証を通った課題だけに使う。
 */
final class IssueImportPreview
{
    /**
     * @param  list<array{key: string|null, parent: string|null, attributes: array<string, mixed>}>  $issues
     * @return array{
     *     total: int,
     *     parentCount: int,
     *     childCount: int,
     *     tree: list<array{title: string, status: string, statusLabel: string, startsOn: string|null, dueOn: string|null, children: list<array{title: string, status: string, statusLabel: string, startsOn: string|null, dueOn: string|null}>}>,
     * }
     */
    public function summarize(array $issues): array
    {
        $childrenByKey = [];

        foreach ($issues as $issue) {
            if ($issue['parent'] !== null) {
                $childrenByKey[mb_strtolower($issue['parent'])][] = $this->row($issue);
            }
        }

        $tree = [];

        foreach ($issues as $issue) {
            if ($issue['parent'] === null) {
                $tree[] = [
                    ...$this->row($issue),
                    'children' => $issue['key'] === null ? [] : ($childrenByKey[mb_strtolower($issue['key'])] ?? []),
                ];
            }
        }

        return [
            'total' => count($issues),
            'parentCount' => count($tree),
            'childCount' => count($issues) - count($tree),
            'tree' => $tree,
        ];
    }

    /**
     * @param  array{key: string|null, parent: string|null, attributes: array<string, mixed>}  $issue
     * @return array{title: string, status: string, statusLabel: string, startsOn: string|null, dueOn: string|null}
     */
    private function row(array $issue): array
    {
        $status = IssueStatus::from((string) $issue['attributes']['status']);

        return [
            'title' => (string) $issue['attributes']['title'],
            'status' => $status->value,
            'statusLabel' => $status->label(),
            'startsOn' => isset($issue['attributes']['starts_on']) ? (string) $issue['attributes']['starts_on'] : null,
            'dueOn' => isset($issue['attributes']['due_on']) ? (string) $issue['attributes']['due_on'] : null,
        ];
    }
}
