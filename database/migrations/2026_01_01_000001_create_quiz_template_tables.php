<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Module 1 — Cấu trúc đề thi (quiz TEMPLATE, không phải quiz_attempt/quiz_final đã có
 * golden-master test ở tests/Legacy/).
 *
 * Quyết định đã chốt: GIỮ khoá ghép [quiz_id, index] như code gốc (không đổi sang
 * section_id/part_id chuẩn) — section/part/slot định vị nhau qua quiz_id + index,
 * quan hệ dùng package awobaz/compoships (thay cho Illuminate\Database\Eloquent::belongsTo
 * single-column mặc định). `index` KHÔNG phải khoá chính, chỉ là số thứ tự quản lý ở
 * tầng ứng dụng — giữ đúng rủi ro/hành vi cũ, không thêm ràng buộc DB mới ở đây.
 *
 * Rule mới bật lại (đã chốt với người dùng): tổng time_limit của các section không
 * được vượt quá time_limit của quiz — validate ở tầng Request (QuizSectionRequest),
 * không phải ràng buộc DB, vì phụ thuộc toàn bộ section cùng quiz tại thời điểm lưu.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quizzes', function (Blueprint $table) {
            $table->id();
            $table->string('code');
            $table->string('name');
            $table->string('password')->nullable();
            $table->text('description')->nullable();
            $table->integer('max_attempt')->default(0);
            $table->decimal('max_grade', 12, 7)->nullable();
            $table->decimal('sum_grades', 12, 7)->nullable();
            $table->integer('time_limit')->default(0);
            $table->boolean('shuffle_questions')->default(false);
            $table->boolean('shuffle_answers')->default(false);
            $table->boolean('hidden')->default(false);
            $table->unsignedTinyInteger('type')->default(0); // Quiz::QUIZ_TYPE_NOMAL/STATIC/INSTANE
            $table->boolean('status')->default(false);
            $table->unsignedTinyInteger('question_numbering')->default(0);
            $table->decimal('margin_limit', 12, 7)->default(0); // ngưỡng lệch điểm chấm — xem LegacyGradingDeviationTest
            $table->unsignedTinyInteger('type_template')->default(1);
            $table->integer('category_id')->default(0);
            $table->foreignId('band_score_id')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            $table->unique('code');
        });

        Schema::create('quiz_sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quiz_id')->constrained('quizzes')->cascadeOnDelete();
            $table->integer('index'); // thứ tự trong quiz, KHÔNG phải PK — xem docblock trên
            $table->integer('type')->nullable(); // Listening/Speaking/Reading/Writing
            $table->string('name');
            $table->text('intro')->nullable();
            $table->boolean('display_intro')->default(false);
            $table->integer('time_limit')->default(0);
            $table->decimal('max_grade', 12, 7)->nullable();
            $table->unsignedInteger('criteria_id')->default(0);
            $table->timestamps();

            $table->unique(['quiz_id', 'index']);
        });

        Schema::create('quiz_parts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quiz_id')->constrained('quizzes')->cascadeOnDelete();
            $table->integer('index');
            $table->integer('section_index'); // trỏ sang quiz_sections.index (cùng quiz_id) — compoships
            $table->string('name');
            $table->boolean('shuffle_questions')->default(false);
            $table->integer('time_limit')->nullable()->default(0);
            $table->boolean('hidden')->default(false);
            $table->decimal('max_grade', 12, 7)->nullable();
            $table->text('direction')->nullable();
            $table->timestamps();

            $table->unique(['quiz_id', 'index']);
            $table->index(['quiz_id', 'section_index']);
        });

        Schema::create('quiz_slots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quiz_id')->constrained('quizzes')->cascadeOnDelete();
            $table->integer('part_index'); // trỏ sang quiz_parts.index (cùng quiz_id) — compoships
            $table->unsignedInteger('entity_id')->default(0); // static: questions.id | random: question_categories.id
            $table->integer('slot'); // số thứ tự câu hỏi trong toàn đề
            $table->unsignedInteger('topic')->default(0);
            $table->unsignedInteger('level')->default(0);
            $table->enum('type', ['static', 'random'])->default('static');
            $table->enum('random_type', ['single', 'group'])->default('single');
            $table->decimal('max_mark', 12, 7)->nullable();
            $table->timestamps();

            $table->index(['quiz_id', 'part_index']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quiz_slots');
        Schema::dropIfExists('quiz_parts');
        Schema::dropIfExists('quiz_sections');
        Schema::dropIfExists('quizzes');
    }
};
