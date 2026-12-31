<?php
/**
 * Gọi THẬT QuizAttempt::generate() (không port lại) — hàm đang được cấu hình dùng
 * cho 628/633 exam_quizzes thật (type=2, "sinh mã đề").
 *
 * LƯU Ý QUAN TRỌNG: tbl_quiz_finals (bảng chứa "mã đề" đã sinh sẵn) đang HOÀN TOÀN
 * RỖNG trong bản dump production đã restore — vì cron apiClearDB dọn dẹp bảng này
 * sau mỗi đợt thi, và bản dump được lấy vào lúc không có kỳ thi nào đang/sắp diễn ra.
 * Không có dữ liệu mã đề thật nào để dùng trực tiếp -> phải tự tạo 1 mã đề synthetic
 * (nhưng cấu trúc bảng/field là THẬT, lấy nguyên question_id thật từ quiz_id=1 Matran01
 * để vẫn tham chiếu được câu hỏi thật), insert trong transaction, gọi generate() THẬT,
 * rồi rollback toàn bộ — không để lại rác, kể cả phần generate() tự commit (dùng
 * transaction lồng nhau của Laravel: commit() bên trong chỉ giảm nesting counter,
 * không COMMIT thật khi còn transaction ngoài đang mở).
 */
require '/var/www/html/app/functions.php';
$app = require '/var/www/html/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

\DB::beginTransaction(); // outer — mọi thứ bên trong, kể cả generate(), nằm trong này

try {
    $realUserId = (int) \DB::table('users')->value('id');
    $fakeUser = new \App\User();
    $fakeUser->id = $realUserId;
    $fakeUser->exists = true;
    \Auth::setUser($fakeUser);

    $now = date('Y-m-d H:i:s');

    $finalId = \DB::table('tbl_quiz_finals')->insertGetId([
        'preview' => 0,
        'number_of_beat' => '1',
        'quiz_id' => 1, // tái dùng quiz_id thật (Matran01) cho hợp lý, không bắt buộc
        'prefix_code' => 'TEST',
        'user_id' => $realUserId,
        'attempt' => 0,
        'shuffle_question' => 0,
        'finished' => 0,
        'state' => 'todo',
        'time_limit' => 3600,
        'time_left' => 3600,
        'time_start' => time(),
        'type_code' => 1,
        'current_section' => 1,
        'current_part' => 1,
        'shuffle_answer' => 0,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    \DB::table('tbl_quiz_section_finals')->insert([
        'final_id' => $finalId,
        'user_id' => $realUserId,
        'index' => 1,
        'time_limit' => 3600,
        'time_left' => 3600,
        'max_grade' => 10,
        'state' => 'todo',
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    \DB::table('tbl_quiz_part_finals')->insert([
        'final_id' => $finalId,
        'user_id' => $realUserId,
        'section_index' => 1,
        'index' => 1,
        'time_limit' => 1800,
        'time_left' => 1800,
        'max_grade' => 10,
        'state' => 'todo',
        'layout' => json_encode([]),
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    // Dùng 2 question_id THẬT đã có trong dữ liệu thật (quiz_id=1: câu 2, câu 3).
    $slotDefs = [
        ['question_id' => 2, 'parent_slot' => 0, 'slot' => 1, 'max_mark' => 8],
        ['question_id' => 3, 'parent_slot' => 0, 'slot' => 2, 'max_mark' => 8],
    ];
    $finalSlotIds = [];
    foreach ($slotDefs as $def) {
        $finalSlotIds[] = \DB::table('tbl_question_finals')->insertGetId([
            'question_id' => $def['question_id'],
            'final_id' => $finalId,
            'user_id' => $realUserId,
            'section_index' => 1,
            'part_index' => 1,
            'parent_slot' => $def['parent_slot'],
            'slot' => $def['slot'],
            'state' => 'todo',
            'finished' => 0,
            'flagged' => 0,
            'max_mark' => $def['max_mark'],
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
    // 1 dòng data cho slot đầu tiên — mô phỏng layout câu trả lời đã chốt sẵn trong mã đề.
    \DB::table('tbl_question_data_finals')->insert([
        'question_attempt_id' => $finalSlotIds[0],
        'key' => 'shuffle_answer',
        'value' => '1',
    ]);

    $realExamQuizId = (int) \DB::table('exam_quizzes')->value('id');
    $examQuiz = [
        'id' => $realExamQuizId,
        'layout' => json_encode([$finalId]), // chỉ 1 mã đề -> array_rand deterministic
    ];

    $result = \App\QuizAttempt::generate($examQuiz, 0);

    if (empty($result) || !($result instanceof \App\QuizAttempt)) {
        echo "GENERATE_FAILED\n";
        \DB::rollBack();
        exit(1);
    }

    $attemptId = $result->id;

    $sections = \DB::table('tbl_quiz_section_attempts')->where('attempt_id', $attemptId)->get();
    $parts = \DB::table('tbl_quiz_part_attempts')->where('attempt_id', $attemptId)->get();
    $slots = \DB::table('tbl_question_attempts')->where('attempt_id', $attemptId)->orderBy('slot')->get();
    $slotIds = $slots->pluck('id')->all();
    $data = \DB::table('tbl_question_attempt_data')->whereIn('question_attempt_id', $slotIds)->get();

    echo "QUIZ_ATTEMPT=" . json_encode([
        'quiz_id' => $result->quiz_id,
        'quiz_final_id' => $result->quiz_final_id,
        'exam_quiz_id' => $result->exam_quiz_id,
        'time_limit' => $result->time_limit,
        'time_left' => $result->time_left,
    ]) . "\n";
    echo "SECTIONS=" . json_encode($sections) . "\n";
    echo "PARTS=" . json_encode($parts) . "\n";
    echo "SLOTS=" . json_encode($slots) . "\n";
    echo "DATA=" . json_encode($data) . "\n";

    \DB::rollBack();
} catch (\Throwable $e) {
    \DB::rollBack();
    echo "EXCEPTION: " . get_class($e) . ": " . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
    exit(1);
}
