/**
 * 食事の取込（バーコード・成分表・料理写真・外食）で、調べている途中の結果を待つときの決まり。
 *
 * サーバーは調べる処理をジョブで行い、画面は GET /meals/barcode-lookup/{id} を定期的に問い合わせる。
 * 応答の status を「見つかった・見つからない・失敗・まだ」に分けるのがこのファイルの役割。
 */

/** 問い合わせの間隔（ミリ秒）。 */
export const FOOD_LOOKUP_POLL_INTERVAL_MS = 1000;

/**
 * 待つ時間の上限（ミリ秒）。裏の処理の最長（2回試行 × 120秒 + 待ち10秒 ≒ 約4分）が収まる長さ。
 * これを過ぎたら待つのをやめ、ほかの登録方法へ戻す。
 */
export const FOOD_LOOKUP_MAX_WAIT_MS = 5 * 60 * 1000;

/**
 * @typedef {object} FoodLookupResult 調べた栄養（確認画面の初期値）
 * @property {string | null} name
 * @property {string | null} [brands]
 * @property {string} serving_label
 * @property {string} per
 * @property {number | null} kcal
 * @property {number | null} protein_g
 * @property {number | null} fat_g
 * @property {number | null} carb_g
 */

/**
 * @typedef {{ kind: 'found', result: FoodLookupResult, source: string | null }
 *   | { kind: 'not_found' }
 *   | { kind: 'failed', errorCode: string | null }
 *   | { kind: 'pending', stage: string | null, attempt: number, queuedSeconds: number | null }} FoodLookupPollOutcome
 */

/**
 * 問い合わせの応答を分類する。found なのに結果が無い応答は、まだ途中として扱う。
 * 途中のときは、いまの段階（stage・何回目か・順番待ちの秒数）も返す。
 *
 * @param {{ status?: string, result?: FoodLookupResult | null, source?: string | null, error_code?: string | null, stage?: string | null, attempt?: number, queued_seconds?: number | null }} data
 * @returns {FoodLookupPollOutcome}
 */
export function classifyFoodLookupPoll(data) {
    if (data.status === 'found' && data.result) {
        return {
            kind: 'found',
            result: data.result,
            source: data.source ?? null,
        };
    }

    if (data.status === 'not_found') {
        return { kind: 'not_found' };
    }

    if (data.status === 'failed') {
        return { kind: 'failed', errorCode: data.error_code ?? null };
    }

    return {
        kind: 'pending',
        stage: data.stage ?? null,
        attempt: data.attempt ?? 0,
        queuedSeconds: data.queued_seconds ?? null,
    };
}
