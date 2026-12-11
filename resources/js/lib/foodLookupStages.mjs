/**
 * 食事の取込（バーコード・成分表・料理写真・外食メニュー）で、調べている途中に出す手順の並び。
 *
 * サーバーのジョブは段階（stage）を記録し、問い合わせの応答で返す（app/Enums/FoodLookupStage.php）。
 * stage が null のあいだは、まだジョブが始まっていない（順番待ち）。
 */

/** 順番待ちがこの秒数を超えたら「処理が始まっていない」と知らせる。 */
export const FOOD_LOOKUP_STALL_SECONDS = 20;

/**
 * @typedef {'barcode' | 'label' | 'photo' | 'menu'} FoodLookupKind
 * @typedef {{ key: string, label: string, optional?: boolean }} FoodLookupStageDefinition
 * @typedef {{ key: string, label: string, optional: boolean, state: 'done' | 'current' | 'todo' }} FoodLookupStep
 */

const QUEUED = { key: 'queued', label: '受け付けて、順番を待っています' };

/** @type {Record<FoodLookupKind, FoodLookupStageDefinition[]>} */
export const FOOD_LOOKUP_FLOWS = {
    barcode: [
        QUEUED,
        {
            key: 'searching_database',
            label: '商品データベース（Open Food Facts）で調べています',
        },
    ],
    label: [
        QUEUED,
        { key: 'reading_image', label: '撮った画像を読み込んでいます' },
        { key: 'asking_ai', label: 'AI が成分表を読み取っています' },
        { key: 'checking', label: '読み取った数値を確かめています' },
    ],
    photo: [
        QUEUED,
        { key: 'reading_image', label: '撮った画像を読み込んでいます' },
        { key: 'asking_ai', label: 'AI が料理と量を推定しています' },
        { key: 'checking', label: '推定した数値を確かめています' },
        {
            key: 'searching_database',
            label: 'お店の栄養成分表と照らし合わせています',
            optional: true,
        },
    ],
    menu: [
        QUEUED,
        {
            key: 'searching_database',
            label: 'お店の栄養成分表を調べています',
        },
        { key: 'asking_ai', label: 'AI がメニューの栄養を推定しています' },
        { key: 'checking', label: '推定した数値を確かめています' },
    ],
};

/**
 * 今の段階から、手順ごとの状態（済み・いま・これから）を作る。
 * 知らない段階が来たときは、順番待ちの次（処理が始まった）として扱う。
 *
 * @param {FoodLookupKind} kind
 * @param {string | null | undefined} stage
 * @returns {FoodLookupStep[]}
 */
export function buildFoodLookupSteps(kind, stage) {
    const flow = FOOD_LOOKUP_FLOWS[kind];
    let current = 0;

    if (stage) {
        const index = flow.findIndex((item) => item.key === stage);
        current = index === -1 ? 1 : index;
    }

    return flow.map((item, index) => ({
        key: item.key,
        label: item.label,
        optional: item.optional === true,
        state:
            index < current ? 'done' : index === current ? 'current' : 'todo',
    }));
}

/**
 * 順番待ちのまま処理が始まっていないか（裏の処理係が止まっている疑い）。
 *
 * @param {string | null | undefined} stage
 * @param {number | null | undefined} queuedSeconds
 * @returns {boolean}
 */
export function isFoodLookupStalled(stage, queuedSeconds) {
    return (
        !stage &&
        typeof queuedSeconds === 'number' &&
        queuedSeconds >= FOOD_LOOKUP_STALL_SECONDS
    );
}

/**
 * 経過時間の表示（例: 「8 秒」「1 分 5 秒」）。
 *
 * @param {number} seconds
 * @returns {string}
 */
export function formatElapsed(seconds) {
    const total = Math.max(0, Math.floor(seconds));

    if (total < 60) {
        return `${total} 秒`;
    }

    const rest = total % 60;

    return rest === 0
        ? `${Math.floor(total / 60)} 分`
        : `${Math.floor(total / 60)} 分 ${rest} 秒`;
}
