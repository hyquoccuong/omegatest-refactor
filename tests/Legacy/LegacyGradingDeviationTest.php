<?php

namespace Tests\Legacy;

use PHPUnit\Framework\TestCase;

/**
 * Golden-master / characterization test cho quy tắc tính LỆCH ĐIỂM giữa các giám
 * khảo chấm cùng 1 bài thi.
 *
 * Port lại chính xác logic của:
 *   C:\src\omegatest-prod\app\Http\Controllers\Backend\AssignExaminerController.php
 *   (phương thức xử lý sau khi 1 giám khảo nộp điểm, dòng ~536-585)
 *
 * Quy tắc gốc (đọc trực tiếp từ code, không suy diễn):
 *   1. Chỉ kiểm tra lệch điểm khi giám khảo VỪA NỘP là người CUỐI CÙNG còn thiếu điểm
 *      trong nhóm chấm cùng section (`$last_grade == 0`, tức không còn giám khảo khác
 *      nào trong nhóm có `sum_grade IS NULL`).
 *   2. Nếu nhóm không có giám khảo nào khác đã chấm (`$agd_different` rỗng) -> không check.
 *   3. Nếu `margin_limit` (ngưỡng lệch cho phép của đề) không có hoặc <= 0 -> KHÔNG BAO GIỜ
 *      coi là lệch, dù điểm chênh nhau bao nhiêu.
 *   4. Với mỗi giám khảo khác trong nhóm: deviation = điểm_giám_khảo_khác - điểm_vừa_nộp.
 *      Nếu |deviation| > margin_limit (so sánh NGHIÊM NGẶT, bằng ngưỡng KHÔNG tính là lệch)
 *      -> cả nhóm (mọi bản ghi AssignGradingDetail cùng exam/quiz/attempt/section/type)
 *      bị đánh dấu `is_deviant = 1`.
 *   5. Chỉ cần 1 trong các giám khảo khác lệch quá ngưỡng là đã đủ để đánh dấu lệch
 *      cho cả nhóm — không cần tất cả đều lệch.
 *
 * Đây là logic thuần (không cần DB) nên test này KHÔNG cần container MySQL như
 * LegacyQuizAttemptGenerationTest — nhanh, không bao giờ bị skip.
 *
 * Giá trị `margin_limit = 1.0` dùng trong các test dưới lấy từ dữ liệu thật production
 * (toàn bộ các đề VSTEP35 "Matran01*" đang dùng đúng ngưỡng này).
 */
class LegacyGradingDeviationTest extends TestCase
{
    /**
     * Port 1:1 của đoạn code tính lệch điểm trong AssignExaminerController.
     *
     * @param  float[]  $otherGradersScores  Điểm các giám khảo KHÁC đã chấm trong cùng nhóm/section.
     * @param  float    $currentScore        Điểm giám khảo vừa nộp ($sum_grades trong code gốc).
     * @param  float|null  $marginLimit      $attempt['quiz']['margin_limit'].
     * @param  bool  $isLastPendingGrader    true nếu $last_grade == 0 (không còn ai khác chưa chấm).
     */
    private function isGroupDeviant(
        array $otherGradersScores,
        float $currentScore,
        ?float $marginLimit,
        bool $isLastPendingGrader
    ): bool {
        if (! $isLastPendingGrader || empty($otherGradersScores)) {
            return false;
        }

        if (! $marginLimit || $marginLimit <= 0) {
            return false;
        }

        foreach ($otherGradersScores as $otherScore) {
            $deviation = $otherScore - $currentScore;
            if ($deviation > $marginLimit || $deviation < -$marginLimit) {
                return true;
            }
        }

        return false;
    }

    public function test_not_flagged_when_not_the_last_pending_grader(): void
    {
        // Dù điểm lệch rất xa, nhưng còn giám khảo khác CHƯA chấm trong nhóm
        // -> code gốc chưa chạy đoạn check này (đợi người cuối cùng nộp).
        $this->assertFalse(
            $this->isGroupDeviant(otherGradersScores: [9.0], currentScore: 2.0, marginLimit: 1.0, isLastPendingGrader: false)
        );
    }

    public function test_not_flagged_when_no_other_grader_has_graded_yet(): void
    {
        $this->assertFalse(
            $this->isGroupDeviant(otherGradersScores: [], currentScore: 5.0, marginLimit: 1.0, isLastPendingGrader: true)
        );
    }

    public function test_not_flagged_when_margin_limit_is_zero_or_null(): void
    {
        $this->assertFalse(
            $this->isGroupDeviant(otherGradersScores: [9.0], currentScore: 0.0, marginLimit: 0.0, isLastPendingGrader: true),
            'margin_limit = 0 phải tắt hẳn việc check, dù lệch 9 điểm.'
        );
        $this->assertFalse(
            $this->isGroupDeviant(otherGradersScores: [9.0], currentScore: 0.0, marginLimit: null, isLastPendingGrader: true)
        );
    }

    public function test_not_flagged_when_deviation_within_real_margin_limit(): void
    {
        // margin_limit thật = 1.0 (dữ liệu production). Lệch đúng 0.5 -> không bị đánh dấu.
        $this->assertFalse(
            $this->isGroupDeviant(otherGradersScores: [7.5], currentScore: 7.0, marginLimit: 1.0, isLastPendingGrader: true)
        );
    }

    public function test_boundary_exact_margin_limit_is_not_deviant(): void
    {
        // Code gốc dùng so sánh "> " / "< -", KHÔNG phải ">=" / "<=" -> lệch ĐÚNG BẰNG
        // ngưỡng không bị coi là lệch. Đây là chi tiết dễ làm sai khi viết lại.
        $this->assertFalse(
            $this->isGroupDeviant(otherGradersScores: [8.0], currentScore: 7.0, marginLimit: 1.0, isLastPendingGrader: true),
            'Lệch đúng bằng margin_limit (1.0) không được coi là lệch — code gốc dùng so sánh nghiêm ngặt.'
        );
        $this->assertTrue(
            $this->isGroupDeviant(otherGradersScores: [8.01], currentScore: 7.0, marginLimit: 1.0, isLastPendingGrader: true),
            'Lệch hơn margin_limit dù chỉ 0.01 cũng phải bị coi là lệch.'
        );
    }

    public function test_flagged_when_deviation_exceeds_margin_limit_either_direction(): void
    {
        // Giám khảo khác chấm CAO hơn quá ngưỡng
        $this->assertTrue(
            $this->isGroupDeviant(otherGradersScores: [9.0], currentScore: 7.0, marginLimit: 1.0, isLastPendingGrader: true)
        );
        // Giám khảo khác chấm THẤP hơn quá ngưỡng (đối xứng 2 chiều)
        $this->assertTrue(
            $this->isGroupDeviant(otherGradersScores: [5.0], currentScore: 7.0, marginLimit: 1.0, isLastPendingGrader: true)
        );
    }

    public function test_flagged_if_any_single_other_grader_deviates_even_if_rest_agree(): void
    {
        // Nhóm chấm 3 người: 2 người khớp, 1 người lệch quá ngưỡng -> cả nhóm vẫn bị
        // đánh dấu lệch (chỉ cần 1 người lệch là đủ, theo đúng vòng foreach trong code gốc).
        $this->assertTrue(
            $this->isGroupDeviant(
                otherGradersScores: [7.0, 7.2, 9.5],
                currentScore: 7.1,
                marginLimit: 1.0,
                isLastPendingGrader: true
            )
        );
    }
}
