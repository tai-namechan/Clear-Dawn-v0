<?php

namespace App\Domain\Kioku;

/**
 * 記憶の検索用ベクトル（memory_embeddings.status）の生成状態。モデルの属性は string のまま。
 * 記憶そのものの状態（MemoryStatus）とは別物。
 */
enum MemoryEmbeddingStatus: string
{
    /** 生成待ち。 */
    case Pending = 'pending';

    /** 生成中。 */
    case Processing = 'processing';

    /** 生成済み。意味検索に使える。 */
    case Ready = 'ready';

    /** 生成に失敗した。 */
    case Failed = 'failed';
}
