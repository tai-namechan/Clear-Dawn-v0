<?php

namespace App\Support;

/**
 * キューのジョブにかけてよい時間の上限。
 *
 * 本番は Laravel Cloud の Managed queue（Starter プランの Flex）で動き、1 つのジョブは最長 90 秒で
 * 打ち切られる。打ち切られると Laravel の失敗処理（failed()）が呼ばれず、記録が「調べている途中」の
 * まま残る。そうならないよう、各ジョブの $timeout はこの値以下にして、Laravel 側の時間切れが先に
 * 働くようにする（時間切れなら再試行し、試行を使い切れば failed() で失敗として記録する）。
 *
 * ジョブの中で待つ外部への通信（AI・文字起こし・栄養表の検索）の時間切れも、これより短くする。
 */
final class QueueLimits
{
    /** Flex の上限 90 秒から、後片付けの余裕を引いた秒数。 */
    public const JOB_TIMEOUT_SECONDS = 85;
}
