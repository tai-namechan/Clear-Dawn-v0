import { toValue } from 'vue';
import type { MaybeRefOrGetter, Ref } from 'vue';
import { useAsyncPoll } from '@/composables/useAsyncPoll';
import { apiFetch } from '@/lib/apiFetch';
import {
    classifyFoodLookupPoll,
    FOOD_LOOKUP_MAX_WAIT_MS,
    FOOD_LOOKUP_POLL_INTERVAL_MS,
} from '@/lib/foodLookupPoll.mjs';
import type { FoodLookupResult } from '@/lib/foodLookupPoll.mjs';

/** 調べている途中の段階（stage が null のあいだは順番待ち）。 */
export type FoodLookupProgress = {
    stage: string | null;
    attempt: number;
    queuedSeconds: number | null;
};

export type UseFoodLookupPollOptions = {
    /** 待っている lookup の ID（null のあいだは問い合わせない）。 */
    lookupId: Ref<string | null>;
    /** 待つあいだ true（例: step === 'polling'）。false になると止まる。 */
    active: MaybeRefOrGetter<boolean>;
    onFound: (result: FoodLookupResult, source: string | null) => void;
    onNotFound?: () => void;
    /** まだ途中のとき、問い合わせのたびに今の段階を渡す（手順の表示に使う）。 */
    onProgress?: (progress: FoodLookupProgress) => void;
    onFailed: (errorCode: string | null) => void;
    /** 上限（5分）まで待っても終わらなかった。 */
    onTimeout: () => void;
    /** 問い合わせ自体が失敗した（通信エラーなど）。 */
    onNetworkError: () => void;
};

/**
 * 食事の取込で、調べている途中の結果を待つ（BarcodeLookupModal / RestaurantLookupModal で共通）。
 *
 * 1秒ごとに問い合わせ、終わったら（見つかった・見つからない・失敗）対応する関数を1回呼ぶ。
 * 時間の上限・画面が隠れているあいだの一時停止・前の問い合わせ中の重複防止・後片付けは
 * useAsyncPoll に任せる。
 */
export function useFoodLookupPoll(options: UseFoodLookupPollOptions): {
    stop: () => void;
} {
    const poll = useAsyncPoll({
        enabled: () =>
            toValue(options.active) && options.lookupId.value !== null,
        intervalMs: FOOD_LOOKUP_POLL_INTERVAL_MS,
        maxDurationMs: FOOD_LOOKUP_MAX_WAIT_MS,
        onTimeout: options.onTimeout,
        tick: async () => {
            const id = options.lookupId.value;

            if (id === null) {
                return;
            }

            let outcome;

            try {
                outcome = classifyFoodLookupPoll(
                    await apiFetch(`/meals/barcode-lookup/${id}`),
                );
            } catch {
                poll.stop();
                options.onNetworkError();

                return;
            }

            // 待っているあいだに別の lookup に切り替わった、または待つのをやめた（画面が別の手順へ
            // 進んだ）ときは、遅れて届いた応答を捨てる。
            if (options.lookupId.value !== id || !toValue(options.active)) {
                return;
            }

            if (outcome.kind === 'found') {
                options.onFound(outcome.result, outcome.source);
            } else if (outcome.kind === 'not_found') {
                options.onNotFound?.();
            } else if (outcome.kind === 'failed') {
                options.onFailed(outcome.errorCode);
            } else {
                options.onProgress?.({
                    stage: outcome.stage,
                    attempt: outcome.attempt,
                    queuedSeconds: outcome.queuedSeconds,
                });
            }
        },
    });

    return { stop: poll.stop };
}
