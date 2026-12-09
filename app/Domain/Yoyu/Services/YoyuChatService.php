<?php

namespace App\Domain\Yoyu\Services;

use App\Domain\Kioku\Services\RecallService;
use App\Domain\Shared\AI\AiGateway;
use App\Domain\Shared\AI\PromptTemplate;
use App\Domain\Shared\AI\QuotaExceededException;
use App\Domain\Yoyu\Data\ClearDawnHand;
use App\Domain\Yoyu\Models\YoyuTask;
use App\Models\User;
use Throwable;

/**
 * ヨユウの AI 秘書チャットに1回返信する。
 *
 * 未完了タスク・Clear Dawn の一手・キオクの関連記憶を文脈にまとめ、
 * 高性能枠の AI に問い合わせる（有料。AI 利用枠の予約・確定は AiGateway 側）。
 * AI が使えないとき（利用上限・接続エラー）は、例外を投げずに案内文を返す。
 */
final class YoyuChatService
{
    /** 文脈に入れるキオクの関連記憶の件数。 */
    public const RECALL_LIMIT = 5;

    /** 会話履歴として AI に渡す最大件数（古いものから捨てる）。 */
    public const HISTORY_LIMIT = 30;

    /** 返信の最大トークン数（Claude 5.5 世代の tokenizer に合わせ、4.x 世代で決めた 1100 の約1.4倍）。 */
    public const MAX_OUTPUT_TOKENS = 1540;

    public const QUOTA_EXCEEDED = 'quota_exceeded';

    public const CONNECTION_ERROR = 'connection_error';

    public function __construct(
        private AiGateway $ai,
        private RecallService $recall,
        private ClearDawnHandService $handService,
        private YoyuTaskListQuery $tasks,
    ) {}

    /**
     * 利用者のメッセージに返信する。
     *
     * @param  list<array{role: string, content: string}>  $history  これまでの会話（古い順）
     * @return array{reply: string, error_code: string|null, recall_count: int}
     *                                                                          error_code は AI が使えなかったときだけ入る
     */
    public function reply(User $user, string $message, array $history): array
    {
        $recallLines = $this->recall->for((int) $user->id, $message, self::RECALL_LIMIT);

        try {
            $result = $this->ai->complete(
                userId: (int) $user->id,
                feature: 'yoyu.chat',
                prompt: PromptTemplate::make(
                    'yoyu.chat.v1',
                    "あなたはユーザー専属のAI秘書「ヨユウ」です。短く・優先順位を明確に・安心できる口調で答えます。タスク追加を提案する場合のみ末尾に [[TASK: 内容]] を付けます。\n\n"
                        .$this->liveContext($user, $recallLines),
                    '',
                ),
                tier: 'strong',
                maxTokens: self::MAX_OUTPUT_TOKENS,
                messages: $this->messages($message, $history),
            );

            return ['reply' => trim($result['text']), 'error_code' => null, 'recall_count' => count($recallLines)];
        } catch (QuotaExceededException) {
            return [
                'reply' => '今月のAI利用上限に達しました。原文の保存やタスク操作など、AI以外の機能は引き続き使えます。',
                'error_code' => self::QUOTA_EXCEEDED,
                'recall_count' => count($recallLines),
            ];
        } catch (Throwable) {
            return [
                'reply' => '接続エラーです。少し待ってからもう一度送ってください。',
                'error_code' => self::CONNECTION_ERROR,
                'recall_count' => count($recallLines),
            ];
        }
    }

    /**
     * システムプロンプトに入れる「今」の文脈（未完了タスク・一手・関連記憶）。
     *
     * @param  list<string>  $recallLines
     */
    private function liveContext(User $user, array $recallLines): string
    {
        $hand = $this->handService->forUser($user);
        $handLabel = $hand instanceof ClearDawnHand ? $hand->title : '（未設定）';

        $taskLines = $this->tasks->openForChat($user)
            ->map(fn (YoyuTask $task): string => "- [{$task->status}] {$task->title}")
            ->implode("\n");

        return "タスク:\n{$taskLines}\nClear Dawnの一手: {$handLabel}\n過去:\n".implode("\n", $recallLines);
    }

    /**
     * AI に送るメッセージ列。先頭の2件は文脈を読ませるための固定のやり取りで、
     * 最後は必ず利用者の今回のメッセージにする。
     *
     * @param  list<array{role: string, content: string}>  $history
     * @return list<array{role: string, content: string}>
     */
    private function messages(string $message, array $history): array
    {
        $messages = [
            ['role' => 'user', 'content' => 'コンテキストを理解したら「準備OK」とだけ返してください。'],
            ['role' => 'assistant', 'content' => '準備OK'],
        ];

        foreach (array_slice($history, -self::HISTORY_LIMIT) as $entry) {
            $messages[] = ['role' => $entry['role'], 'content' => $entry['content']];
        }

        $messages[] = ['role' => 'user', 'content' => $message];

        return $messages;
    }
}
