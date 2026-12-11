<?php

namespace App\Http\Controllers;

use App\Http\Requests\Programs\PreviewPlanImportRequest;
use App\Http\Requests\Programs\StorePlanImportRequest;
use App\Services\PlanImport\ImportPlanService;
use App\Services\PlanImport\PlanImportDrafts;
use App\Services\PlanImport\PlanImportPreview;
use App\Services\PlanImport\PlanImportValidator;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use JsonException;

/**
 * 計画の取り込み（docs/product/plan-import.md）。ファイルか貼り付け → プレビュー → 登録。
 */
class ProgramImportController extends Controller
{
    /**
     * 取り込みの画面。token があれば、そのプレビュー（要約かエラー）を出す。
     */
    public function create(Request $request, PlanImportDrafts $drafts, PlanImportPreview $preview): Response
    {
        $token = $request->query('token');
        $draft = is_string($token) ? $drafts->get($request->user(), $token) : null;

        return Inertia::render('Programs/Import', [
            'token' => $draft !== null ? $token : null,
            'planErrors' => $draft['errors'] ?? [],
            'planWarnings' => $draft !== null && $draft['plan'] !== null ? $draft['warnings'] : [],
            'summary' => $draft !== null && $draft['plan'] !== null
                ? $preview->summarize($request->user(), $draft['plan'])
                : null,
            'expired' => is_string($token) && $draft === null,
            'example' => (string) file_get_contents(resource_path('plan-import/example.json')),
        ]);
    }

    /**
     * 中身を読み、検証し、プレビューへ移す（エラーがあってもプレビューで一覧にする）。
     */
    public function preview(PreviewPlanImportRequest $request, PlanImportValidator $validator, PlanImportDrafts $drafts): RedirectResponse
    {
        try {
            $plan = json_decode($request->planText(), true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw ValidationException::withMessages([
                'content' => 'JSON として読めません（'.$exception->getMessage().'）。ChatGPT / Claude の出力の前後に説明文が混ざっていないか確かめてください。',
            ]);
        }

        $errors = $validator->validate($plan);

        $token = $drafts->put($request->user(), [
            'plan' => $errors === [] ? $plan : null,
            'errors' => $errors,
            'warnings' => $validator->warnings(),
        ]);

        return to_route('programs.import.create', ['token' => $token]);
    }

    /**
     * プレビューで確かめた計画を登録し、ロードマップへ移す。
     */
    public function store(StorePlanImportRequest $request, PlanImportDrafts $drafts, ImportPlanService $importer): RedirectResponse
    {
        $user = $request->user();
        $token = $request->validated('token');
        $draft = $drafts->get($user, $token);

        if ($draft === null || $draft['plan'] === null) {
            throw ValidationException::withMessages([
                'token' => 'プレビューの有効期限（'.PlanImportDrafts::TTL_MINUTES.' 分）が切れたか、エラーがあります。もう一度読み込んでください。',
            ]);
        }

        if ($draft['warnings'] !== [] && ! $request->acceptsIgnoredFields()) {
            throw ValidationException::withMessages([
                'accept_ignored' => 'この形式にない項目は保存されません。確かめたらチェックを付けてから登録してください。',
            ]);
        }

        try {
            $program = $importer->handle($user, $draft['plan'], $request->validated('mode'), $request->itemChoices());
        } catch (QueryException $exception) {
            // 検証をすり抜けた DB の制約違反など。トランザクションで全部取り消しているので、何も残っていない。
            report($exception);

            throw ValidationException::withMessages([
                'token' => '登録できませんでした（何も登録していません）。中身を確かめて、もう一度読み込んでください。',
            ]);
        }

        $drafts->forget($user, $token);

        Inertia::flash('toast', ['type' => 'success', 'message' => "「{$program->name}」を取り込みました。"]);

        return to_route('programs.roadmap', $program);
    }
}
