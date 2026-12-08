<?php

namespace Tests;

use Carbon\Carbon;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Fortify\Features;

abstract class TestCase extends BaseTestCase
{
    /**
     * Passwords the faked Have I Been Pwned API reports as leaked.
     *
     * @var list<string>
     */
    protected array $pwnedPasswords = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Http::preventStrayRequests();
        $this->fakePwnedPasswordsApi();
        $this->travelToConfiguredNow();
    }

    /**
     * 環境変数 TESTS_NOW があれば、その日時を「今」としてテストを実行する。
     *
     * 実行する日によって結果が変わるテスト（固定の日付と本物の今日を比べている等）を
     * 見つけるための仕組み。CI では未来の日付でも全テストを流す（.github/workflows/ci.yml）。
     * テストの中で travelTo / setTestNow した場合は、そちらが優先される。
     */
    protected function travelToConfiguredNow(): void
    {
        $now = getenv('TESTS_NOW');

        if (is_string($now) && $now !== '') {
            $this->travelTo(Carbon::parse($now));
        }
    }

    /**
     * Answer Password::uncompromised() lookups locally, the same way the real
     * k-anonymity range API does, so the production password rules run in
     * tests without leaving the machine.
     */
    protected function fakePwnedPasswordsApi(): void
    {
        Http::fake([
            'api.pwnedpasswords.com/range/*' => function (Request $request) {
                $hashPrefix = strtoupper(Str::afterLast($request->url(), '/'));

                $body = collect($this->pwnedPasswords)
                    ->map(fn (string $password): string => strtoupper(sha1($password)))
                    ->filter(fn (string $hash): bool => str_starts_with($hash, $hashPrefix))
                    ->map(fn (string $hash): string => substr($hash, 5).':1000')
                    ->implode("\n");

                return Http::response($body);
            },
        ]);
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }

    /**
     * Build an Http::fake URL pattern from config/ai.php (no hardcoded hosts).
     */
    protected function anthropicFakePattern(): string
    {
        $host = parse_url((string) config('ai.anthropic.base_url'), PHP_URL_HOST);

        return ($host ?: 'api.anthropic.com').'/*';
    }
}
