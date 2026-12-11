<?php

namespace Tests\Feature;

use App\Domain\Shared\AI\AiGateway;
use App\Enums\FoodLookupStage;
use App\Enums\FoodLookupStatus;
use App\Jobs\LookupFoodLabelOcrJob;
use App\Jobs\LookupOpenFoodFactsJob;
use App\Models\FoodLookupRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * 調べている途中の段階を記録し、画面の問い合わせに返す（解析中の手順表示）。
 */
class FoodLookupProgressTest extends TestCase
{
    use RefreshDatabase;

    public function test_poll_reports_queued_until_a_job_starts_then_the_current_stage(): void
    {
        $user = User::factory()->create();
        $lookup = FoodLookupRequest::factory()->create([
            'user_id' => $user->id,
            'status' => FoodLookupStatus::Pending,
        ]);
        $this->travel(25)->seconds();

        $this->actingAs($user)->getJson(route('meals.barcode-lookup.show', $lookup->id))
            ->assertOk()
            ->assertJson(['status' => 'pending', 'stage' => null, 'attempt' => 0])
            ->assertJsonPath('queued_seconds', fn ($seconds) => $seconds >= 25);

        $lookup->markStage(FoodLookupStage::AskingAi, 2);

        $this->actingAs($user)->getJson(route('meals.barcode-lookup.show', $lookup->id))
            ->assertOk()
            ->assertJson(['status' => 'pending', 'stage' => 'asking_ai', 'attempt' => 2, 'queued_seconds' => null]);
    }

    public function test_a_finished_lookup_is_not_overwritten_by_a_late_stage(): void
    {
        $lookup = FoodLookupRequest::factory()->create(['status' => FoodLookupStatus::Found]);

        $lookup->markStage(FoodLookupStage::AskingAi, 1);

        $this->assertNull($lookup->fresh()->stage);
    }

    public function test_barcode_job_marks_the_database_search_before_calling_open_food_facts(): void
    {
        $lookup = FoodLookupRequest::factory()->create([
            'barcode' => '4901234567894',
            'status' => FoodLookupStatus::Pending,
        ]);
        $stageDuringCall = null;

        Http::fake(function () use ($lookup, &$stageDuringCall) {
            $stageDuringCall = $lookup->fresh()->stage;

            return Http::response(['status' => 0], 404);
        });

        (new LookupOpenFoodFactsJob($lookup->id))->handle();

        $this->assertSame(FoodLookupStage::SearchingDatabase, $stageDuringCall);
        $this->assertSame(FoodLookupStatus::NotFound, $lookup->fresh()->status);
    }

    public function test_label_job_marks_the_ai_step_while_waiting_and_checking_afterwards(): void
    {
        Storage::fake('food-label-ocr');
        config(['meals.label_ocr.disk' => 'food-label-ocr', 'ai.anthropic.api_key' => 'test-key']);
        $lookup = FoodLookupRequest::factory()->ocrPending()->create();
        Storage::disk('food-label-ocr')->put((string) $lookup->temp_image_path, 'fake-jpeg-bytes');
        $stageDuringCall = null;

        Http::fake(function () use ($lookup, &$stageDuringCall) {
            $stageDuringCall = $lookup->fresh()->stage;

            return Http::response([
                'content' => [['type' => 'text', 'text' => '{"serving_label":"100g","per":"100g","kcal":100,"protein_g":1,"fat_g":1,"carb_g":1}']],
                'usage' => ['input_tokens' => 100, 'output_tokens' => 20],
            ], 200);
        });

        (new LookupFoodLabelOcrJob($lookup->id))->handle(app(AiGateway::class));

        $this->assertSame(FoodLookupStage::AskingAi, $stageDuringCall);
        $lookup->refresh();
        $this->assertSame(FoodLookupStatus::Found, $lookup->status);
        $this->assertSame(FoodLookupStage::Checking, $lookup->stage);
    }

    public function test_sending_a_new_label_photo_resets_the_progress(): void
    {
        Storage::fake('food-label-ocr');
        config(['meals.label_ocr.disk' => 'food-label-ocr']);
        Queue::fake();
        $user = User::factory()->create();
        $lookup = FoodLookupRequest::factory()->for($user)->notFound()->create([
            'stage' => FoodLookupStage::SearchingDatabase,
            'attempt' => 1,
            'stage_changed_at' => now(),
        ]);

        $this->actingAs($user)
            ->postJson(route('meals.barcode-lookup.label-image.store', $lookup->id), ['image' => UploadedFile::fake()->image('label.jpg', 800, 600)])
            ->assertStatus(202);

        $lookup->refresh();
        $this->assertSame(FoodLookupStatus::OcrPending, $lookup->status);
        // 前のバーコード照会の段階を残さず、新しい読み取りは順番待ちから表示する。
        $this->assertNull($lookup->stage);
        $this->assertSame(0, $lookup->attempt);
    }
}
