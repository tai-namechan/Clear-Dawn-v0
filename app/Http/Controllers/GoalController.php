<?php

namespace App\Http\Controllers;

use App\Enums\GoalStatus;
use App\Http\Requests\Goals\StoreGoalRequest;
use App\Http\Requests\Goals\UpdateGoalRequest;
use App\Http\Resources\GoalResource;
use App\Http\Resources\MetricResource;
use App\Models\Goal;
use App\Models\Metric;
use App\Queries\GetGoalQuery;
use App\Queries\GetGoalsQuery;
use App\Services\CreateGoalService;
use App\Services\DeleteGoalService;
use App\Services\UpdateGoalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * 目標の一覧・詳細・作成・編集・削除。
 */
class GoalController extends Controller
{
    /**
     * 目標の一覧を表示する。
     */
    public function index(Request $request, GetGoalsQuery $query): Response
    {
        $goals = $query->handle($request->user());

        return Inertia::render('Goals/Index', [
            'goals' => GoalResource::collection($goals)->resolve(),
        ]);
    }

    /**
     * 目標の詳細（指標・進み具合）を表示する。
     */
    public function show(Request $request, Goal $goal, GetGoalQuery $query): Response
    {
        Gate::authorize('view', $goal);

        $loaded = $query->handle($request->user(), $goal->id);

        $metrics = Metric::query()
            ->where(fn ($inner) => $inner->whereNull('user_id')->orWhere('user_id', $request->user()->id))
            ->orderBy('sort_order')
            ->get();

        return Inertia::render('Goals/Show', [
            'goal' => GoalResource::make($loaded)->resolve(),
            'availableMetrics' => MetricResource::collection($metrics)->resolve(),
        ]);
    }

    /**
     * 目標を作成し、詳細画面へ移る。
     */
    public function store(StoreGoalRequest $request, CreateGoalService $service): RedirectResponse
    {
        $validated = $request->validated();

        $goal = $service->handle($request->user(), [
            'name' => $validated['name'],
            'why' => $validated['why'] ?? null,
            'parent_goal_id' => $validated['parent_goal_id'] ?? null,
            'matrix_cell_id' => $validated['matrix_cell_id'] ?? null,
            'priority' => $validated['priority'] ?? 0,
            'status' => isset($validated['status']) ? GoalStatus::from($validated['status']) : GoalStatus::Active,
            'deadline' => $validated['deadline'] ?? null,
            'sort_order' => $validated['sort_order'] ?? 0,
        ]);

        return redirect()->route('goals.show', $goal);
    }

    /**
     * 目標を編集する。変更理由は履歴に残る。
     */
    public function update(UpdateGoalRequest $request, Goal $goal, UpdateGoalService $service): RedirectResponse
    {
        Gate::authorize('update', $goal);

        $validated = $request->validated();
        $reason = $validated['reason'];
        unset($validated['reason']);

        if (isset($validated['status'])) {
            $validated['status'] = GoalStatus::from($validated['status']);
        }

        $service->handle($goal, $validated, $reason);

        return redirect()->route('goals.show', $goal);
    }

    /**
     * 目標を削除し、一覧へ戻る。
     */
    public function destroy(Goal $goal, DeleteGoalService $service): RedirectResponse
    {
        Gate::authorize('delete', $goal);

        $service->handle($goal);

        return redirect()->route('goals.index');
    }
}
