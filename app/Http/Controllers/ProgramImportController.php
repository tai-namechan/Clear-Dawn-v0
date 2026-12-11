<?php

namespace App\Http\Controllers;

use App\Http\Requests\Programs\PreviewPlanImportRequest;
use App\Http\Requests\Programs\StorePlanImportRequest;
use App\Models\PlanImportReceipt;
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
    public function create(Request $request, PlanImportDrafts $drafts, PlanImportPreview $preview, ImportPlanService $importer): Response
    {
        $user = $request->user();
        $token = $request->query('token');
        $draft = is_string($token) ? $drafts->get($user, $token) : null;
        $summary = null;

        if (is_string($token) && $draft !== null && $draft['plan'] !== null) {
            $summary = $preview->summarize($user, $draft['plan']);
            // 今見せた登録先を覚え、登録のときに変わっていないかを比べる（R04）。
            $drafts->rememberTarget($user, $token, $importer->targetSnapshot($user, $draft['plan']));
        }

        return Inertia::render('Programs/Import', [
            'token' => $draft !== null ? $token : null,
            'planErrors' => $draft['errors'] ?? [],
            'planWarnings' => $draft !== null && $draft['plan'] !== null ? $draft['warnings'] : [],
            'summary' => $summary,
            'expired' => is_string($token) && $draft === null,
            'example' => (string) file_get_contents(resource_path('plan-import/example.json')),
        ]);
    }

    /**
     * 中身を読み、検証し、プレビューへ移す（エラーがあってもプレビューで一覧にする）。
     */
    public function preview(PreviewPlanImportRequest $request, PlanImportValidator $validator, PlanImportDrafts $drafts, ImportPlanService $importer): RedirectResponse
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
            'target' => $errors === [] ? $importer->targetSnapshot($request->user(), $plan) : null,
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

        if ($draft === null) {
            // 登録は済んでいて下書きだけ消えたあとのやり直し（通信が切れたなど）なら、最初の結果を開く。
            $receipt = PlanImportReceipt::query()->where('user_id', $user->id)->where('token', $token)->first();

            if ($receipt !== null) {
                ImportPlanService::assertSameMode($receipt, $request->validated('mode'));
            }

            if ($receipt?->program !== null) {
                Inertia::flash('toast', ['type' => 'success', 'message' => "「{$receipt->program->name}」はすでに取り込んであります。"]);

                return to_route('programs.roadmap', $receipt->program);
            }
        }

        if ($draft === null || $draft['plan'] === null) {
            throw ValidationException::withMessages([
                'token' => 'プレビューの有効期限（'.PlanImportDrafts::TTL_MINUTES.' 分）が切れたか、エラーがあります。もう一度読み込んでください。',
            ]);
        }

        try {
            $result = $importer->handle($user, $draft['plan'], $request->validated('mode'), $token, $draft['target'] ?? []);
        } catch (QueryException $exception) {
            // 検証をすり抜けた DB の制約違反など。トランザクションで全部取り消しているので、何も残っていない。
            report($exception);

            throw ValidationException::withMessages([
                'token' => '登録できませんでした（何も登録していません）。中身を確かめて、もう一度読み込んでください。',
            ]);
        }

        $drafts->forget($user, $token);
        $program = $result->program;

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $result->alreadyImported ? "「{$program->name}」はすでに取り込んであります。" : "「{$program->name}」を取り込みました。",
        ]);

        return to_route('programs.roadmap', $program);
    }
}
