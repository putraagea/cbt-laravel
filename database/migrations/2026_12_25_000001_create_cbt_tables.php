<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exams', function (Blueprint $table) {
            $table->id();
            $table->string('title', 160);
            $table->string('subject', 100);
            $table->text('description')->nullable();
            $table->char('token', 6)->index();
            $table->unsignedSmallInteger('duration_minutes')->default(60);
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->boolean('is_published')->default(false);
            $table->boolean('shuffle_questions')->default(true);
            $table->boolean('shuffle_options')->default(true);
            $table->boolean('show_result')->default(false);
            $table->unsignedTinyInteger('max_violations')->default(3);
            $table->decimal('passing_score', 5, 2)->default(75.00);
            $table->unsignedSmallInteger('total_questions')->default(0);
            $table->timestamps();

            $table->index(['is_published', 'starts_at', 'ends_at']);
        });

        Schema::create('questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_id')->constrained('exams')->cascadeOnDelete();
            $table->string('type', 16)->default('mcq'); // mcq | essay
            $table->text('body');
            $table->string('image_path')->nullable();
            $table->json('options')->nullable(); // [{key: "A", text: "..."}]
            $table->char('correct_option', 1)->nullable();
            $table->decimal('points', 6, 2)->default(1.00);
            $table->unsignedSmallInteger('order_no')->default(1);
            $table->timestamps();

            $table->index(['exam_id', 'order_no']);
        });

        Schema::create('exam_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_id')->constrained('exams')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('status', 24)->default('in_progress'); // in_progress | submitted | force_submitted
            $table->timestamp('started_at');
            $table->timestamp('expires_at');
            $table->timestamp('submitted_at')->nullable();
            $table->json('question_order')->nullable();
            $table->json('option_orders')->nullable();
            $table->string('active_token', 64)->nullable();
            $table->unsignedSmallInteger('answered_count')->default(0);
            $table->unsignedSmallInteger('violation_count')->default(0);
            $table->decimal('score_mcq', 8, 2)->nullable();
            $table->decimal('score_essay', 8, 2)->nullable();
            $table->decimal('score_total', 8, 2)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();

            $table->unique(['exam_id', 'user_id']);
            $table->index(['exam_id', 'status']);
            $table->index(['exam_id', 'last_seen_at']);
        });

        Schema::create('exam_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_session_id')->constrained('exam_sessions')->cascadeOnDelete();
            $table->foreignId('question_id')->constrained('questions')->cascadeOnDelete();
            $table->char('selected_option', 1)->nullable();
            $table->text('essay_answer')->nullable();
            $table->boolean('is_flagged')->default(false);
            $table->boolean('is_correct')->nullable();
            $table->decimal('score_earned', 6, 2)->nullable();
            $table->timestamp('answered_at')->nullable();
            $table->timestamps();

            $table->unique(['exam_session_id', 'question_id']);
        });

        Schema::create('exam_violations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_session_id')->constrained('exam_sessions')->cascadeOnDelete();
            $table->string('type', 32); // tab_switch | window_blur | exit_fullscreen | multi_device
            $table->string('note', 255)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['exam_session_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_violations');
        Schema::dropIfExists('exam_answers');
        Schema::dropIfExists('exam_sessions');
        Schema::dropIfExists('questions');
        Schema::dropIfExists('exams');
    }
};
