<?php

namespace App\Enums;

/**
 * 食品の照合・読み取り・推定ジョブが今どこまで進んでいるか（画面の手順表示に使う）。
 *
 * 状態（FoodLookupStatus）は結果を表し、段階は途中経過だけを表す。
 * null は「まだジョブが始まっていない（順番待ち）」の意味。
 */
enum FoodLookupStage: string
{
    /** 撮った画像を読み込んでいる。 */
    case ReadingImage = 'reading_image';

    /** AI に読み取り・推定を頼んで、返事を待っている。 */
    case AskingAi = 'asking_ai';

    /** 外部の栄養データベース（Open Food Facts・チェーン店の栄養表）を調べている。 */
    case SearchingDatabase = 'searching_database';

    /** 返ってきた内容を確かめて、結果にまとめている。 */
    case Checking = 'checking';
}
