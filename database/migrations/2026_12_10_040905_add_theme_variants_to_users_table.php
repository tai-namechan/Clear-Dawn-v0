<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 季節のテーマの季節（auto は季節に合わせる）と、スポーツのテーマの競技（docs/design/theme-system.md）。
     * テーマを切り替えても選んだ季節・競技は残し、戻したときにそのまま使う。
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('theme_season', 16)->default('auto')->after('theme');
            $table->string('theme_sport', 16)->default('baseball')->after('theme_season');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['theme_season', 'theme_sport']);
        });
    }
};
