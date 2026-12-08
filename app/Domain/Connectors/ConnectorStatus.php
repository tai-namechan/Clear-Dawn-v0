<?php

namespace App\Domain\Connectors;

/**
 * 外部連携（connectors.status）に保存する接続状態。モデルの属性は string のまま。
 *
 * 画面に出す状態（Calendar\CalendarConnectionStatus）とは別物で、
 * 変換は CachedGoogleCalendarProvider が行う。
 */
enum ConnectorStatus: string
{
    /** 作成直後（まだ同期していない）。 */
    case Idle = 'idle';

    /** 同期中。 */
    case Syncing = 'syncing';

    /** 同期済みで使える。 */
    case Connected = 'connected';

    /** 同期・トークン更新に失敗した（last_error_code に理由）。 */
    case Error = 'error';

    /**
     * 接続解除の処理中。この状態の連携には同期・トークン更新から書き込まない
     * （解除の途中で状態やトークンを戻さないため）。
     */
    case Revoking = 'revoking';
}
