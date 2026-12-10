<?php

namespace App\Http\Controllers;

use App\Enums\AppFeature;
use App\Http\Requests\FeatureSelectionRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * 初回の機能の選択（docs/product/feature-selection.md）。
 */
class FeatureSelectionController extends Controller
{
    /**
     * 使う機能を選ぶ画面。最初は全部選んだ状態で出す（不要なものを外す）。
     */
    public function edit(Request $request): Response|RedirectResponse
    {
        if ($request->user()->hasChosenFeatures()) {
            return redirect()->route('dashboard');
        }

        return Inertia::render('onboarding/Features', [
            'features' => AppFeature::options(),
            'selected' => AppFeature::values(),
        ]);
    }

    /**
     * 選んだ機能を保存し、ホームへ移す。
     */
    public function store(FeatureSelectionRequest $request): RedirectResponse
    {
        $request->user()->chooseFeatures($request->selectedFeatures());

        return redirect()->route('dashboard');
    }
}
