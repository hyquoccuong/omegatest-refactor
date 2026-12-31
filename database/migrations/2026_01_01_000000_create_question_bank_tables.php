<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Module 1 — Ngân hàng câu hỏi.
 *
 * Port 1:1 tên cột từ schema production thật (bỏ tiền tố `tbl_`, tên bảng dùng số
 * nhiều chuẩn Laravel) — xem khảo sát domain trong lịch sử refactor. Giữ nguyên tên
 * cột kể cả chỗ không "đẹp" (vd: question_categories.parent thay vì parent_id) để
 * tránh lẫn lộn khi đối chiếu với golden-master/tài liệu cũ.
 *
 * Phạm vi lần này: chỉ bảng lõi cho câu hỏi multiplechoice/group (loại đang chiếm đa
 * số dữ liệu thật — 88/103 multiplechoice, 7/103 group). Các bảng con cho loại câu
 * hỏi khác (matching, cloze, drag-drop, speaking_mindmap, group_break) để ở đợt sau,
 * khi xây editor riêng cho từng loại — xem README mục Lộ trình.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('question_categories', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('description')->nullable();
            $table->unsignedInteger('publisher_id')->default(0);
            $table->unsignedInteger('parent')->default(0); // 0 = gốc (không FK, giữ đúng hành vi cũ)
            $table->string('code');
            $table->unsignedInteger('mode')->default(0);
            $table->integer('sort')->default(0);
            $table->boolean('status')->default(true);
            $table->timestamps();

            $table->index('parent');
        });

        Schema::create('topics', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedInteger('parent_id')->default(0);
            $table->unsignedInteger('publisher_id')->default(0);
            $table->string('code');
            $table->integer('sort')->default(0);
            $table->unsignedInteger('mode')->default(0);
            $table->boolean('status')->default(true);
            $table->timestamps();

            $table->index('parent_id');
        });

        Schema::create('questions', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('parent_id')->default(0); // câu cha trong nhóm (group), KHÁC revision_of
            $table->foreignId('category_id')->nullable()->constrained('question_categories')->nullOnDelete();
            $table->foreignId('topic_id')->nullable()->constrained('topics')->nullOnDelete();
            $table->unsignedTinyInteger('level')->default(1);
            $table->string('type', 64); // multiplechoice|group|group_break|... xem Question::TYPE_* cũ
            $table->string('name');
            $table->text('content');
            $table->text('feedback')->nullable();
            $table->decimal('fraction', 12, 7)->default(1);
            $table->smallInteger('status')->default(0);
            $table->boolean('hidden')->default(false);
            $table->boolean('used')->default(false);
            $table->unsignedInteger('revision_of')->default(0); // versioning, KHÁC parent_id — xem docblock trên
            $table->integer('count_child')->nullable()->default(0);
            $table->integer('true_answer')->default(0);
            $table->integer('total_answer')->default(0);
            $table->string('code')->nullable();
            $table->integer('total_use')->default(0);
            $table->boolean('deleted')->default(false); // soft-delete riêng kiểu cũ, không dùng SoftDeletes trait
            $table->string('media_path')->nullable();
            $table->integer('quiz_type')->default(0);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            $table->index('parent_id');
            $table->index('revision_of');
            $table->index(['type', 'deleted', 'hidden']);
        });

        Schema::create('question_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('question_id')->constrained('questions')->cascadeOnDelete();
            $table->text('content');
            $table->text('feedback')->nullable();
            $table->decimal('fraction', 12, 7)->default(0);
            $table->timestamps();
        });

        Schema::create('question_options', function (Blueprint $table) {
            // Key-value đa năng (giữ nguyên như cũ, theo quyết định đã chốt): shuffle_answer,
            // answer_numbering, single, background, tolerance_numerical...
            $table->id();
            $table->foreignId('question_id')->constrained('questions')->cascadeOnDelete();
            $table->string('name');
            $table->text('value')->nullable();
            $table->timestamps();

            $table->index(['question_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('question_options');
        Schema::dropIfExists('question_answers');
        Schema::dropIfExists('questions');
        Schema::dropIfExists('topics');
        Schema::dropIfExists('question_categories');
    }
};
