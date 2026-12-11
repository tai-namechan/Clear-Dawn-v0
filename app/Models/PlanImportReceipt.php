<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 計画の取り込みの結果。利用者と下書きの token の組で 1 行だけ（同じ下書きを 2 回登録しない）。
 *
 * @property string $id
 * @property int $user_id
 * @property string $token
 * @property string $mode ImportPlanService::MODE_*
 * @property string|null $program_id プログラムが消えたら null
 * @property string|null $program_version_id
 */
#[Fillable(['user_id', 'token', 'mode', 'program_id', 'program_version_id'])]
class PlanImportReceipt extends Model
{
    use HasUlids;

    /**
     * @return BelongsTo<Program, $this>
     */
    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }
}
