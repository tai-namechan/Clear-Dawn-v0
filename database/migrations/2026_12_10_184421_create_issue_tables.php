<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 課題管理の基礎（ADR-0014 Stage 3、docs/product/screens/issues-proposal.md）。
 *
 * 課題は物理削除しない（アーカイブのみ）。外部キーの削除時の動きは、アカウント削除（users の連鎖削除）が
 * 失敗しないように nullOnDelete / cascadeOnDelete にしている。通常の操作では課題・目標・カテゴリーを物理削除しない。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('issues', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('issue_key', 32)->comment('利用者ごとの表示キー（CD-000001）。不変');
            $table->foreignUlid('parent_issue_id')->nullable()->constrained('issues')->nullOnDelete();
            $table->foreignUlid('life_area_id')->nullable()->constrained('life_areas')->nullOnDelete();
            $table->foreignUlid('goal_id')->nullable()->constrained('goals')->nullOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('status', 32);
            $table->date('starts_on')->nullable();
            $table->date('due_on')->nullable();
            $table->string('priority', 30)->nullable()->comment('任意のラベル。未指定は NULL');
            $table->unsignedInteger('estimate_minutes')->nullable()->comment('未指定は NULL（0 は 0 分）');
            $table->unsignedBigInteger('revision')->default(1);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'issue_key']);
            $table->index(['user_id', 'status', 'archived_at', 'due_on']);
            $table->index(['user_id', 'parent_issue_id']);
            $table->index(['user_id', 'life_area_id', 'status']);
            $table->index(['user_id', 'goal_id']);
        });

        Schema::create('issue_key_counters', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('prefix', 12);
            $table->unsignedBigInteger('next_number')->default(1);
            $table->timestamps();

            $table->unique(['user_id', 'prefix']);
        });

        Schema::create('issue_comments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('issue_id')->constrained('issues')->cascadeOnDelete();
            $table->text('body');
            $table->unsignedBigInteger('revision')->default(1);
            $table->timestamp('deleted_at')->nullable()->comment('論理削除。本文の訂正・削除の前後は issue_change_logs に残す');
            $table->timestamps();

            $table->index(['issue_id', 'created_at']);
        });

        Schema::create('issue_change_logs', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('issue_id')->constrained('issues')->cascadeOnDelete();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 32);
            $table->json('changes');
            $table->timestamp('recorded_at');

            $table->index(['issue_id', 'recorded_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('issue_change_logs');
        Schema::dropIfExists('issue_comments');
        Schema::dropIfExists('issue_key_counters');
        Schema::dropIfExists('issues');
    }
};
