/**
 * 計画の取り込み画面で「なぜ登録できないのか」を伝えるための文（docs/product/plan-import.md「画面の流れ」）。
 */

/** エラーの場所（JSON のパス）の区切りを、画面の言葉にする。 */
const SEGMENT_LABELS = {
    program: 'プログラム',
    schedule: '期間',
    phases: 'フェーズ',
    weeks: '週',
    days: 'DAY',
    steps: 'STEP',
    items: '種目',
    choice: '選択肢',
    options: '選択肢',
    week_prescriptions: '週ごとの指示',
    constraints: 'ルール',
};

/**
 * 検証エラー（`days[0].steps[1].items[0].item: …`）を、場所（「DAY 1 › STEP 2 › 種目 1 の item」）と内容に分ける。
 * 場所が読めないエラー（ファイル全体のエラーなど）は、場所なしで返す。
 *
 * @param {string} error
 * @returns {{ place: string | null, message: string }}
 */
export function describePlanError(error) {
    const separator = error.indexOf(': ');

    if (separator === -1) {
        return { place: null, message: error };
    }

    const path = error.slice(0, separator);
    const message = error.slice(separator + 2);
    const segments = path.split('.');
    const parts = [];
    const fields = [];

    segments.forEach((segment, index) => {
        const match = /^([a-z_]+)(?:\[(\d+)\])?$/.exec(segment);
        const label = match === null ? undefined : SEGMENT_LABELS[match[1]];
        const position = match?.[2];
        const isLast = index === segments.length - 1;

        // 場所の区切り（DAY 1・STEP 2 など）は、項目名が始まる前のものだけ言葉にする。
        if (
            fields.length === 0 &&
            label !== undefined &&
            (position !== undefined || !isLast)
        ) {
            parts.push(
                position !== undefined
                    ? `${label} ${Number(position) + 1}`
                    : label,
            );
        } else {
            fields.push(segment);
        }
    });

    const place = [parts.join(' › '), fields.join('.')]
        .filter(Boolean)
        .join(' の ');

    return { place: place === '' ? null : place, message };
}

/**
 * 計画を作った AI に、直した JSON を出してもらうための文。エラーは場所を JSON のパスのまま渡す（AI が直す場所を見つけやすい）。
 *
 * @param {string[]} errors
 * @returns {string}
 */
export function fixRequestForAi(errors) {
    return [
        'さきほどの計画の JSON を Clear Dawn に取り込もうとしたら、次の問題がありました。',
        'すべて直した JSON だけを出してください（前後に説明文やコードブロックの記号を付けない）。',
        '',
        ...errors.map((error) => `- ${error}`),
    ].join('\n');
}
