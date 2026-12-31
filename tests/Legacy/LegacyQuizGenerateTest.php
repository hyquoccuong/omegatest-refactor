<?php

namespace Tests\Legacy;

use PHPUnit\Framework\TestCase;

/**
 * Golden-master / characterization test cho `QuizAttempt::generate()` — hàm "sinh mã
 * đề" (clone từ 1 mã đề đã chốt sẵn trong `tbl_quiz_finals`), là hàm được CẤU HÌNH DÙNG
 * cho 628/633 `exam_quizzes` thật (`type=2`) — nhiều hơn hẳn `::start()` (chỉ 5 dòng,
 * cả 5 đều không gắn quiz_id cụ thể — xem `tests/Legacy/docker/php72/README.md`).
 *
 * Port lại chính xác logic của:
 *   C:\src\omegatest-prod\app\QuizAttempt.php :: generate()  (dòng ~787-882)
 *
 * ⚠️ KHÁC VỚI `::start()`: không có bước chọn câu hỏi ngẫu nhiên theo category/level —
 * nội dung từng câu đã được "chốt cứng" từ trước (bởi 1 quy trình admin riêng, ngoài
 * phạm vi hàm này) trong `tbl_quiz_finals` + các bảng con. `::generate()` chỉ làm 2 việc:
 *   1. Chọn NGẪU NHIÊN 1 mã đề trong danh sách `exam_quiz['layout']` (JSON mảng các
 *      `quiz_final_id`) — dùng `array_rand($layout, 1)`.
 *   2. CLONE 1:1 toàn bộ section/part/slot/data của mã đề đó sang bảng `_attempts`
 *      tương ứng — không có logic nghiệp vụ nào khác, chỉ là sao chép field.
 *
 * Phát hiện quan trọng khi viết test này: `tbl_quiz_finals` trong dữ liệu production
 * đã restore đang HOÀN TOÀN RỖNG — cron `apiClearDB` dọn bảng này sau mỗi đợt thi, và
 * bản dump được lấy lúc không có kỳ thi nào đang diễn ra. Vì vậy KHÔNG có dữ liệu mã đề
 * thật nào để dùng trực tiếp. Để vẫn kiểm chứng đúng field-mapping, đã tạo 1 mã đề
 * synthetic (nhưng tham chiếu `question_id` THẬT từ quiz_id=1 "Matran01"), chạy bằng
 * CODE LARAVEL 5.6 THẬT trong container PHP 7.2 (`docker/php72/run_real_generate.php`),
 * rồi đối chiếu field-by-field — kết quả khớp 100% với các assertion dưới đây.
 */
class LegacyQuizGenerateTest extends TestCase
{
    /**
     * Port 1:1 của `array_rand($layout, 1)` — PHP's array_rand với num=1 trả về ĐÚNG 1
     * KEY (không phải value) của mảng, chọn đều ngẫu nhiên trong các key hiện có.
     *
     * @param  int[]  $quizFinalIds  Danh sách quiz_final_id ứng viên (từ layout JSON).
     */
    private function pickRandomQuizFinalId(array $quizFinalIds): int
    {
        $randomKey = array_rand($quizFinalIds, 1);

        return (int) $quizFinalIds[$randomKey];
    }

    /**
     * Port 1:1 của vòng lặp clone trong `generate()` — sao chép field-by-field từ 1
     * `quiz_final` (+ sections/parts/slots/slots.data) đã load sang cấu trúc tương ứng
     * phía `_attempts`. Đã đối chiếu field-by-field với code Laravel 5.6 thật chạy
     * trong container (xem docstring đầu file) — khớp 100%.
     *
     * @param  array  $quizFinal  Dạng mảng của QuizFinal::with(['sections','parts','slots','slots.data'])->toArray().
     * @return array{sections:array,parts:array,slots:array}
     */
    private function cloneQuizFinalToAttemptArrays(array $quizFinal, int $attemptId, int $userId): array
    {
        $sections = [];
        foreach ($quizFinal['sections'] as $sectionFinal) {
            $sections[] = [
                'attempt_id' => $attemptId,
                'user_id' => $userId,
                'index' => $sectionFinal['index'],
                'max_grade' => $sectionFinal['max_grade'],
                'time_limit' => $sectionFinal['time_limit'],
                'time_left' => $sectionFinal['time_limit'], // CHÚ Ý: time_left lấy từ time_limit, không phải time_left gốc
                'state' => 'todo',
            ];
        }

        $parts = [];
        foreach ($quizFinal['parts'] as $partFinal) {
            $parts[] = [
                'attempt_id' => $attemptId,
                'user_id' => $userId,
                'index' => $partFinal['index'],
                'section_index' => $partFinal['section_index'],
                'max_grade' => $partFinal['max_grade'],
                'time_limit' => $partFinal['time_limit'],
                'time_left' => $partFinal['time_limit'], // CHÚ Ý: cùng chi tiết như trên
                'layout' => $partFinal['layout'],
                'state' => 'todo',
            ];
        }

        $slots = [];
        foreach ($quizFinal['slots'] as $slotFinal) {
            $slots[] = [
                'attempt_id' => $attemptId,
                'user_id' => $userId,
                'parent_slot' => $slotFinal['parent_slot'],
                'question_id' => $slotFinal['question_id'],
                'slot' => $slotFinal['slot'],
                'part_index' => $slotFinal['part_index'],
                'section_index' => $slotFinal['section_index'],
                'max_mark' => $slotFinal['max_mark'],
                'state' => 'todo',
                'data' => $slotFinal['data'], // key/value clone nguyên văn, chỉ đổi question_attempt_id (id mới)
            ];
        }

        return ['sections' => $sections, 'parts' => $parts, 'slots' => $slots];
    }

    public function test_picks_the_only_candidate_when_layout_has_a_single_quiz_final(): void
    {
        $this->assertSame(42, $this->pickRandomQuizFinalId([42]));
    }

    public function test_picked_quiz_final_id_is_always_one_of_the_candidates(): void
    {
        $candidates = [101, 202, 303, 404];

        for ($i = 0; $i < 50; $i++) {
            $picked = $this->pickRandomQuizFinalId($candidates);
            $this->assertContains(
                $picked,
                $candidates,
                'Mã đề được chọn phải luôn nằm trong danh sách layout, không được bịa ra id khác.'
            );
        }
    }

    public function test_clone_copies_section_fields_with_time_left_quirk(): void
    {
        // ⚠️ Quirk có thật (không phải lỗi port): time_left của section/part attempt
        // LUÔN lấy từ time_limit của final, KHÔNG phải time_left gốc của final — dù
        // QuizFinal/QuizSectionFinal có cột time_left riêng. Đã xác nhận đúng hành vi
        // này khi chạy code thật trong container.
        $quizFinal = [
            'sections' => [
                ['index' => 1, 'max_grade' => 10.0, 'time_limit' => 3600, 'time_left' => 999], // time_left gốc bị bỏ qua
            ],
            'parts' => [],
            'slots' => [],
        ];

        $result = $this->cloneQuizFinalToAttemptArrays($quizFinal, attemptId: 1, userId: 11078);

        $this->assertSame(3600, $result['sections'][0]['time_limit']);
        $this->assertSame(3600, $result['sections'][0]['time_left'], 'time_left phải lấy từ time_limit, không phải time_left gốc.');
    }

    public function test_clone_copies_all_slots_1_to_1_no_randomization(): void
    {
        // Dữ liệu thật đã xác nhận qua container: 2 slot, question_id 2 và 3 thật của
        // quiz_id=1, max_mark=8 mỗi câu, parent_slot=0, part_index=1, section_index=1.
        $quizFinal = [
            'sections' => [],
            'parts' => [],
            'slots' => [
                ['parent_slot' => 0, 'question_id' => 2, 'slot' => 1, 'part_index' => 1, 'section_index' => 1, 'max_mark' => 8.0, 'data' => [['key' => 'shuffle_answer', 'value' => '1']]],
                ['parent_slot' => 0, 'question_id' => 3, 'slot' => 2, 'part_index' => 1, 'section_index' => 1, 'max_mark' => 8.0, 'data' => []],
            ],
        ];

        $result = $this->cloneQuizFinalToAttemptArrays($quizFinal, attemptId: 1137494, userId: 11078);

        $this->assertCount(2, $result['slots']);
        $this->assertSame(2, $result['slots'][0]['question_id']);
        $this->assertSame(3, $result['slots'][1]['question_id']);
        $this->assertSame(1, $result['slots'][0]['slot']);
        $this->assertSame(2, $result['slots'][1]['slot']);
        $this->assertSame('shuffle_answer', $result['slots'][0]['data'][0]['key']);
        $this->assertSame('1', $result['slots'][0]['data'][0]['value']);
    }

    public function test_clone_preserves_slot_order_exactly_as_in_quiz_final(): void
    {
        // Không có sắp xếp/đảo thứ tự nào trong generate() — thứ tự slot clone ra phải
        // đúng thứ tự $quiz_final['slots'] (vốn đã ORDER BY slot ASC từ quan hệ
        // QuizFinal::slots(), xem app/QuizFinal.php:37-40).
        $quizFinal = [
            'sections' => [],
            'parts' => [],
            'slots' => [
                ['parent_slot' => 0, 'question_id' => 99, 'slot' => 5, 'part_index' => 2, 'section_index' => 1, 'max_mark' => 1.0, 'data' => []],
                ['parent_slot' => 0, 'question_id' => 10, 'slot' => 1, 'part_index' => 1, 'section_index' => 1, 'max_mark' => 1.0, 'data' => []],
            ],
        ];

        $result = $this->cloneQuizFinalToAttemptArrays($quizFinal, attemptId: 1, userId: 1);

        // Port giữ nguyên thứ tự input, không tự sắp xếp lại theo 'slot'.
        $this->assertSame(99, $result['slots'][0]['question_id']);
        $this->assertSame(10, $result['slots'][1]['question_id']);
    }
}
