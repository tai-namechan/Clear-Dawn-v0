<?php

namespace App\Http\Controllers;

use App\Http\Requests\Programs\ReviseProgramVersionRequest;
use App\Http\Resources\ProgramDetailResource;
use App\Http\Resources\ProgramResource;
use App\Models\Program;
use App\Queries\GetProgramDetailQuery;
use App\Queries\GetProgramRoadmapQuery;
use App\Queries\GetProgramsQuery;
use App\Services\ReviseProgramVersionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * プログラム（数週間の計画）の一覧・詳細・ロードマップ・改訂。
 */
class ProgramController extends Controller
{
    /**
     * プログラムの一覧を表示する。
     */
    public function index(Request $request, GetProgramsQuery $query): Response
    {
        $programs = $query->handle($request->user());

        return Inertia::render('Programs/Index', [
            'programs' => ProgramResource::collection($programs)->resolve(),
        ]);
    }

    /**
     * プログラムの詳細を表示する。
     */
    public function show(Request $request, Program $program, GetProgramDetailQuery $query): Response
    {
        Gate::authorize('view', $program);

        $loaded = $query->handle($request->user(), $program->id);

        return Inertia::render('Programs/Show', [
            'program' => ProgramDetailResource::make($loaded)->resolve(),
        ]);
    }

    /**
     * プログラムの週ごとの流れ（ロードマップ）を表示する。
     */
    public function roadmap(Request $request, Program $program, GetProgramRoadmapQuery $query): Response
    {
        Gate::authorize('view', $program);

        return Inertia::render('Programs/Roadmap', [
            'program' => [
                'id' => $program->id,
                'name' => $program->name,
            ],
            'roadmap' => $query->handle($request->user(), $program),
        ]);
    }

    /**
     * プログラムを改訂して新しい版を作る（過去の版と実績は変えない）。
     */
    public function revise(
        ReviseProgramVersionRequest $request,
        Program $program,
        ReviseProgramVersionService $service,
    ): JsonResponse {
        Gate::authorize('update', $program);

        $version = $service->handle($program, $request->validated());

        return response()->json([
            'version' => [
                'id' => $version->id,
                'version_number' => $version->version_number,
                'status' => $version->status->value,
                'starts_on' => $version->starts_on->toDateString(),
                'ends_on' => $version->ends_on->toDateString(),
                'change_summary' => $version->change_summary,
                'change_reason' => $version->change_reason,
            ],
        ], 201);
    }
}
