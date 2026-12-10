<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 利用者が使う機能（docs/product/feature-selection.md）。
     * 既存の利用者は全機能を選んだ状態にし、初回の選択画面を出さない。新しい利用者は未選択（null）から始まる。
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->json('features')->nullable()->after('theme_sport');
            $table->timestamp('features_chosen_at')->nullable()->after('features');
        });

        DB::table('users')->update([
            'features' => json_encode(['today', 'meals', 'condition', 'practice']),
            'features_chosen_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['features', 'features_chosen_at']);
        });
    }
};
