<?php

namespace Tests\Feature;

use App\Models\Question;
use App\Models\QuestionAnswer;
use App\Models\QuestionCategory;
use App\Models\QuestionOption;
use App\Models\Quiz;
use App\Models\QuizPart;
use App\Models\QuizSection;
use App\Models\QuizSlot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Kiểm tra model Module 1 (ngân hàng câu hỏi + cấu trúc đề thi) tạo/đọc/quan hệ đúng,
 * đặc biệt là quan hệ khoá ghép [quiz_id, index] (Compoships) giữa
 * Quiz -> QuizSection -> QuizPart -> QuizSlot — vì đây là điểm dễ sai khi port.
 */
class QuestionBankModelsTest extends TestCase
{
    use RefreshDatabase;

    public function test_question_belongs_to_category_and_has_answers(): void
    {
        $category = QuestionCategory::create([
            'title' => 'Ngữ pháp',
            'code' => 'grammar',
        ]);

        $question = Question::create([
            'category_id' => $category->id,
            'type' => Question::TYPE_MULTIPLE_CHOICE,
            'name' => 'Q1',
            'content' => 'Chọn đáp án đúng',
        ]);

        QuestionAnswer::create(['question_id' => $question->id, 'content' => 'A', 'fraction' => 1]);
        QuestionAnswer::create(['question_id' => $question->id, 'content' => 'B', 'fraction' => 0]);
        QuestionOption::create(['question_id' => $question->id, 'name' => 'shuffle_answer', 'value' => '1']);

        $this->assertTrue($question->category->is($category));
        $this->assertCount(2, $question->refresh()->answers);
        $this->assertSame('1', $question->options->firstWhere('name', 'shuffle_answer')->value);
    }

    public function test_question_group_children_exclude_deleted(): void
    {
        $parent = Question::create(['type' => Question::TYPE_GROUP, 'name' => 'G1', 'content' => 'Đoạn văn']);
        Question::create(['parent_id' => $parent->id, 'type' => Question::TYPE_MULTIPLE_CHOICE, 'name' => 'C1', 'content' => 'x']);
        Question::create(['parent_id' => $parent->id, 'type' => Question::TYPE_MULTIPLE_CHOICE, 'name' => 'C2', 'content' => 'x', 'deleted' => true]);

        $this->assertCount(1, $parent->children);
    }

    public function test_quiz_section_part_slot_composite_key_relations(): void
    {
        $quiz = Quiz::create(['code' => 'Q1', 'name' => 'Đề thi thử']);

        $section = QuizSection::create(['quiz_id' => $quiz->id, 'index' => 1, 'name' => 'Listening']);
        $part = QuizPart::create(['quiz_id' => $quiz->id, 'index' => 1, 'section_index' => 1, 'name' => 'Part 1']);
        $question = Question::create(['type' => Question::TYPE_MULTIPLE_CHOICE, 'name' => 'Q1', 'content' => 'x']);
        $slot = QuizSlot::create([
            'quiz_id' => $quiz->id,
            'part_index' => 1,
            'entity_id' => $question->id,
            'slot' => 1,
            'type' => QuizSlot::TYPE_STATIC,
        ]);

        // Một section/part khác cùng quiz nhưng index khác — không được lẫn vào quan hệ trên.
        QuizPart::create(['quiz_id' => $quiz->id, 'index' => 2, 'section_index' => 2, 'name' => 'Part khác section']);

        $this->assertTrue($part->section->is($section));
        $this->assertCount(1, $section->parts);
        $this->assertTrue($section->parts->first()->is($part));
        $this->assertCount(1, $part->slots);
        $this->assertTrue($slot->part->is($part));
        $this->assertSame($question->id, $slot->staticQuestion->id);
    }
}
