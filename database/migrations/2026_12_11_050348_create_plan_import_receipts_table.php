<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 計画の取り込みの結果（docs/product/plan-import.md「二重登録とプレビューのあとの変化」）。
 * 同じ下書き（token）からの登録は 1 回だけにし、やり直しでは最初の結果を返す。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plan_import_receipts', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('token', 40);
            $table->string('mode', 20);
            $table->foreignUlid('program_id')->nullable()->constrained('programs')->nullOnDelete();
            $table->foreignUlid('program_version_id')->nullable()->constrained('program_versions')->nullOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'token']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_import_receipts');
    }
};
