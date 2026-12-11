<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 課題の取り込みの結果（docs/product/issue-import.md）。同じ下書き（token）からの登録は 1 回だけ。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('issue_import_receipts', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('token', 40);
            $table->unsignedInteger('issue_count');
            $table->timestamps();

            $table->unique(['user_id', 'token']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('issue_import_receipts');
    }
};
