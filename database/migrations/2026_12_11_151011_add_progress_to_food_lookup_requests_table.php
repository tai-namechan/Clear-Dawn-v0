<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 調べている途中の段階（順番待ち・画像の読み込み・AI・データベース照会など）を画面に出すための列。
     * 既存の行は null（= 順番待ちとして扱う）のままでよい。
     */
    public function up(): void
    {
        Schema::table('food_lookup_requests', function (Blueprint $table) {
            $table->string('stage', 32)->nullable()->after('status');
            $table->unsignedTinyInteger('attempt')->default(0)->after('stage');
            $table->timestamp('stage_changed_at')->nullable()->after('attempt');
        });
    }

    public function down(): void
    {
        Schema::table('food_lookup_requests', function (Blueprint $table) {
            $table->dropColumn(['stage', 'attempt', 'stage_changed_at']);
        });
    }
};
