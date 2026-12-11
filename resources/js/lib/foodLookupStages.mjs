/**
 * 食事の取込（バーコード・成分表・料理写真・外食メニュー）で、調べている途中に出す手順の並び。
 *
 * サーバーのジョブは段階（stage）を記録し、問い合わせの応答で返す（app/Enums/FoodLookupStage.php）。
 * stage が null のあいだは、まだジョブが始まっていない（順番待ち）。
 * 手順の名前は、済み（〜ました）・いま（〜ています）・これから（短い名前）で言い分ける。
 */

/** 順番待ちがこの秒数を超えたら「まだ始まっていません」と知らせる。 */
export const FOOD_LOOKUP_STALL_SECONDS = 20;

/**
 * @typedef {'barcode' | 'label' | 'photo' | 'menu'} FoodLookupKind
 * @typedef {{ key: string, running: string, done: string, todo: string, onlyWhenReached?: boolean }} FoodLookupStageDefinition
 * @typedef {{ key: string, label: string, state: 'done' | 'current' | 'todo' }} FoodLookupStep
 */

/**
 * @param {string} key
 * @param {string} running
 * @param {string} done
 * @param {string} todo
 * @param {boolean} [onlyWhenReached]
 * @returns {FoodLookupStageDefinition}
 */
const stage = (key, running, done, todo, onlyWhenReached = false) => ({
    key,
    running,
    done,
    todo,
    onlyWhenReached,
});

const QUEUED = stage(
    'queued',
    '順番を待っています',
    '受け付けました',
    '受け付ける',
);
const READING = stage(
    'reading_image',
    '写真を読み込んでいます',
    '写真を読み込みました',
    '写真を読み込む',
);
const CHECKING = stage(
    'checking',
    '数値を確かめています',
    '数値を確かめました',
    '数値を確かめる',
);
const STORE_TABLE = (onlyWhenReached = false) =>
    stage(
        'searching_database',
        'お店の栄養成分表を調べています',
        'お店の栄養成分表を調べました',
        'お店の栄養成分表を調べる',
        onlyWhenReached,
    );

/** @type {Record<FoodLookupKind, { title: string, stages: FoodLookupStageDefinition[] }>} */
export const FOOD_LOOKUP_FLOWS = {
    barcode: {
        title: '商品を調べています',
        stages: [
            QUEUED,
            stage(
                'searching_database',
                '商品データベースで調べています',
                '商品データベースで調べました',
                '商品データベースで調べる',
            ),
        ],
    },
    label: {
        title: '成分表を読み取っています',
        stages: [
            QUEUED,
            READING,
            stage(
                'asking_ai',
                'AI が成分表を読み取っています',
                'AI が読み取りました',
                'AI が読み取る',
            ),
            CHECKING,
        ],
    },
    photo: {
        title: '栄養を推定しています',
        stages: [
            QUEUED,
            READING,
            stage(
                'asking_ai',
                'AI が料理と量を推定しています',
                'AI が推定しました',
                'AI が推定する',
            ),
            CHECKING,
            // 店名とメニュー名が分かったときだけ行う。その段階になるまで行を出さない。
            STORE_TABLE(true),
        ],
    },
    menu: {
        title: 'メニューの栄養を調べています',
        stages: [
            QUEUED,
            STORE_TABLE(),
            stage(
                'asking_ai',
                'AI がメニューの栄養を推定しています',
                'AI が推定しました',
                'AI が推定する',
            ),
            CHECKING,
        ],
    },
};

/**
 * 今の段階から、表示する手順（済み・いま・これから）と進み具合を作る。
 * 知らない段階が来たときは、順番待ちの次（処理が始まった）として扱う。
 *
 * @param {FoodLookupKind} kind
 * @param {string | null | undefined} currentStage
 * @returns {{ title: string, subtitle: string, steps: FoodLookupStep[], position: number, total: number, percent: number }}
 */
export function describeFoodLookup(kind, currentStage) {
    const flow = FOOD_LOOKUP_FLOWS[kind];
    const reached = flow.stages.findIndex((item) => item.key === currentStage);
    const visible = flow.stages.filter(
        (item, index) => !item.onlyWhenReached || index <= reached,
    );

    let current = 0;

    if (currentStage) {
        const index = visible.findIndex((item) => item.key === currentStage);
        current = index === -1 ? 1 : index;
    }

    const steps = visible.map((item, index) => {
        const state =
            index < current ? 'done' : index === current ? 'current' : 'todo';

        return {
            key: item.key,
            label:
                state === 'done'
                    ? item.done
                    : state === 'current'
                      ? item.running
                      : item.todo,
            state,
        };
    });

    return {
        title: flow.title,
        subtitle: visible[current]?.running ?? '',
        steps,
        position: current + 1,
        total: visible.length,
        // いまの手順の途中まで進んでいる見た目にする（済んだ数 + 半分）。
        percent: Math.round(((current + 0.5) / visible.length) * 100),
    };
}

/**
 * 順番待ちのまま処理が始まっていないか（裏の処理係が止まっている疑い）。
 *
 * @param {string | null | undefined} currentStage
 * @param {number | null | undefined} queuedSeconds
 * @returns {boolean}
 */
export function isFoodLookupStalled(currentStage, queuedSeconds) {
    return (
        !currentStage &&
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
