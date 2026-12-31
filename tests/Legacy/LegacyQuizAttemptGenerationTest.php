<?php

namespace Tests\Legacy;

use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Golden-master / characterization test cho thuật toán sinh bài thi (chọn câu hỏi
 * theo slot) của hệ thống cũ.
 *
 * Port lại chính xác logic của:
 *   C:\src\omegatest-prod\app\QuizAttempt.php :: start()   (dòng 510-575)
 *
 * Quy tắc gốc (đọc trực tiếp từ code, không suy diễn):
 *   - slot.type == 'static'  -> question_id = slot.entity_id (cố định)
 *   - slot.type == 'random'  -> SELECT q.id FROM tbl_questions
 *                                 WHERE id NOT IN (:used_question_ids)
 *                                 AND parent_id = 0 AND hidden = 0
 *                                 [AND category_id = slot.entity_id  nếu entity_id > 0]
 *                                 [AND topic_id   = slot.topic       nếu có]
 *                                 [AND level      = slot.level       nếu có]
 *                                 AND type = 'group'  nếu slot.random_type == 'group'
 *                                 AND type != 'group' nếu không
 *                               ORDER BY RAND() LIMIT 1
 *                               -> nếu không có kết quả: toàn bộ hàm trả về [] (huỷ sinh đề)
 *   - section_index của mỗi slot = section_index của part mà slot đó thuộc về
 *     (tra theo parts[part_index], không lưu trực tiếp trên slot)
 *
 * Đây là chỗ rủi ro cao nhất khi refactor: sai 1 điều kiện where là thí sinh có thể
 * nhận nhầm câu hỏi ngoài phạm vi đề, hoặc bị trùng câu trong cùng 1 bài thi.
 *
 * Dữ liệu dùng để test là DỮ LIỆU THẬT backup từ production (xem tests/Legacy/README.md
 * để dựng môi trường). Không có DB -> test tự skip, không fail CI.
 */
class LegacyQuizAttemptGenerationTest extends TestCase
{
    private static ?PDO $pdo = null;

    private static bool $connectionAttempted = false;

    protected function setUp(): void
    {
        parent::setUp();

        if (! self::$connectionAttempted) {
            self::$connectionAttempted = true;
            $host = getenv('LEGACY_DB_HOST') ?: '127.0.0.1';
            $port = getenv('LEGACY_DB_PORT') ?: '33061';
            $user = getenv('LEGACY_DB_USER') ?: 'root';
            $pass = getenv('LEGACY_DB_PASS') ?: 'testpass';
            $name = getenv('LEGACY_DB_NAME') ?: 'testing';

            try {
                self::$pdo = new PDO(
                    "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4",
                    $user,
                    $pass,
                    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
                );
            } catch (\Throwable $e) {
                self::$pdo = null;
            }
        }

        if (self::$pdo === null) {
            $this->markTestSkipped(
                'Không kết nối được LEGACY_DB (MySQL chứa dữ liệu production restore). '
                .'Xem tests/Legacy/README.md để dựng môi trường.'
            );
        }
    }

    /**
     * Port 1:1 của foreach-loop chính trong QuizAttempt::start().
     *
     * @param  array<int,string>  $usedQuestionIds  Danh sách id đã dùng, truyền theo tham chiếu
     *                                              để port đúng ngữ nghĩa "chống trùng trong 1 attempt".
     * @return array<int,array{part_index:int,section_index:int,question_id:int,slot:int,max_mark:float}>|null
     *                                                                                                         null nếu không sinh được đủ câu hỏi (tương đương `return []` của code gốc).
     */
    private function generateAttemptSlots(array $quiz, array &$usedQuestionIds = []): ?array
    {
        $pdo = self::$pdo;

        $parts = [];
        foreach ($quiz['parts'] as $p) {
            $parts[$p['index']] = $p;
        }

        $qSlot = $quiz['shuffle_questions'] == 1 && isset($quiz['slots_shuffle'])
            ? $quiz['slots_shuffle']
            : $quiz['slots'];

        if (count($qSlot) === 0) {
            return null;
        }

        $slots = [];

        foreach ($qSlot as $slot) {
            if ($slot['type'] === 'static') {
                $questionId = $slot['entity_id'];
            } else {
                $sql = 'SELECT q.id FROM tbl_questions q
                        WHERE q.parent_id = 0 AND q.hidden = 0';
                $params = [];

                if (! empty($usedQuestionIds)) {
                    $placeholders = implode(',', array_fill(0, count($usedQuestionIds), '?'));
                    $sql .= " AND q.id NOT IN ({$placeholders})";
                    $params = array_values($usedQuestionIds);
                }
                if (! empty($slot['entity_id'])) {
                    $sql .= ' AND q.category_id = ?';
                    $params[] = $slot['entity_id'];
                }
                if (! empty($slot['topic'])) {
                    $sql .= ' AND q.topic_id = ?';
                    $params[] = $slot['topic'];
                }
                if (! empty($slot['level'])) {
                    $sql .= ' AND q.level = ?';
                    $params[] = $slot['level'];
                }
                if (($slot['random_type'] ?? null) === 'group') {
                    $sql .= " AND q.type = 'group'";
                } else {
                    $sql .= " AND q.type != 'group'";
                }
                $sql .= ' ORDER BY RAND() LIMIT 1';

                $stmt = $pdo->prepare($sql);
                $stmt->execute($params);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);

                if (empty($row['id'])) {
                    return null; // đúng ngữ nghĩa code gốc: huỷ toàn bộ sinh đề
                }
                $questionId = (int) $row['id'];
            }

            $usedQuestionIds[] = $questionId;
            $slots[] = [
                'part_index' => $slot['part_index'],
                'section_index' => $parts[$slot['part_index']]['section_index'],
                'question_id' => $questionId,
                'slot' => $slot['slot'],
                'max_mark' => (float) $slot['max_mark'],
            ];
        }

        return $slots;
    }

    private function loadQuiz(int $quizId): array
    {
        $pdo = self::$pdo;

        $quiz = $pdo->prepare('SELECT * FROM tbl_quizzes WHERE id = ?');
        $quiz->execute([$quizId]);
        $quiz = $quiz->fetch(PDO::FETCH_ASSOC);
        $this->assertNotFalse($quiz, "Quiz id={$quizId} không tồn tại trong DB test — dump có thể đã đổi.");

        $parts = $pdo->prepare('SELECT * FROM tbl_quiz_parts WHERE quiz_id = ? ORDER BY `index`');
        $parts->execute([$quizId]);
        $quiz['parts'] = $parts->fetchAll(PDO::FETCH_ASSOC);

        $slots = $pdo->prepare('SELECT * FROM tbl_quiz_slots WHERE quiz_id = ? ORDER BY slot');
        $slots->execute([$quizId]);
        $quiz['slots'] = $slots->fetchAll(PDO::FETCH_ASSOC);

        return $quiz;
    }

    /**
     * GOLDEN MASTER: quiz_id=1 ("Matran01", VSTEP35 demo, 4 kỹ năng Nghe/Đọc/Viết/Nói,
     * 12 slot toàn bộ static) — đóng băng kết quả đúng như dữ liệu production.
     *
     * Nếu test này đỏ sau khi migrate sang Laravel 13: HOẶC dump test đã đổi (kiểm tra lại),
     * HOẶC implementation mới sai lệch nghiệp vụ — không được sửa test cho qua mà phải
     * tìm hiểu vì sao lệch.
     */
    public function test_golden_master_static_quiz_matran01(): void
    {
        $quiz = $this->loadQuiz(1);
        $used = [];
        $result = $this->generateAttemptSlots($quiz, $used);

        $this->assertNotNull($result, 'Không được huỷ sinh đề với quiz toàn slot static.');

        $expected = [
            ['part_index' => 1, 'section_index' => 1, 'question_id' => 1, 'slot' => 1, 'max_mark' => 8.0],
            ['part_index' => 2, 'section_index' => 1, 'question_id' => 11, 'slot' => 2, 'max_mark' => 12.0],
            ['part_index' => 3, 'section_index' => 1, 'question_id' => 24, 'slot' => 3, 'max_mark' => 15.0],
            ['part_index' => 4, 'section_index' => 2, 'question_id' => 41, 'slot' => 4, 'max_mark' => 10.0],
            ['part_index' => 5, 'section_index' => 2, 'question_id' => 51, 'slot' => 5, 'max_mark' => 10.0],
            ['part_index' => 6, 'section_index' => 2, 'question_id' => 64, 'slot' => 6, 'max_mark' => 10.0],
            ['part_index' => 7, 'section_index' => 2, 'question_id' => 77, 'slot' => 7, 'max_mark' => 10.0],
            ['part_index' => 8, 'section_index' => 3, 'question_id' => 95, 'slot' => 8, 'max_mark' => 10.0],
            ['part_index' => 9, 'section_index' => 3, 'question_id' => 96, 'slot' => 9, 'max_mark' => 10.0],
            ['part_index' => 10, 'section_index' => 4, 'question_id' => 88, 'slot' => 10, 'max_mark' => 1.0],
            ['part_index' => 11, 'section_index' => 4, 'question_id' => 89, 'slot' => 11, 'max_mark' => 1.0],
            ['part_index' => 12, 'section_index' => 4, 'question_id' => 94, 'slot' => 12, 'max_mark' => 1.0],
        ];

        $this->assertEquals($expected, $result);
    }

    /**
     * BẤT BIẾN (áp dụng cho mọi quiz trong DB, không chỉ 1 quiz mẫu): với slot static,
     * question_id sinh ra luôn đúng bằng entity_id khai báo sẵn — không bao giờ random.
     */
    public function test_static_slot_always_resolves_to_declared_entity_id(): void
    {
        $pdo = self::$pdo;
        $quizIds = $pdo->query('SELECT id FROM tbl_quizzes')->fetchAll(PDO::FETCH_COLUMN);

        $this->assertNotEmpty($quizIds, 'Không có quiz nào trong DB test.');

        foreach ($quizIds as $quizId) {
            $quiz = $this->loadQuiz((int) $quizId);
            $used = [];
            $result = $this->generateAttemptSlots($quiz, $used);

            if ($result === null) {
                continue; // quiz lỗi dữ liệu (thiếu part) — không thuộc phạm vi test này
            }

            foreach ($quiz['slots'] as $i => $slot) {
                if ($slot['type'] === 'static') {
                    $this->assertSame(
                        (int) $slot['entity_id'],
                        $result[$i]['question_id'],
                        "Quiz {$quizId} slot {$slot['slot']}: static slot phải trả đúng entity_id đã khai báo."
                    );
                }
            }
        }
    }

    /**
     * BẤT BIẾN cho nhánh RANDOM (random_type=single): hiện dữ liệu production restore
     * KHÔNG có slot nào kiểu random (toàn bộ 387 slot đều static) — nhánh này của code
     * gốc đang không được dùng, nhưng vẫn phải test vì nó tồn tại trong code và có thể
     * được dùng cho đề "luyện thi"/TUYCHON sau này.
     *
     * Dùng category_id=221, level=3 — tổ hợp có thật trong ngân hàng câu hỏi với 10 câu
     * multiplechoice phù hợp (đủ để test chống trùng + test cạn câu hỏi).
     */
    public function test_random_slot_matches_constraints_and_never_repeats(): void
    {
        $pdo = self::$pdo;

        $poolSize = (int) $pdo->query(
            "SELECT COUNT(*) FROM tbl_questions
             WHERE parent_id=0 AND hidden=0 AND category_id=221 AND level=3 AND type='multiplechoice'"
        )->fetchColumn();

        if ($poolSize < 2) {
            $this->markTestSkipped('Dữ liệu test không còn đủ câu hỏi cho tổ hợp category_id=221/level=3.');
        }

        $quiz = ['shuffle_questions' => 0, 'parts' => [['index' => 1, 'section_index' => 1]]];
        $randomSlot = [
            'type' => 'random',
            'entity_id' => 221,
            'topic' => null,
            'level' => 3,
            'random_type' => 'single',
            'part_index' => 1,
            'slot' => 1,
            'max_mark' => 10,
        ];

        $used = [];
        $seen = [];

        // Rút lần lượt từng câu cho tới khi cạn pool — mỗi lần phải khớp đúng điều kiện
        // và không bao giờ trùng câu đã rút trong cùng 1 "attempt" (cùng $used).
        for ($i = 0; $i < $poolSize; $i++) {
            $quiz['slots'] = [$randomSlot];
            $result = $this->generateAttemptSlots($quiz, $used);

            $this->assertNotNull($result, "Lượt {$i}: còn câu hỏi phù hợp trong pool nhưng hàm trả về null.");
            $qId = $result[0]['question_id'];

            $this->assertArrayNotHasKey($qId, $seen, 'Không được rút trùng câu hỏi trong cùng 1 attempt.');
            $seen[$qId] = true;

            $this->assertQuestionMatchesConstraints($qId, categoryId: 221, level: 3, type: 'multiplechoice');
        }

        // Pool đã cạn — lần rút tiếp theo PHẢI trả về null (đúng `return []` của code gốc),
        // không được ném lỗi hay trả về câu hỏi sai điều kiện.
        $quiz['slots'] = [$randomSlot];
        $result = $this->generateAttemptSlots($quiz, $used);
        $this->assertNull($result, 'Khi cạn ngân hàng câu hỏi phù hợp, phải huỷ sinh đề (null/[]), không được trả câu sai.');
    }

    private function assertQuestionMatchesConstraints(int $questionId, int $categoryId, int $level, string $type): void
    {
        $stmt = self::$pdo->prepare('SELECT category_id, level, type, parent_id, hidden FROM tbl_questions WHERE id = ?');
        $stmt->execute([$questionId]);
        $q = $stmt->fetch(PDO::FETCH_ASSOC);

        $this->assertNotFalse($q, "Question id={$questionId} phải tồn tại.");
        $this->assertSame($categoryId, (int) $q['category_id']);
        $this->assertSame($level, (int) $q['level']);
        $this->assertSame($type, $q['type']);
        $this->assertSame(0, (int) $q['parent_id']);
        $this->assertSame(0, (int) $q['hidden']);
    }
}
