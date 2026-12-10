<?php

namespace App\Http\Controllers\Settings;

use App\Enums\AppFeature;
use App\Http\Controllers\Controller;
use App\Http\Requests\FeatureSelectionRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * 設定 > 機能（使う機能をあとから変える。docs/product/feature-selection.md）。
 */
class FeatureController extends Controller
{
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/Features', [
            'features' => AppFeature::options(),
            'selected' => array_map(
                fn (AppFeature $feature): string => $feature->value,
                $request->user()->enabledFeatures(),
            ),
        ]);
    }

    public function update(FeatureSelectionRequest $request): RedirectResponse
    {
        $request->user()->chooseFeatures($request->selectedFeatures());

        Inertia::flash('toast', ['type' => 'success', 'message' => '使う機能を保存しました。']);

        return to_route('features.edit');
    }
}
