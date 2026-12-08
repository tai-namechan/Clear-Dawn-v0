<?php

namespace App\Domain\Yoyu\Enums;

/**
 * ヨユウのタスクの状態。
 *
 * yoyu_tasks.status に文字列で保存する値の一覧（モデルの属性は string のまま）。
 * 入力検証・「まだ終わっていないタスク」の判定・画面の分類は、この定義を基準にする。
 */
enum YoyuTaskStatus: string
{
    /** 受信箱。まだ予定に入れていない。 */
    case Inbox = 'inbox';

    /** やる予定。新規作成時の既定値。 */
    case Planned = 'planned';

    /** 着手中。 */
    case Doing = 'doing';

    /** 完了。 */
    case Done = 'done';

    /** 後回し。 */
    case Snoozed = 'snoozed';

    /** 取りやめ。画面には出さない。 */
    case Cancelled = 'cancelled';

    /**
     * 保存できる全ての値。
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * まだ終わっていない（完了でも取りやめでもない）状態の値。
     * ブリーフィング・AI 秘書の文脈・未完了タスクの一覧で使う。
     *
     * @return list<string>
     */
    public static function openValues(): array
    {
        return array_values(array_map(
            fn (self $status): string => $status->value,
            array_filter(self::cases(), fn (self $status): bool => $status->isOpen()),
        ));
    }

    /**
     * 終わった（完了・取りやめ）状態の値。
     *
     * @return list<string>
     */
    public static function closedValues(): array
    {
        return [self::Done->value, self::Cancelled->value];
    }

    /**
     * まだ終わっていない状態か。
     */
    public function isOpen(): bool
    {
        return ! in_array($this->value, self::closedValues(), true);
    }
}
