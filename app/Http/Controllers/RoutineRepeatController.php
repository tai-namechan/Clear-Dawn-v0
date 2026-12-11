<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateRoutineRepeatRequest;
use App\Models\Routine;
use App\Models\RoutineRepeatOccurrence;
use App\Models\RoutineRepeatRule;
use App\Services\RoutineRepeat\SkipRepeatOccurrenceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * 活動テンプレートの繰り返し設定と、繰り返しで入った日のスキップ（docs/product/screens/routines.md「繰り返し設定」）。
 */
class RoutineRepeatController extends Controller
{
    /**
     * 繰り返しを保存する（曜日が空なら設定を消す）。次に作るときから反映し、今日すでに作った分は変えない。
     */
    public function update(UpdateRoutineRepeatRequest $request, Routine $routine): RedirectResponse
    {
        Gate::authorize('update', $routine);

        $weekdays = $request->weekdays();

        if ($weekdays === []) {
            RoutineRepeatRule::query()->where('routine_id', $routine->id)->delete();
            Inertia::flash('toast', ['type' => 'success', 'message' => '繰り返しをやめました。']);

            return back();
        }

        RoutineRepeatRule::query()->updateOrCreate(
            ['routine_id' => $routine->id],
            [
                'user_id' => $routine->user_id,
                'weekdays' => $weekdays,
                'starts_on' => $request->validated('starts_on'),
                'ends_on' => $request->validated('ends_on'),
            ],
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => '繰り返しを保存しました。']);

        return back();
    }

    /**
     * 繰り返しで入った日を「今日はやらない」にする。
     */
    public function skip(RoutineRepeatOccurrence $occurrence, SkipRepeatOccurrenceService $service): RedirectResponse
    {
        Gate::authorize('update', $occurrence);
        $service->skip($occurrence);

        return back();
    }

    /**
     * スキップを取り消す。
     */
    public function restore(RoutineRepeatOccurrence $occurrence, SkipRepeatOccurrenceService $service): RedirectResponse
    {
        Gate::authorize('update', $occurrence);
        $service->restore($occurrence);

        return back();
    }
}
