export type BackgroundScene =
    'today' | 'food' | 'condition' | 'practice' | 'settings' | 'plain';

export function backgroundScene(
    component: string | null | undefined,
): BackgroundScene;
