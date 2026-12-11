<?php

namespace App\Services;

use App\Models\Routine;
use App\Models\RoutineStep;
use App\Models\User;
use App\Queries\GetRoutineStepDefaultsQuery;
use Illuminate\Support\Facades\DB;

/**
 * 種目をまとめてテンプレートの末尾に足す。値は GetRoutineStepDefaultsQuery（前に使った値か、記録の仕方ごとの既定）。
 * 1 件ずつの追加と同じ CreateRoutineStepService で作る（並び順の決め方を揃える）。
 */
final class BulkAddRoutineStepsService
{
    public function __construct(
        private readonly CreateRoutineStepService $creator,
        private readonly GetRoutineStepDefaultsQuery $defaults,
    ) {}

    /**
     * @param  list<string>  $itemIds  チェックした順
     * @return list<RoutineStep>
     */
    public function handle(User $user, Routine $routine, array $itemIds): array
    {
        $defaults = $this->defaults->handle($user, $itemIds);

        return DB::transaction(fn (): array => array_map(function (string $itemId) use ($routine, $defaults): RoutineStep {
            $values = $defaults[$itemId];

            return $this->creator->handle($routine, [
                'routine_item_id' => $itemId,
                'purpose' => $values['purpose'],
                'target_blocks' => $values['target_blocks'],
                'target_amount' => $values['target_amount'],
                'amount_unit' => $values['amount_unit'],
                'target_load' => $values['target_load'],
                'load_unit' => $values['load_unit'],
                'rest_seconds' => $values['rest_seconds'],
            ]);
        }, $itemIds));
    }
}
