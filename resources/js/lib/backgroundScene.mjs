/**
 * Which wa-modern background a Clear Dawn page uses
 * (docs/clear-dawn-hero-design-guidelines.md, v3).
 */

/** @type {[RegExp, string][]} */
const SCENE_RULES = [
    // The matrix sits on the calm pagoda washi so the cherry blossoms do not compete.
    [/^Dashboard$/, 'settings'],
    [/^(Goals\/|LifeAreas\/)/, 'today'],
    // 食事は毎日の記録が主役なので、テーマの無地の地にする（数字と一覧を読みやすく）。
    [/^Meals\//, 'plain'],
    [/^Records\//, 'condition'],
    [
        /^(Routines|Plans|Sessions|Programs|RoutineItems|History|Videos)\//,
        'practice',
    ],
    [/^settings\//, 'settings'],
];

/**
 * @param {string | null | undefined} component Inertia page component name
 * @returns {'today' | 'food' | 'condition' | 'practice' | 'settings' | 'plain'}
 */
export function backgroundScene(component) {
    const name = String(component ?? '');

    return /** @type {any} */ (
        SCENE_RULES.find(([pattern]) => pattern.test(name))?.[1] ?? 'settings'
    );
}
