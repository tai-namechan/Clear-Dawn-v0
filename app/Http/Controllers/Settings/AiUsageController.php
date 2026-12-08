<?php

namespace App\Http\Controllers\Settings;

use App\Domain\Shared\AI\AiUsageSummary;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * 設定 > AI 利用状況の表示。
 */
class AiUsageController extends Controller
{
    /**
     * 今月の AI 利用額と上限を表示する。
     */
    public function edit(Request $request, AiUsageSummary $summary): Response
    {
        $user = $request->user();

        return Inertia::render('settings/AiUsage', [
            'usage' => $summary->forUser((int) $user->id),
        ]);
    }
}
