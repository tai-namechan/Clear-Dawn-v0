<?php

namespace App\Domain\Shared\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

/**
 * キオク・ヨユウのモデルを、ログイン中の利用者の行だけに絞る全体スコープ。
 *
 * ログインしていない実行では何も返さない（フェイルクローズ）。ジョブ等で扱うときは
 * withoutUserScope() と明示的な user_id 条件を使う。
 *
 * @method static Builder<static> withoutUserScope()
 */
trait BelongsToUser
{
    public static function bootBelongsToUser(): void
    {
        static::addGlobalScope('user', function (Builder $builder): void {
            $userId = Auth::id();

            if ($userId !== null) {
                $builder->where($builder->getModel()->getTable().'.user_id', $userId);

                return;
            }

            // 認証コンテキストが無い実行（キューワーカー / artisan / スケジューラ）では
            // 何も返さない（フェイルクローズ）。誰のデータかを決められない状態で
            // 全利用者の行が見えると、ジョブの不具合ひとつで他人のデータを扱ってしまうため。
            //
            // ジョブ・コマンド・それらから呼ばれる Service で利用者のデータを扱うときは、
            // 必ず withoutUserScope() と明示的な user_id 条件を書く（監査 H-4、2026-12-08 対応）。
            // 新規作成（create）は検索しないので、このスコープの影響を受けない。
            $builder->whereRaw('1 = 0');
        });

        static::creating(function ($model): void {
            if ($model->user_id === null && Auth::id() !== null) {
                $model->user_id = Auth::id();
            }
        });
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeWithoutUserScope(Builder $query): Builder
    {
        return $query->withoutGlobalScope('user');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
