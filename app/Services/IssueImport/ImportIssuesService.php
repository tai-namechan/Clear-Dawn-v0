<?php

namespace App\Services\IssueImport;

use App\Models\IssueImportReceipt;
use App\Models\User;
use App\Services\Issues\CreateIssueService;
use Illuminate\Support\Facades\DB;

/**
 * 検証済みの課題を 1 つのトランザクションで登録する（docs/product/issue-import.md）。
 *
 * - 親のない課題を先に、子をそのあとに、それぞれファイルの並び順で作る（ファイルで子が親より先に書いてあってもよい）。
 *   key と親は IssueImportValidator が確かめてある（親は同じファイルの中・2 階層まで）。作成は画面から作るときと同じ CreateIssueService。
 * - 同じ下書き（token）からの登録は 1 回だけ。やり直しでは作らずに、最初に登録した件数を返す。
 * - 登録は利用者ごとに 1 つずつ行う（利用者の行をロックする）。
 */
final class ImportIssuesService
{
    public function __construct(private readonly CreateIssueService $creator) {}

    /**
     * @param  list<array{key: string|null, parent: string|null, attributes: array<string, mixed>}>  $issues
     * @return array{count: int, alreadyImported: bool}
     */
    public function handle(User $user, array $issues, string $token): array
    {
        return DB::transaction(function () use ($user, $issues, $token): array {
            User::query()->whereKey($user->id)->lockForUpdate()->value('id');

            $receipt = IssueImportReceipt::query()->where('user_id', $user->id)->where('token', $token)->first();

            if ($receipt !== null) {
                return ['count' => $receipt->issue_count, 'alreadyImported' => true];
            }

            /** @var array<string, string> $idsByKey key（大文字小文字をそろえた値）=> 作った課題の ID */
            $idsByKey = [];

            $parentsFirst = [
                ...array_filter($issues, fn (array $issue): bool => $issue['parent'] === null),
                ...array_filter($issues, fn (array $issue): bool => $issue['parent'] !== null),
            ];

            foreach ($parentsFirst as $issue) {
                $created = $this->creator->handle($user, [
                    ...$issue['attributes'],
                    'parent_issue_id' => $issue['parent'] === null ? null : $idsByKey[mb_strtolower($issue['parent'])],
                ]);

                if ($issue['key'] !== null) {
                    $idsByKey[mb_strtolower($issue['key'])] = $created->id;
                }
            }

            IssueImportReceipt::query()->create(['user_id' => $user->id, 'token' => $token, 'issue_count' => count($issues)]);

            return ['count' => count($issues), 'alreadyImported' => false];
        });
    }
}
