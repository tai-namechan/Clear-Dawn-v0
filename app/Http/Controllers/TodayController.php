<?php

namespace App\Http\Controllers;

use App\Http\Requests\Today\ShowTodayRequest;
use Illuminate\Http\RedirectResponse;

/**
 * 旧「今日/作戦」画面の URL（ブックマーク互換の転送だけ）。
 */
class TodayController extends Controller
{
    /**
     * 旧「今日/作戦」画面の URL（ブックマーク互換）。
     *
     * 作戦・チェックインは /routines の今日タブへ移ったため、ここでは何も更新せずに転送する。
     * 指定された日付は転送先へ引き継ぐ。当日プランの生成とルール評価は転送先
     * （RoutineController::index）が1回だけ行う（ここでも行うと二重に実行される）。
     */
    public function index(ShowTodayRequest $request): RedirectResponse
    {
        $date = $request->validated('date');

        return redirect()->route('routines.index', $date !== null ? ['date' => $date] : []);
    }
}
