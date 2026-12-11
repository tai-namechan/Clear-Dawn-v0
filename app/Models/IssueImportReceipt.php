<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * 課題の取り込みの結果。利用者と下書きの token の組で 1 行だけ（同じ下書きを 2 回登録しない）。
 *
 * @property string $id
 * @property int $user_id
 * @property string $token
 * @property int $issue_count
 */
#[Fillable(['user_id', 'token', 'issue_count'])]
class IssueImportReceipt extends Model
{
    use HasUlids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['issue_count' => 'integer'];
    }
}
