<?php

namespace App\Http\Controllers;

use App\Http\Requests\Issues\PreviewIssueImportRequest;
use App\Http\Requests\Issues\StoreIssueImportRequest;
use App\Models\IssueImportReceipt;
use App\Services\IssueImport\ImportIssuesService;
use App\Services\IssueImport\IssueImportDrafts;
use App\Services\IssueImport\IssueImportPreview;
use App\Services\IssueImport\IssueImportReader;
use App\Services\IssueImport\IssueImportValidator;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * 課題の取り込み（docs/product/issue-import.md）。ファイルか貼り付け → プレビュー → 登録。
 */
class IssueImportController extends Controller
{
    /**
     * 取り込みの画面。token があれば、そのプレビュー（要約かエラー）を出す。
     */
    public function create(Request $request, IssueImportDrafts $drafts, IssueImportPreview $preview): Response
    {
        $token = $request->query('token');
        $draft = is_string($token) ? $drafts->get($request->user(), $token) : null;

        return Inertia::render('Issues/Import', [
            'token' => $draft !== null ? $token : null,
            'importErrors' => $draft['errors'] ?? [],
            'importWarnings' => $draft !== null && $draft['issues'] !== null ? $draft['warnings'] : [],
            'summary' => $draft !== null && $draft['issues'] !== null ? $preview->summarize($draft['issues']) : null,
            'expired' => is_string($token) && $draft === null,
            'example' => (string) file_get_contents(resource_path('issue-import/example.json')),
        ]);
    }

    /**
     * 中身を読み、検証し、プレビューへ移す（エラーがあってもプレビューで一覧にする）。
     */
    public function preview(PreviewIssueImportRequest $request, IssueImportReader $reader, IssueImportValidator $validator, IssueImportDrafts $drafts): RedirectResponse
    {
        $read = $reader->read($request->importText());
        $errors = $read['errors'] !== [] ? $read['errors'] : $validator->validate($read['data'], $read['paths']);

        $token = $drafts->put($request->user(), [
            'issues' => $errors === [] ? $validator->issues() : null,
            'errors' => $errors,
            'warnings' => [...$read['warnings'], ...($read['errors'] === [] ? $validator->warnings() : [])],
        ]);

        return to_route('issues.import.create', ['token' => $token]);
    }

    /**
     * プレビューで確かめた課題を登録し、課題の一覧へ移す。
     */
    public function store(StoreIssueImportRequest $request, IssueImportDrafts $drafts, ImportIssuesService $importer): RedirectResponse
    {
        $user = $request->user();
        $token = $request->validated('token');
        $draft = $drafts->get($user, $token);
        $issues = $draft['issues'] ?? null;

        if ($issues === null) {
            // 登録は済んでいて下書きだけ消えたあとのやり直し（通信が切れたなど）なら、作らずに一覧へ。
            $receipt = IssueImportReceipt::query()->where('user_id', $user->id)->where('token', $token)->first();

            if ($receipt === null) {
                throw ValidationException::withMessages([
                    'token' => 'プレビューの有効期限（'.IssueImportDrafts::TTL_MINUTES.' 分）が切れたか、エラーがあります。もう一度読み込んでください。',
                ]);
            }

            $result = ['count' => $receipt->issue_count, 'alreadyImported' => true];
        } else {
            try {
                $result = $importer->handle($user, $issues, $token);
            } catch (QueryException $exception) {
                // 検証をすり抜けた DB の制約違反など。トランザクションで全部取り消しているので、何も残っていない。
                report($exception);

                throw ValidationException::withMessages([
                    'token' => '登録できませんでした（何も登録していません）。中身を確かめて、もう一度読み込んでください。',
                ]);
            }
        }

        $drafts->forget($user, $token);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $result['alreadyImported']
                ? "この取り込み（{$result['count']} 件）は、すでに登録してあります。"
                : "{$result['count']} 件の課題を登録しました。",
        ]);

        return to_route('issues.index');
    }
}
