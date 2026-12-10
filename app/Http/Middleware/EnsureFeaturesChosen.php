<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * 使う機能をまだ選んでいない利用者を、初回の選択画面へ移す（docs/product/feature-selection.md）。
 * ホーム（ログイン後に最初に開く画面）にだけ付ける。
 */
class EnsureFeaturesChosen
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && ! $user->hasChosenFeatures()) {
            return redirect()->route('onboarding.features.edit');
        }

        return $next($request);
    }
}
