<?php

namespace App\Http\Controllers\Yoyu\Money;

use App\Domain\Yoyu\Money\Services\MoneyProjectionQuery;
use App\Domain\Yoyu\Money\Services\MoneySetupService;
use App\Domain\Yoyu\Money\Services\RecurringCashflowGenerator;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * お金の余裕（ダッシュボード）の表示。
 */
class MoneyDashboardController extends Controller
{
    /**
     * お金の余裕を表示する。初期設定の行が無ければ用意し、定期の予定を生成してから見通しを計算する。
     */
    public function index(
        Request $request,
        MoneySetupService $setupService,
        RecurringCashflowGenerator $recurringCashflowGenerator,
        MoneyProjectionQuery $projectionQuery,
    ): Response {
        $user = $request->user();
        $setupService->ensureForUser($user);
        $recurringCashflowGenerator->generateForUser($user);

        $month = $request->string('month')->toString();
        $month = preg_match('/^\d{4}-\d{2}$/', $month) === 1 ? $month : null;

        return Inertia::render('Yoyu/Money/Dashboard', $projectionQuery->forUser($user, $month));
    }
}
