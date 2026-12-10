<?php

namespace App\Http\Controllers;

use App\Enums\AppFeature;
use App\Queries\GetMatrixBoardQuery;
use App\Services\InitializeMatrixBoardService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * ダッシュボード（TOP のマトリクス）の表示。
 */
class DashboardController extends Controller
{
    /**
     * TOP Matrix（Dashboard）を表示する。
     *
     * InitializeMatrixBoardService が固定行・初期 Life Area・セル欠損を自己修復する
     * （整合済みなら軽量な読み取り判定のみで書き込みは発生しない）。
     */
    public function index(
        Request $request,
        InitializeMatrixBoardService $initializeMatrixBoardService,
        GetMatrixBoardQuery $getMatrixBoardQuery,
    ): Response|RedirectResponse {
        $user = $request->user();
        $features = $user->enabledFeatures();

        // 「今日」を使わない利用者は、選んだ機能のうち最初の行き先をホームにする。
        if (! in_array(AppFeature::Today, $features, true)) {
            return redirect($features[0]->path());
        }

        $initializeMatrixBoardService->handle($user);

        $board = $getMatrixBoardQuery->handle($user);

        return Inertia::render('Dashboard', [
            'areas' => $board['areas'],
            'rows' => $board['rows'],
        ]);
    }
}
