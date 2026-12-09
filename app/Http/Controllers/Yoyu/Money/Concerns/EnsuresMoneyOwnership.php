<?php

namespace App\Http\Controllers\Yoyu\Money\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * お金の画面の操作で、対象（口座・取引など）が本人のものかを確かめる。
 */
trait EnsuresMoneyOwnership
{
    /**
     * 対象が本人のものでなければ 404 にする（他人のデータの存在を知らせない）。
     */
    protected function ensureOwned(User $user, Model $model): void
    {
        abort_unless(
            isset($model->user_id) && (int) $model->user_id === (int) $user->id,
            404,
        );
    }
}
