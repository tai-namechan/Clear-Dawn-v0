export type SharedUser = {
    id: number;
    name: string;
    email: string;
    /** 見た目のテーマ（App\Enums\AppTheme の値） */
    theme: string;
    /** <html data-cd-theme> に入れる値（季節・競技まで決めたもの。例: season-winter） */
    colorTheme: string;
    /** 使う機能（ナビに出す行き先の key。docs/product/feature-selection.md） */
    features: string[];
};

export type User = SharedUser & {
    avatar?: string;
    email_verified_at?: string | null;
    two_factor_enabled?: boolean;
    created_at?: string;
    updated_at?: string;
    [key: string]: unknown;
};

export type Auth = {
    user: SharedUser | null;
};

/* @chisel-passkeys */
export type Passkey = {
    id: number;
    name: string;
    authenticator: string | null;
    created_at_diff: string;
    last_used_at_diff: string | null;
};
/* @end-chisel-passkeys */

export type TwoFactorConfigContent = {
    title: string;
    description: string;
    buttonText: string;
};
