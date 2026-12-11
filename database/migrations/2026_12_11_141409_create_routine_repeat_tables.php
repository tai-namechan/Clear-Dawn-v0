<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 活動テンプレートの繰り返し設定と、日ごとに作った記録（docs/product/screens/routines.md「繰り返し設定」）。
 * 既存のテンプレート・プラン・実績は変えない。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('routine_repeat_rules', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('routine_id')->unique()->constrained('routines')->cascadeOnDelete();
            $table->json('weekdays'); // ISO の曜日（1=月〜7=日）の重複のない並び。1 つ以上
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->timestamps();
        });

        Schema::create('routine_repeat_occurrences', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('routine_id')->constrained('routines')->cascadeOnDelete();
            $table->date('scheduled_on');
            $table->foreignUlid('routine_plan_id')->nullable()->constrained('routine_plans')->nullOnDelete();
            $table->string('status', 20);
            $table->timestamps();

            // テンプレートと日付の組で 1 回だけ（設定を消して付け直しても、同じ日に二重に作らない）。
            $table->unique(['routine_id', 'scheduled_on']);
            $table->index(['user_id', 'scheduled_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('routine_repeat_occurrences');
        Schema::dropIfExists('routine_repeat_rules');
    }
};
