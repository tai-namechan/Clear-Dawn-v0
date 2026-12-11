<?php

namespace App\Http\Requests\Issues;

use App\Queries\GetIssueOverviewQuery;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * 課題の状況の条件。一覧と同じ条件（IssueIndexRequest）に、数える対象（全課題・親だけ・子だけ）を足す。
 */
class IssueOverviewRequest extends IssueIndexRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'scope' => ['nullable', Rule::in(GetIssueOverviewQuery::SCOPES)],
        ];
    }

    /**
     * @return GetIssueOverviewQuery::SCOPE_*
     */
    public function scope(): string
    {
        $scope = $this->validated('scope');

        return in_array($scope, GetIssueOverviewQuery::SCOPES, true) ? $scope : GetIssueOverviewQuery::SCOPE_ALL;
    }
}
