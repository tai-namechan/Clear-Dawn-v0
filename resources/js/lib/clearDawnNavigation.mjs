/**
 * Clear Dawn のメインナビ定義（docs/product/information-architecture.md）。サイドバーとモバイル下部ナビで共有する。
 *
 * - 主な行き先は「今日・食事・コンディション・実行・練習」の 4 つ。テーマを変えても順番と位置は変えない。
 * - 設定は主な行き先に入れない。サイドバーでは下に分けて置き、スマホではヘッダーのユーザーメニューから開く。
 * - 目標・動画はナビに置かず、ルーティン画面に入口を置く（表示中は「実行・練習」を選択状態にする）。
 */

/** @typedef {'today' | 'meals' | 'condition' | 'practice' | 'settings'} ClearDawnNavKey */

/**
 * @typedef {object} ClearDawnNavItem
 * @property {ClearDawnNavKey} key
 * @property {string} label 表示名（サイドバー・下部ナビ共通）
 * @property {string} href
 * @property {string[]} paths 選択状態にするパスの前方一致
 */

/** @type {ClearDawnNavItem[]} */
export const clearDawnNavItems = [
    {
        key: 'today',
        label: '今日',
        href: '/dashboard',
        paths: ['/dashboard', '/life-areas'],
    },
    {
        key: 'meals',
        label: '食事',
        href: '/meals',
        paths: ['/meals'],
    },
    {
        key: 'condition',
        label: 'コンディション',
        href: '/records',
        paths: ['/records'],
    },
    {
        key: 'practice',
        label: '実行・練習',
        href: '/routines',
        paths: [
            '/routines',
            '/programs',
            '/plans',
            '/sessions',
            '/routine-items',
            '/history',
            '/goals',
            '/videos',
        ],
    },
];

/**
 * 利用者が選んだ機能だけを、決まった順番で返す（docs/product/feature-selection.md）。
 * 選択がないとき（ログイン前・古いデータ）は全部。
 *
 * @param {string[] | null | undefined} features 選んだ機能の key
 * @returns {ClearDawnNavItem[]}
 */
export function navItemsFor(features) {
    if (!Array.isArray(features) || features.length === 0) {
        return clearDawnNavItems;
    }

    return clearDawnNavItems.filter((item) => features.includes(item.key));
}

/** サイドバーの下に分けて置く設定（下部ナビには置かない）。 @type {ClearDawnNavItem} */
export const clearDawnSettingsNavItem = {
    key: 'settings',
    label: '設定',
    href: '/settings/profile',
    paths: ['/settings'],
};

/**
 * @param {string[]} paths
 * @param {string} currentPath クエリを含んでもよい
 * @returns {boolean}
 */
export function isNavPathActive(paths, currentPath) {
    const path = currentPath.split('?')[0] ?? '';

    return paths.some(
        (prefix) => path === prefix || path.startsWith(prefix + '/'),
    );
}
