<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * 課題キーの採番（利用者ごと・接頭辞ごと）。行ロックして番号を進める。欠番は許し、番号は再利用しない。
 *
 * @property string $id
 * @property int $user_id
 * @property string $prefix
 * @property int $next_number
 */
#[Fillable(['user_id', 'prefix', 'next_number'])]
class IssueKeyCounter extends Model
{
    use HasUlids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['next_number' => 'integer'];
    }
}
