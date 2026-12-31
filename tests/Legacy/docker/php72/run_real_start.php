<?php

use App\Quiz;
use App\QuizAttempt;
use App\User;
use Illuminate\Contracts\Console\Kernel;

/**
 * Gọi THẬT QuizAttempt::start() của Laravel 5.6 (không port lại) trên dữ liệu
 * production thật (quiz_id=1, "Matran01"), đúng y hệt cách moodleConfirm() trong
 * app/Http/Controllers/Frontend/QuizController.php:434-453 gọi (exam_quiz=null,
 * $quiz truyền trực tiếp) — đây là một trong các call site thật của ::start() còn
 * lại trong code (phần lớn exam_quizzes production dùng ::generate(), không phải
 * ::start(), xem ghi chú trong README).
 *
 * Toàn bộ chạy trong 1 transaction rồi ROLLBACK ở cuối — không để lại rác trong DB.
 */
// public/index.php require thẳng file này TRƯỚC KHI require bootstrap/app.php (không
// qua composer autoload.files) — artisan/console KHÔNG làm vậy, nên array_index_by()
// (dùng trong QuizAttempt::start()) chỉ tồn tại trên luồng HTTP thật, không phải CLI.
// Mô phỏng lại đúng thứ tự boot thật của public/index.php để gọi được hàm.
require '/var/www/html/app/functions.php';
$app = require '/var/www/html/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

DB::beginTransaction();

try {
    // User model Eloquent chạy trên connection MongoDB (Auth::loginUsingId sẽ query
    // Mongo thật, không có trong container test này) -> set thẳng user giả lập, không
    // qua DB, chỉ cần có ->id vì QuizAttempt::start() chỉ dùng \Auth::user()->id.
    $realUserId = (int) DB::table('users')->value('id');
    $fakeUser = new User;
    $fakeUser->id = $realUserId;
    $fakeUser->exists = true;
    Auth::setUser($fakeUser);

    $quiz = Quiz::with(['sections', 'parts', 'slots'])->findOrFail(1)->toArray();

    $attemptCount = QuizAttempt::where(['user_id' => $realUserId, 'quiz_id' => 1])->count();

    $result = QuizAttempt::start(null, $attemptCount, 0, $quiz);

    if (empty($result) || ! ($result instanceof QuizAttempt)) {
        echo 'START_FAILED: '.json_encode($result)."\n";
        DB::rollBack();
        exit(1);
    }

    $attemptId = $result->id;

    // Tìm bảng lưu slot/question_id thật sự được gán cho attempt vừa tạo.
    $rows = DB::table('tbl_question_attempts')
        ->where('attempt_id', $attemptId)
        ->orderBy('slot')
        ->get(['slot', 'question_id', 'part_index', 'section_index', 'max_mark']);

    echo "ATTEMPT_ID={$attemptId}\n";
    echo 'SLOTS='.json_encode($rows)."\n";

    DB::rollBack();
} catch (Throwable $e) {
    DB::rollBack();
    echo 'EXCEPTION: '.get_class($e).': '.$e->getMessage()."\n";
    echo $e->getTraceAsString()."\n";
    exit(1);
}
