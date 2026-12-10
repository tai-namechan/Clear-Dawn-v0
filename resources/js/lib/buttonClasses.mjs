import { clsx } from 'clsx';
import { extendTailwindMerge } from 'tailwind-merge';

/**
 * 共通のボタン部品（components/ui/button）の class をまとめる。
 *
 * 既定のボタンは、テーマの背景色（bg-primary）の上にテーマのグラデーション
 * （bg-(image:--cd-theme-accent-image)。和モダンなど）を重ねる。
 * 通常の twMerge は背景色と背景画像を別物として両方残すため、呼び出し側が
 * 自分の背景色（bg-os-kioku など）を渡すと、グラデーションがその色を覆ってしまう。
 * ここでは後から来た背景色が、それより前の背景画像を打ち消すようにする。
 */
const twMergeButton = extendTailwindMerge({
    extend: {
        conflictingClassGroups: {
            'bg-color': ['bg-image'],
        },
    },
});

/**
 * @param {...import('clsx').ClassValue} inputs
 * @returns {string}
 */
export function mergeButtonClasses(...inputs) {
    return twMergeButton(clsx(inputs));
}
