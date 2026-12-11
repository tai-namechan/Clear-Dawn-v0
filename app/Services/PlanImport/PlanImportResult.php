<?php

namespace App\Services\PlanImport;

use App\Models\Program;

/**
 * 取り込みの結果。alreadyImported は、同じ下書きがすでに登録済みで最初の結果を返したこと。
 */
final readonly class PlanImportResult
{
    public function __construct(
        public Program $program,
        public bool $alreadyImported,
    ) {}
}
