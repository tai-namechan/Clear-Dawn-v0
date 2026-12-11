<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\IssueCommentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 課題へのコメント。削除は論理（deleted_at）で、訂正・削除の前後は課題の変更履歴に残す。
 *
 * @property string $id
 * @property int $user_id
 * @property string $issue_id
 * @property string $body
 * @property int $revision
 * @property CarbonImmutable|null $deleted_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['user_id', 'issue_id', 'body', 'revision', 'deleted_at'])]
class IssueComment extends Model
{
    /** @use HasFactory<IssueCommentFactory> */
    use HasFactory, HasUlids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'revision' => 'integer',
            'deleted_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Issue, $this>
     */
    public function issue(): BelongsTo
    {
        return $this->belongsTo(Issue::class);
    }
}
