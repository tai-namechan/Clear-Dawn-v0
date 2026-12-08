<?php

namespace App\Http\Controllers\Settings;

use App\Domain\Kioku\Services\CleanupUserKiokuAudioService;
use App\Domain\Yoyu\Money\Services\CleanupUserYoyuMoneyFilesService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Show the user's profile settings page.
     */
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/Profile', [
            'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
            'emailVerified' => $request->user()->hasVerifiedEmail(),
            'status' => $request->session()->get('status'),
        ]);
    }

    /**
     * メールアドレス変更の上限（1ユーザーあたり、この秒数のあいだにこの回数まで）。
     * 変更のたびに確認メールが送られるため、2つのアドレスの往復で
     * メールを無制限に送れないようにする。
     */
    public const EMAIL_CHANGES_PER_WINDOW = 3;

    public const EMAIL_CHANGE_WINDOW_SECONDS = 3600;

    /**
     * プロフィール（名前・メールアドレス）を更新する。
     *
     * メールアドレスが変わったときは確認済みの状態を外し、確認メールを送る。
     * 変更回数が上限を超えたときは、確認メールを送れない状態で保存しないよう、
     * 変更そのものを受け付けない。
     *
     * @throws ValidationException メールアドレスの変更回数が上限を超えたとき
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->validated());

        $emailChanged = $request->user()->isDirty('email');

        if ($emailChanged) {
            $this->countEmailChange($request->user()->getKey());
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        if ($emailChanged) {
            $request->user()->sendEmailVerificationNotification();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile updated.')]);

        return to_route('profile.edit');
    }

    /**
     * メールアドレス変更を1回数える。上限に達していれば例外で止める。
     *
     * @throws ValidationException
     */
    private function countEmailChange(int|string $userId): void
    {
        $key = 'profile-email-change:'.$userId;

        if (RateLimiter::tooManyAttempts($key, self::EMAIL_CHANGES_PER_WINDOW)) {
            $minutes = (int) ceil(RateLimiter::availableIn($key) / 60);

            throw ValidationException::withMessages([
                'email' => "メールアドレスの変更回数が上限に達しました。{$minutes}分ほど待ってからもう一度お試しください。",
            ]);
        }

        RateLimiter::hit($key, self::EMAIL_CHANGE_WINDOW_SECONDS);
    }

    /**
     * Delete the user's profile.
     *
     * Kioku audio originals and Yoyu Money import files are removed from
     * private storage first (while DB path metadata still exists). FK
     * cascade would otherwise drop the rows without firing Eloquent
     * deleted events, leaving orphan files.
     */
    public function destroy(
        ProfileDeleteRequest $request,
        CleanupUserKiokuAudioService $cleanupKiokuAudio,
        CleanupUserYoyuMoneyFilesService $cleanupYoyuMoneyFiles,
    ): RedirectResponse {
        $user = $request->user();

        $cleanupKiokuAudio->deleteForUser($user);
        $cleanupYoyuMoneyFiles->deleteForUser($user);

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
