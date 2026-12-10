<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 課題の変更履歴（追記のみ）。changes は項目ごとの { from, to }、またはコメントの前後。
 *
 * @property string $id
 * @property int $user_id
 * @property string $issue_id
 * @property int|null $actor_user_id
 * @property string $action
 * @property array<string, mixed> $changes
 * @property CarbonImmutable $recorded_at
 */
#[Fillable(['user_id', 'issue_id', 'actor_user_id', 'action', 'changes', 'recorded_at'])]
class IssueChangeLog extends Model
{
    use HasUlids;

    public const UPDATED_AT = null;

    public const CREATED_AT = null;

    public const ACTION_CREATED = 'created';

    public const ACTION_UPDATED = 'updated';

    public const ACTION_ARCHIVED = 'archived';

    public const ACTION_RESTORED = 'restored';

    public const ACTION_COMMENTED = 'commented';

    public const ACTION_COMMENT_EDITED = 'comment_edited';

    public const ACTION_COMMENT_DELETED = 'comment_deleted';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'changes' => 'array',
            'recorded_at' => 'datetime',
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
