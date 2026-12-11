<?php

namespace App\Models;

use App\Enums\FoodLookupStage;
use App\Enums\FoodLookupStatus;
use Database\Factories\FoodLookupRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * バーコード/成分表照合の非同期リクエスト（PR-F1/F2 共有・設計 §13.2）。
 *
 * @property string $id
 * @property int $user_id
 * @property string $barcode 正規化済み（UPC-A は EAN-13 に0埋め）
 * @property string $barcode_type ean8 / upca / ean13
 * @property FoodLookupStatus $status
 * @property FoodLookupStage|null $stage 途中の段階（null は順番待ち）
 * @property int $attempt ジョブの何回目の試行か（0 はまだ始まっていない）
 * @property Carbon|null $stage_changed_at
 * @property string|null $source openfoodfacts 等
 * @property array<string, mixed>|null $result
 * @property string|null $error_code
 * @property string|null $temp_image_path
 * @property Carbon|null $expires_at
 */
#[Fillable([
    'user_id',
    'barcode',
    'barcode_type',
    'status',
    'stage',
    'attempt',
    'stage_changed_at',
    'source',
    'result',
    'error_code',
    'meta',
    'temp_image_path',
    'expires_at',
])]
class FoodLookupRequest extends Model
{
    /** @use HasFactory<FoodLookupRequestFactory> */
    use HasFactory, HasUlids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => FoodLookupStatus::class,
            'stage' => FoodLookupStage::class,
            'attempt' => 'integer',
            'stage_changed_at' => 'datetime',
            'result' => 'array',
            'meta' => 'array',
            'expires_at' => 'datetime',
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
     * 途中の段階を記録する。まだ調べている途中（結果が出ていない）の行だけを書き換え、
     * 結果が出たあとに古い段階で上書きしないようにする。
     */
    public function markStage(FoodLookupStage $stage, int $attempt): void
    {
        $values = ['stage' => $stage->value, 'attempt' => $attempt, 'stage_changed_at' => now()];

        $written = self::query()
            ->whereKey($this->getKey())
            ->whereIn('status', [
                FoodLookupStatus::Pending->value,
                FoodLookupStatus::OcrPending->value,
                FoodLookupStatus::AiPending->value,
            ])
            ->update($values);

        if ($written > 0) {
            $this->forceFill($values);
            $this->syncOriginalAttributes(array_keys($values));
        }
    }
}
