<?php

namespace App\Http\Middleware;

use App\Domain\Shared\AI\AiUsageSummary;
use App\Enums\AppFeature;
use App\Support\ColorThemeResolver;
use App\Support\ProductCatalog;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $user !== null ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'theme' => $user->theme->value,
                    // <html data-cd-theme> に入れる値（季節・競技まで決めたもの）
                    'colorTheme' => app(ColorThemeResolver::class)->colorThemeKey($user),
                    // 使う機能（ナビに出す行き先。docs/product/feature-selection.md）
                    'features' => array_map(fn (AppFeature $feature): string => $feature->value, $user->enabledFeatures()),
                ] : null,
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'currentProduct' => ProductCatalog::resolveFromPath($request->path()),
            'products' => $user !== null ? ProductCatalog::all() : [],
            'aiUsageBanner' => $user !== null
                ? app(AiUsageSummary::class)->bannerForUserCached((int) $user->id)
                : null,
        ];
    }
}
