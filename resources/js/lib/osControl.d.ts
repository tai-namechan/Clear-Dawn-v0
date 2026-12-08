/** 入力欄の大きさ。md は通常のフォーム、sm は一覧の行の中などの小さい入力。 */
export type OsControlSize = 'md' | 'sm';

/** フォーカス時の輪の色。画面の製品（ヨユウ / キオク）に合わせる。 */
export type OsControlTone = 'yoyu' | 'kioku';

export function osControlClass(
    size: OsControlSize,
    tone: OsControlTone,
): string;

export function applyModelModifiers(
    value: string,
    modifiers: Partial<Record<'number' | 'trim', true>>,
): string | number;
