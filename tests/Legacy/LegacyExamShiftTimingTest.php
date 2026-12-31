<?php

namespace Tests\Legacy;

use PHPUnit\Framework\TestCase;

/**
 * Golden-master / characterization test cho điều kiện MỞ/ĐÓNG ca thi — quyết định
 * thí sinh có được phép bắt đầu làm bài hay không khi bấm vào thi.
 *
 * Port lại chính xác logic của:
 *   C:\src\omegatest-prod\app\Http\Controllers\Frontend\QuizController.php :: confirm()
 *   (dòng ~133-212)
 *
 * Quy tắc gốc (đọc trực tiếp từ code, không suy diễn):
 *
 *   A. Kỳ thi tổng thể (status_exam) — CHỈ áp dụng khi exam.mode == MODE_CHINHTHUC:
 *      - exam_start = đầu ngày (00:00:00) của begin_date
 *      - exam_end   = 23:59:00 của end_date  ⚠️ KHÔNG PHẢI 23:59:59 — mất 59 giây cuối
 *        ngày cuối cùng. Đây là quirk có thật trong code gốc, không phải suy đoán.
 *        Giữ nguyên hành vi này trừ khi được yêu cầu sửa rõ ràng (xem lưu ý cuối file).
 *      - now < exam_start -> status_exam = 0 (chưa mở)
 *      - now > exam_end   -> status_exam = 2 (đã kết thúc)
 *      - ngược lại        -> status_exam = 1 (đang mở, giá trị mặc định)
 *      Với kỳ thi KHÔNG phải CHINHTHUC (luyện thi...): status_exam luôn giữ mặc định = 1,
 *      không bao giờ bị khoá theo begin_date/end_date.
 *
 *   B. Đăng ký (status_register), chỉ áp dụng trong mode CHINHTHUC:
 *      - Không có bản ghi đăng ký -> 0 (chưa đăng ký)
 *      - Có đăng ký nhưng status != 1 -> 2 (bị cấm thi)
 *      - Có đăng ký và status == 1 -> giữ mặc định 1 (đã đăng ký, đủ điều kiện)
 *
 *   C. Ca thi cụ thể (status_exam_quiz) — mặc định = 2 (đã kết thúc), chỉ tính khi đã
 *      đăng ký đủ điều kiện (status_register sẽ là 1) và có ca được xếp:
 *      - time_start <= now <= time_end -> status_exam_quiz = 1 (đang mở)
 *        + nếu now > time_start + late_minutes phút -> late_status = 1 (vào muộn,
 *          vẫn cho vào, chỉ đánh dấu)
 *      - now < time_start -> status_exam_quiz = 0 (chưa mở)
 *      - now > time_end (không rơi vào 2 nhánh trên) -> GIỮ NGUYÊN mặc định = 2
 *        (đã kết thúc) — không có nhánh code nào gán lại giá trị này tường minh,
 *        chỉ là hệ quả của việc không khớp 2 điều kiện trên.
 */
class LegacyExamShiftTimingTest extends TestCase
{
    private const MODE_CHINHTHUC = 'CHINHTHUC';

    /**
     * Port phần tính status_exam (dòng ~133: `if ($exam_start > time())...`).
     *
     * @param  string  $beginDate  Chuỗi ngày bất kỳ `strtotime()` hiểu được, chỉ phần NGÀY được dùng.
     * @param  string  $endDate
     */
    private function computeStatusExam(string $mode, string $beginDate, string $endDate, int $now): int
    {
        if ($mode !== self::MODE_CHINHTHUC) {
            return 1; // mặc định, không bị khoá theo ngày với kỳ thi không chính thức
        }

        $examStart = strtotime(date('Y-m-d', strtotime($beginDate)).' 00:00:00');
        $examEnd = strtotime(date('Y-m-d', strtotime($endDate)).' 23:59:00'); // quirk: không phải 23:59:59

        if ($examStart > $now) {
            return 0;
        }
        if ($examEnd < $now) {
            return 2;
        }

        return 1;
    }

    /**
     * Port phần tính status_register (chỉ áp dụng trong mode CHINHTHUC).
     *
     * @param  array{status:int}|null  $registration  null = chưa đăng ký.
     */
    private function computeStatusRegister(string $mode, ?array $registration): int
    {
        if ($mode !== self::MODE_CHINHTHUC) {
            return 1; // mặc định, không check đăng ký với kỳ thi không chính thức
        }
        if ($registration === null) {
            return 0; // chưa đăng ký
        }

        return $registration['status'] == 1 ? 1 : 2; // == 1: giữ mặc định 1; else: bị cấm thi
    }

    /**
     * Port phần tính status_exam_quiz + late_status (dòng ~195-211) — CHỈ được gọi khi
     * đã xác định status_register == 1 (đủ điều kiện) và có ca được xếp (exam_shift tồn tại).
     *
     * @return array{status_exam_quiz:int, late_status:int}
     */
    private function computeShiftStatus(int $shiftTimeStart, int $shiftTimeEnd, int $lateMinutes, int $now): array
    {
        $statusExamQuiz = 2; // mặc định
        $lateStatus = 0;

        if ($shiftTimeStart <= $now && $shiftTimeEnd >= $now) {
            $statusExamQuiz = 1;
            if ($shiftTimeStart + $lateMinutes * 60 < $now) {
                $lateStatus = 1;
            }
        } elseif ($shiftTimeStart > $now) {
            $statusExamQuiz = 0;
        }
        // else: giữ nguyên mặc định 2 — đúng hành vi code gốc.

        return ['status_exam_quiz' => $statusExamQuiz, 'late_status' => $lateStatus];
    }

    // ---- status_exam (kỳ thi tổng thể) ----

    public function test_exam_not_open_before_begin_date(): void
    {
        $now = strtotime('2026-06-10 10:00:00');
        $this->assertSame(
            0,
            $this->computeStatusExam(self::MODE_CHINHTHUC, '2026-06-15', '2026-06-20', $now)
        );
    }

    public function test_exam_open_within_date_range(): void
    {
        $now = strtotime('2026-06-17 10:00:00');
        $this->assertSame(
            1,
            $this->computeStatusExam(self::MODE_CHINHTHUC, '2026-06-15', '2026-06-20', $now)
        );
    }

    public function test_exam_ended_after_end_date(): void
    {
        $now = strtotime('2026-06-21 00:00:00');
        $this->assertSame(
            2,
            $this->computeStatusExam(self::MODE_CHINHTHUC, '2026-06-15', '2026-06-20', $now)
        );
    }

    public function test_quirk_exam_is_considered_ended_at_23_59_30_on_last_day(): void
    {
        // ⚠️ Hành vi CÓ THẬT của code gốc, không phải lỗi mình tạo ra: do dùng mốc
        // 23:59:00 thay vì 23:59:59, một thí sinh bấm vào thi lúc 23:59:30 của NGÀY CUỐI
        // vẫn còn trong ngày end_date nhưng đã bị coi là "đã kết thúc". Golden master này
        // ghi nhận đúng hành vi hiện tại — nếu refactor muốn SỬA quirk này, phải đổi test
        // này có chủ đích, không phải vô tình.
        $now = strtotime('2026-06-20 23:59:30');
        $this->assertSame(
            2,
            $this->computeStatusExam(self::MODE_CHINHTHUC, '2026-06-15', '2026-06-20', $now),
            'Đây là quirk thật của code gốc (mốc 23:59:00, không phải 23:59:59), không phải lỗi test.'
        );
    }

    public function test_exam_status_always_open_for_non_chinhthuc_mode_regardless_of_dates(): void
    {
        // Kỳ thi luyện tập/không chính thức: không bao giờ bị khoá theo begin/end date.
        $now = strtotime('2020-01-01 00:00:00'); // rất xa trong quá khứ so với khoảng ngày
        $this->assertSame(
            1,
            $this->computeStatusExam('TRIAL', '2026-06-15', '2026-06-20', $now)
        );
    }

    // ---- status_register (đăng ký) ----

    public function test_register_status_not_registered(): void
    {
        $this->assertSame(0, $this->computeStatusRegister(self::MODE_CHINHTHUC, null));
    }

    public function test_register_status_banned(): void
    {
        $this->assertSame(2, $this->computeStatusRegister(self::MODE_CHINHTHUC, ['status' => 0]));
    }

    public function test_register_status_eligible(): void
    {
        $this->assertSame(1, $this->computeStatusRegister(self::MODE_CHINHTHUC, ['status' => 1]));
    }

    // ---- status_exam_quiz + late_status (ca thi cụ thể) ----

    public function test_shift_not_open_before_shift_start(): void
    {
        $now = strtotime('2026-06-17 07:00:00');
        $shiftStart = strtotime('2026-06-17 08:00:00');
        $shiftEnd = strtotime('2026-06-17 10:00:00');

        $result = $this->computeShiftStatus($shiftStart, $shiftEnd, lateMinutes: 15, now: $now);

        $this->assertSame(0, $result['status_exam_quiz']);
        $this->assertSame(0, $result['late_status']);
    }

    public function test_shift_open_on_time_no_late_status(): void
    {
        $now = strtotime('2026-06-17 08:05:00');
        $shiftStart = strtotime('2026-06-17 08:00:00');
        $shiftEnd = strtotime('2026-06-17 10:00:00');

        $result = $this->computeShiftStatus($shiftStart, $shiftEnd, lateMinutes: 15, now: $now);

        $this->assertSame(1, $result['status_exam_quiz']);
        $this->assertSame(0, $result['late_status'], 'Vào lúc 08:05, trễ 5 phút, dưới ngưỡng 15 phút -> không phải vào muộn.');
    }

    public function test_shift_open_but_entered_late(): void
    {
        $now = strtotime('2026-06-17 08:20:00'); // trễ 20 phút
        $shiftStart = strtotime('2026-06-17 08:00:00');
        $shiftEnd = strtotime('2026-06-17 10:00:00');

        $result = $this->computeShiftStatus($shiftStart, $shiftEnd, lateMinutes: 15, now: $now);

        $this->assertSame(1, $result['status_exam_quiz'], 'Vẫn cho vào thi dù trễ — chỉ đánh dấu late_status, không chặn.');
        $this->assertSame(1, $result['late_status']);
    }

    public function test_late_status_boundary_exactly_at_late_minutes_is_not_late(): void
    {
        // Code gốc dùng so sánh nghiêm ngặt `<`: đúng bằng ngưỡng late_minutes KHÔNG bị
        // tính là vào muộn — giống chi tiết boundary ở test lệch điểm.
        $shiftStart = strtotime('2026-06-17 08:00:00');
        $now = $shiftStart + 15 * 60; // đúng bằng 15 phút
        $shiftEnd = strtotime('2026-06-17 10:00:00');

        $result = $this->computeShiftStatus($shiftStart, $shiftEnd, lateMinutes: 15, now: $now);

        $this->assertSame(0, $result['late_status'], 'Đúng bằng ngưỡng late_minutes không được tính là vào muộn.');
    }

    public function test_shift_already_ended_stays_at_default_finished_status(): void
    {
        // Sau giờ kết thúc ca: không khớp cả 2 nhánh if/elseif -> giữ nguyên mặc định 2.
        $now = strtotime('2026-06-17 10:30:00');
        $shiftStart = strtotime('2026-06-17 08:00:00');
        $shiftEnd = strtotime('2026-06-17 10:00:00');

        $result = $this->computeShiftStatus($shiftStart, $shiftEnd, lateMinutes: 15, now: $now);

        $this->assertSame(2, $result['status_exam_quiz']);
    }
}
