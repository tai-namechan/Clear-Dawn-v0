import { createInertiaApp } from '@inertiajs/vue3';
import { initializeTheme } from '@/composables/useAppearance';
import { initializeColorTheme } from '@/composables/useColorTheme';
import AppLayout from '@/layouts/AppLayout.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import OsShellLayout from '@/layouts/OsShellLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { initializeFlashToast } from '@/lib/flashToast';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            case name === 'PublicLandingPage':
                return null;
            case name.startsWith('auth/') && name !== 'auth/ConfirmPassword':
                return AuthLayout;
            // 初回の機能の選択は、ナビを出さずに登録と同じ落ち着いた画面で見せる。
            case name.startsWith('onboarding/'):
                return AuthLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            case name.startsWith('Yoyu/') || name.startsWith('Kioku/'):
                return OsShellLayout;
            default:
                return AppLayout;
        }
    },
    progress: {
        color: '#4B5563',
    },
});

// Clear Dawn v0 is light-mode only.
initializeTheme();

// 利用者が選んだ見た目のテーマ（設定 > 外観）を、画面を移るたびに当てる。
initializeColorTheme();

// This will listen for flash toast data from the server...
initializeFlashToast();
