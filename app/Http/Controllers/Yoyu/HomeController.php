<?php

namespace App\Http\Controllers\Yoyu;

use App\Domain\Connectors\Calendar\CalendarEventData;
use App\Domain\Connectors\Calendar\CalendarSyncCoordinator;
use App\Domain\Yoyu\Data\BriefingContext;
use App\Domain\Yoyu\Enums\YoyuFocusStatus;
use App\Domain\Yoyu\Models\YoyuFocusItem;
use App\Domain\Yoyu\Models\YoyuTask;
use App\Domain\Yoyu\Services\BriefingContextBuilder;
use App\Domain\Yoyu\Services\CaptureFocusItemService;
use App\Domain\Yoyu\Services\ConvertFocusItemToTaskService;
use App\Domain\Yoyu\Services\EnsureTodayBriefingService;
use App\Domain\Yoyu\Services\YoyuChatService;
use App\Domain\Yoyu\Services\YoyuTaskListQuery;
use App\Http\Controllers\Controller;
use App\Http\Requests\Yoyu\StoreYoyuFocusRequest;
use App\Http\Requests\Yoyu\StoreYoyuTaskRequest;
use App\Http\Requests\Yoyu\UpdateYoyuFocusRequest;
use App\Http\Requests\Yoyu\UpdateYoyuTaskRequest;
use App\Http\Requests\Yoyu\YoyuChatRequest;
use App\Http\Resources\Yoyu\YoyuBriefingResource;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * ヨユウのホーム画面（今日・タスク・頭の中・AI 秘書の各タブ）と、そこからの操作。
 *
 * 画面の組み立てと入出力だけを担当し、保存・変換・AI 呼び出しは
 * Domain\Yoyu\Services の各 Service に任せる。
 * 他人のタスク・項目は全体スコープ（BelongsToUser）で見つからず 404 になり、
 * 各操作でも所有者を確かめる（二重の防御）。
 */
class HomeController extends Controller
{
    /**
     * ホーム画面を表示する。重い値（予定・ブリーフィング等）は遅延評価し、
     * タブ切替（partial reload）では再計算しない。
     */
    public function index(
        Request $request,
        BriefingContextBuilder $contextBuilder,
        CalendarSyncCoordinator $syncCoordinator,
        EnsureTodayBriefingService $ensureTodayBriefing,
        YoyuTaskListQuery $taskList,
    ): Response {
        $user = $request->user();

        // DB staleness check + queue dispatch only; never synchronous Google HTTP.
        $syncCoordinator->syncIfStale($user);

        // 重い入力（カレンダー・想起・ギャップ分析・ブリーフィング）は遅延クロージャ +
        // メモ化で解決する。サイドバーのタブ切替は only=['tab'] の partial reload に
        // なるため、これらは一切再計算されない（初回・フル遷移時のみ実行される）。
        $context = null;
        $resolveContext = function () use (&$context, $contextBuilder, $user): BriefingContext {
            return $context ??= $contextBuilder->build($user, CarbonImmutable::now());
        };

        $briefingProps = null;
        $resolveBriefing = function () use (&$briefingProps, $ensureTodayBriefing, $user): array {
            if ($briefingProps === null) {
                // First Today access for the local day: create row + dispatch once (after commit).
                $ensured = $ensureTodayBriefing->ensure($user);
                $briefingProps = (new YoyuBriefingResource($ensured['briefing']))->resolve();
            }

            return $briefingProps;
        };

        return Inertia::render('Yoyu/Index', [
            'tasks' => fn () => $taskList->forTasksTab($user),
            'focusItems' => fn () => YoyuFocusItem::query()
                ->with('memory')
                ->where('user_id', $user->id)
                ->whereIn('status', YoyuFocusStatus::activeValues())
                ->orderByDesc('created_at')
                ->get()
                ->map(fn (YoyuFocusItem $item) => [
                    'id' => $item->id,
                    'status' => $item->status,
                    'text' => $item->memory !== null ? (string) $item->memory->raw_content : '',
                    'memory_id' => $item->memory_id,
                ]),
            'briefing' => fn () => $resolveBriefing()['body'],
            'briefingStatus' => fn () => $resolveBriefing()['status'],
            'structuredBriefing' => fn () => $resolveBriefing()['structured'],
            'calendar' => fn () => array_map(
                fn (CalendarEventData $event): array => $event->toClientArray($resolveContext()->timezone),
                $resolveContext()->calendar->timedEvents(),
            ),
            'calendarConnection' => fn () => [
                'status' => $resolveContext()->calendar->connectionStatus->value,
                'synced_at' => $resolveContext()->calendar->syncedAt?->toIso8601String(),
                'is_stale' => $resolveContext()->calendar->isStale,
                'warning_code' => $resolveContext()->calendar->warningCode,
                'account_email' => $resolveContext()->calendar->accountEmail,
                'all_day_titles' => $resolveContext()->calendar->allDayTitles(),
            ],
            'clearDawnHand' => fn () => $resolveContext()->hand?->toClientArray(),
            'analysis' => fn () => $resolveContext()->analysisArray(),
            'travelLead' => fn () => $resolveContext()->travelLead,
            'recallPreview' => fn () => $resolveContext()->recallLines,
            'tab' => $request->string('tab')->toString() ?: 'today',
            // session pull はクロージャ内で行い、partial reload で値が破棄されないようにする
            'chatReply' => fn () => $request->session()->pull('chat_reply'),
            'chatErrorCode' => fn () => $request->session()->pull('chat_error_code'),
            'chatRecallCount' => fn () => $request->session()->pull('chat_recall_count'),
        ]);
    }

    /**
     * タスクを1件追加する。状態・見積もりを省略するとモデルの既定値になる。
     */
    public function storeTask(StoreYoyuTaskRequest $request): RedirectResponse
    {
        YoyuTask::query()->create([
            'user_id' => $request->user()->id,
            ...array_filter($request->safe()->only(['title', 'estimate_minutes', 'status']), fn ($value) => $value !== null),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'タスクを追加しました。']);

        return redirect()->route('yoyu.home', ['tab' => 'tasks']);
    }

    /**
     * タスクの状態・見積もりを更新する。
     */
    public function updateTask(UpdateYoyuTaskRequest $request, YoyuTask $task): RedirectResponse
    {
        abort_unless((int) $task->user_id === (int) $request->user()->id, 404);

        $data = $request->validated();
        $task->update(array_intersect_key($data, array_flip(['status', 'estimate_minutes'])));

        return redirect()->route('yoyu.home', ['tab' => 'tasks']);
    }

    /**
     * タスクを削除する。
     */
    public function destroyTask(Request $request, YoyuTask $task): RedirectResponse
    {
        abort_unless((int) $task->user_id === (int) $request->user()->id, 404);
        $task->delete();

        return redirect()->route('yoyu.home', ['tab' => 'tasks']);
    }

    /**
     * 「頭の中」に書き出す。原文はキオクにも記憶として保存される。
     */
    public function storeFocus(StoreYoyuFocusRequest $request, CaptureFocusItemService $capture): RedirectResponse
    {
        $capture->capture($request->user(), $request->validated('text'));

        Inertia::flash('toast', ['type' => 'success', 'message' => '頭の中に下ろしました（キオクにも保存）。']);

        return redirect()->route('yoyu.home', ['tab' => 'mind']);
    }

    /**
     * 「頭の中」の項目の状態を変える。convert_to_task ならタスクに変換する
     * （同じ項目を何度変換してもタスクは1件）。
     */
    public function updateFocus(
        UpdateYoyuFocusRequest $request,
        YoyuFocusItem $focus,
        ConvertFocusItemToTaskService $convert,
    ): RedirectResponse {
        abort_unless((int) $focus->user_id === (int) $request->user()->id, 404);

        if ($request->wantsTaskConversion()) {
            $result = $convert->convert($focus);
            Inertia::flash('toast', [
                'type' => 'success',
                'message' => $result['created'] ? 'タスクに変換しました。' : 'すでにタスクに変換済みです。',
            ]);

            return redirect()->route('yoyu.home', ['tab' => 'mind']);
        }

        $status = YoyuFocusStatus::from($request->validated('status'));
        $focus->update([
            'status' => $status->value,
            'snoozed_until' => $status === YoyuFocusStatus::Snoozed ? now()->addDay() : null,
        ]);

        return redirect()->route('yoyu.home', ['tab' => 'mind']);
    }

    /**
     * 今日のブリーフィングを作り直す（生成中なら何もしない）。
     */
    public function regenerateBriefing(
        Request $request,
        EnsureTodayBriefingService $ensureTodayBriefing,
    ): RedirectResponse {
        $result = $ensureTodayBriefing->regenerate($request->user());

        if ($result['already_running']) {
            Inertia::flash('toast', [
                'type' => 'info',
                'message' => '朝ブリーフィングはすでに生成中です。',
            ]);
        } elseif ($result['dispatched']) {
            Inertia::flash('toast', [
                'type' => 'success',
                'message' => '朝ブリーフィングの生成を開始しました。',
            ]);
        }

        return redirect()->route('yoyu.home', ['tab' => 'today']);
    }

    /**
     * AI 秘書に1回質問する。返信はセッション経由で次の画面表示に渡す。
     */
    public function chat(YoyuChatRequest $request, YoyuChatService $chat): RedirectResponse
    {
        $result = $chat->reply($request->user(), $request->validated('message'), $request->history());

        $redirect = redirect()
            ->route('yoyu.home', ['tab' => 'chat'])
            ->with('chat_reply', $result['reply'])
            ->with('chat_recall_count', $result['recall_count']);

        if ($result['error_code'] !== null) {
            $redirect->with('chat_error_code', $result['error_code']);
        }

        return $redirect;
    }
}
