<?php

namespace App\Http\Controllers;

use App\Domain\Yoyu\Support\UserTimezoneResolver;
use App\Http\Requests\SymptomObservations\StoreSymptomObservationRequest;
use App\Services\EvaluateRulesForDayService;
use App\Services\RecordSymptomObservationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;

/**
 * 症状（痛み・違和感など）の記録。
 */
class SymptomObservationController extends Controller
{
    /**
     * 症状を記録し、当日のルールを評価し直す（無理をしない提案に反映される）。
     */
    public function store(
        StoreSymptomObservationRequest $request,
        RecordSymptomObservationService $service,
        EvaluateRulesForDayService $evaluateRules,
        UserTimezoneResolver $timezoneResolver,
    ): JsonResponse {
        $user = $request->user();
        $date = Carbon::parse(
            $request->validated('observed_on') ?? $timezoneResolver->todayDateString($user),
        );

        $symptom = $service->handle($user, $date, $request->validated());
        $evaluateRules->handle($user, $date);

        return response()->json([
            'symptom' => [
                'id' => $symptom->id,
                'observed_on' => $symptom->observed_on->toDateString(),
                'body_region' => $symptom->body_region,
                'symptom_kind' => $symptom->symptom_kind,
                'severity' => $symptom->severity,
                'is_new' => $symptom->is_new,
                'note' => $symptom->note,
            ],
        ], 201);
    }
}
