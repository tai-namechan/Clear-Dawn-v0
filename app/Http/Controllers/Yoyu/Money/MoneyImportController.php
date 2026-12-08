<?php

namespace App\Http\Controllers\Yoyu\Money;

use App\Domain\Yoyu\Money\Models\MoneyAccount;
use App\Domain\Yoyu\Money\Models\MoneyImport;
use App\Domain\Yoyu\Money\Services\MoneyCsvImportService;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Yoyu\Money\Concerns\EnsuresMoneyOwnership;
use App\Http\Requests\Yoyu\Money\ConfigureMoneyImportRequest;
use App\Http\Requests\Yoyu\Money\StoreMoneyImportRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Inertia\Inertia;
use Inertia\Response;

/**
 * お金 > CSV の取込（アップロード → 列の対応付け → 実行 → 取り消し）。
 */
class MoneyImportController extends Controller
{
    use EnsuresMoneyOwnership;

    /**
     * 取込の履歴を表示する。
     */
    public function index(Request $request): Response
    {
        $user = $request->user();

        $imports = MoneyImport::query()
            ->withoutUserScope()
            ->where('user_id', $user->id)
            ->orderByDesc('created_at')
            ->limit(100)
            ->get()
            ->map(fn (MoneyImport $import): array => [
                'id' => $import->id,
                'account_id' => $import->account_id,
                'status' => $import->status->value,
                'source_filename' => $import->source_filename,
                'row_count' => $import->row_count,
                'created_at' => $import->created_at?->toIso8601String(),
            ]);

        return Inertia::render('Yoyu/Money/Imports/Index', [
            'imports' => $imports,
        ]);
    }

    /**
     * 取込の画面（アップロード・設定・プレビュー）を表示する。
     */
    public function create(Request $request): Response
    {
        $user = $request->user();

        $accounts = MoneyAccount::query()
            ->withoutUserScope()
            ->where('user_id', $user->id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'type'])
            ->map(fn (MoneyAccount $account): array => [
                'id' => $account->id,
                'name' => $account->name,
                'type' => $account->type->value,
            ]);

        $importId = $request->string('import_id')->toString();
        $importPayload = null;

        if ($importId !== '') {
            $import = MoneyImport::query()
                ->withoutUserScope()
                ->where('user_id', $user->id)
                ->whereKey($importId)
                ->first();

            if ($import !== null) {
                $importPayload = [
                    'id' => $import->id,
                    'account_id' => $import->account_id,
                    'status' => $import->status->value,
                    'source_filename' => $import->source_filename,
                    'row_count' => $import->row_count,
                    'mapping_config' => $import->mapping_config,
                ];
            }
        }

        return Inertia::render('Yoyu/Money/Imports/Create', [
            'accounts' => $accounts,
            'currentImport' => $importPayload,
        ]);
    }

    /**
     * CSV をアップロードして取込を作る（まだ取引は作らない）。
     */
    public function store(
        StoreMoneyImportRequest $request,
        MoneyCsvImportService $importService,
    ): RedirectResponse {
        $data = $request->validated();
        $file = $request->file('file');
        abort_unless($file instanceof UploadedFile, 422);

        $import = $importService->upload(
            $request->user(),
            $file,
            (string) $data['account_id'],
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'CSVをアップロードしました。']);

        return redirect()->route('yoyu.money.imports.create', [
            'import_id' => $import->id,
        ]);
    }

    /**
     * 列の対応付けなどの取込設定を保存する。
     */
    public function configure(
        ConfigureMoneyImportRequest $request,
        MoneyImport $import,
        MoneyCsvImportService $importService,
    ): RedirectResponse {
        $this->ensureOwned($request->user(), $import);

        $importService->configure($request->user(), $import, $request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => '取込設定を保存しました。']);

        return redirect()->route('yoyu.money.imports.create', [
            'import_id' => $import->id,
        ]);
    }

    /**
     * 取込を実行する（取引の作成はジョブで行う）。
     */
    public function execute(
        Request $request,
        MoneyImport $import,
        MoneyCsvImportService $importService,
    ): RedirectResponse {
        $this->ensureOwned($request->user(), $import);

        $importService->execute($request->user(), $import);

        Inertia::flash('toast', ['type' => 'success', 'message' => '取込を開始しました。']);

        return redirect()->route('yoyu.money.imports.index');
    }

    /**
     * 取込で作った取引をまとめて取り消す。
     */
    public function rollback(
        Request $request,
        MoneyImport $import,
        MoneyCsvImportService $importService,
    ): RedirectResponse {
        $this->ensureOwned($request->user(), $import);

        $importService->rollback($request->user(), $import);

        Inertia::flash('toast', ['type' => 'success', 'message' => '取込を取り消しました。']);

        return redirect()->back();
    }
}
