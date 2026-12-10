<?php

namespace App\Models;

use App\Enums\IssueStatus;
use Carbon\CarbonImmutable;
use Database\Factories\IssueFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * 課題（ADR-0014、docs/product/screens/issues-proposal.md）。何を解決・進めるか。
 *
 * 未指定の日付・優先度・見積は NULL のまま持つ（既定値で埋めない）。親子は 2 階層まで。
 * 物理削除せず、アーカイブ（archived_at）で一覧から外す。更新は revision で競合を検出する。
 *
 * @property string $id
 * @property int $user_id
 * @property string $issue_key
 * @property string|null $parent_issue_id
 * @property string|null $life_area_id
 * @property string|null $goal_id
 * @property string $title
 * @property string|null $description
 * @property IssueStatus $status
 * @property CarbonImmutable|null $starts_on
 * @property CarbonImmutable|null $due_on
 * @property string|null $priority
 * @property int|null $estimate_minutes
 * @property int $revision
 * @property CarbonImmutable|null $archived_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([
    'user_id',
    'issue_key',
    'parent_issue_id',
    'life_area_id',
    'goal_id',
    'title',
    'description',
    'status',
    'starts_on',
    'due_on',
    'priority',
    'estimate_minutes',
    'revision',
    'archived_at',
])]
class Issue extends Model
{
    /** @use HasFactory<IssueFactory> */
    use HasFactory, HasUlids;

    /** 親子の最大の深さ（親・子の 2 階層）。 */
    public const MAX_DEPTH = 2;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => IssueStatus::class,
            'starts_on' => 'date',
            'due_on' => 'date',
            'estimate_minutes' => 'integer',
            'revision' => 'integer',
            'archived_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Issue, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_issue_id');
    }

    /**
     * @return HasMany<Issue, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_issue_id')->orderBy('issue_key');
    }

    /**
     * @return BelongsTo<LifeArea, $this>
     */
    public function lifeArea(): BelongsTo
    {
        return $this->belongsTo(LifeArea::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Goal, $this>
     */
    public function goal(): BelongsTo
    {
        return $this->belongsTo(Goal::class)->withTrashed();
    }

    /**
     * @return HasMany<IssueComment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(IssueComment::class)->orderBy('created_at')->orderBy('id');
    }

    /**
     * @return HasMany<IssueChangeLog, $this>
     */
    public function changeLogs(): HasMany
    {
        return $this->hasMany(IssueChangeLog::class)->orderByDesc('recorded_at')->orderByDesc('id');
    }

    /**
     * @param  Builder<Issue>  $query
     */
    public function scopeOwnedBy(Builder $query, User $user): void
    {
        $query->where('user_id', $user->id);
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }
}
