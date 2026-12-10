import { router } from '@inertiajs/vue3';
import { applyColorTheme } from '@/lib/colorTheme.mjs';

/**
 * 画面を移るたびに、ログイン中の利用者のテーマを <html> に当てる。
 * 最初の表示は app.blade.php がサーバー側で当てている。ログアウトするとスタンダードに戻る。
 */
export function initializeColorTheme(): void {
    router.on('navigate', (event) => {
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
