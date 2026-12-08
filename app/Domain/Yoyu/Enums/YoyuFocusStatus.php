<?php

namespace App\Domain\Yoyu\Enums;

/**
 * ヨユウ「頭の中」の項目の状態。
 *
 * yoyu_focus_items.status に文字列で保存する値の一覧（モデルの属性は string のまま）。
 */
enum YoyuFocusStatus: string
{
    /** 未整理。「頭の中」に表示する。新規作成時の既定値。 */
    case Open = 'open';

    /** 後回し。翌日まで寝かせる（snoozed_until を設定する）。 */
    case Snoozed = 'snoozed';

    /** 片付いた。 */
    case Done = 'done';

    /** タスクに変換済み。converted_task_id に変換先のタスクを持つ。 */
    case Tasked = 'tasked';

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
     * 「頭の中」に表示する（まだ片付いていない）状態の値。
     *
     * @return list<string>
     */
    public static function activeValues(): array
    {
        return [self::Open->value, self::Snoozed->value];
    }
}
