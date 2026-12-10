import { router } from '@inertiajs/vue3';
import { applyColorTheme } from '@/lib/colorTheme.mjs';

/**
 * サーバーから新しいページを受け取るたびに、ログイン中の利用者のテーマを <html> に当てる。
 *
 * - 最初の表示は app.blade.php がサーバー側で当てている。
 * - `success` を使い `navigate` を使わないのは、ブラウザの戻る・進むで復元されたページの props が
 *   古い（テーマを保存する前の値の）ことがあるため。復元のときは何もせず、いまのテーマのままにする。
 * - ログアウトすると利用者がいなくなり、スタンダードに戻る。
 */
export function initializeColorTheme(): void {
    router.on('success', (event) => {
        applyColorTheme(
            document.documentElement,
            event.detail.page.props.auth?.user?.theme,
        );
    });
}

/**
 * 保存を待たずに、選んだテーマをすぐ全画面に当てる（設定 > 外観）。
 */
export function setColorTheme(theme: string): void {
    applyColorTheme(document.documentElement, theme);
}
