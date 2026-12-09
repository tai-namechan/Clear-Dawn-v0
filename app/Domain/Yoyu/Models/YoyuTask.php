<?php

namespace App\Domain\Yoyu\Models;

use App\Domain\Shared\Models\BelongsToUser;
use App\Domain\Yoyu\Enums\YoyuTaskStatus;
use Database\Factories\Domain\Yoyu\YoyuTaskFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * ヨユウのタスク（今日〜近い未来にやること）。
 *
 * 状態の値は YoyuTaskStatus を参照する。作成時に状態・見積もりを省略すると
 * 下の既定値（やる予定・30分）になる。
 *
 * @property string $id
 * @property int $user_id
 * @property string $title
 * @property string $status
 * @property int $estimate_minutes
 * @property Carbon|null $due_date
 * @property Carbon|null $planned_date
 * @property string|null $priority
 * @property string|null $category
 */
#[Fillable([
    'user_id',
    'title',
    'status',
    'estimate_minutes',
    'due_date',
    'planned_date',
    'priority',
    'category',
])]
class YoyuTask extends Model
{
    /** @use HasFactory<YoyuTaskFactory> */
    use BelongsToUser, HasFactory, HasUlids;

    /** 見積もりを指定しないときの所要時間（分）。 */
    public const DEFAULT_ESTIMATE_MINUTES = 30;

    protected $table = 'yoyu_tasks';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => YoyuTaskStatus::Planned->value,
        'estimate_minutes' => self::DEFAULT_ESTIMATE_MINUTES,
    ];

    protected static function newFactory(): YoyuTaskFactory
    {
        return YoyuTaskFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'estimate_minutes' => 'integer',
            'due_date' => 'date',
            'planned_date' => 'date',
        ];
    }
}
