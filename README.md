# Omegatest Refactor — Laravel 13 + Inertia.js + Vue 3

Repo refactor cho hệ thống thi Omegatest (production gốc: xem repo `omegatest-prod`),
giữ nguyên nghiệp vụ, nâng cấp nền tảng.

## Stack (đã xác nhận chạy được)

- Backend: **Laravel 13.50** (PHP ^8.3, test với 8.3.30 qua Laragon)
- Frontend: **Inertia.js 3.8 + Vue 3.5 + TypeScript + Tailwind 4**
- Auth: Laravel Fortify — bật sẵn: đăng ký (registration), xác thực 2 lớp (2FA),
  passkeys, xác nhận mật khẩu cho hành động nhạy cảm. Tắt: xác thực email (hệ
  thống cũ không yêu cầu, thí sinh đăng ký qua luồng riêng — xem lại khi migrate
  `Frontend\LoginController@apiExamRegistration`)
- Queue: Horizon (thay worker `while(true)` cũ) — **chưa cài, làm ở giai đoạn sau**
- Realtime: Reverb (thay polling) — **chưa cài, làm ở giai đoạn sau**

## Môi trường local đã xác nhận

- PHP: `C:\laragon\bin\php\php-8.3.30-Win32-vs16-x64`
- Composer: `C:\ProgramData\ComposerSetup\bin\composer.phar`
- `composer install`, `npm install`, `php artisan migrate`, `npm run build` — tất cả chạy OK

## Liên hệ với bản production

- `../omegatest-prod` — snapshot mã nguồn + .git thật đang chạy trên server, dùng làm
  tham chiếu đối chiếu nghiệp vụ (golden-master test) khi migrate từng module.

## Quyết định nghiệp vụ đã chốt

- **Giữ tính năng random câu hỏi theo slot** (nhánh `type=random` của `QuizAttempt::start`)
  dù hiện chưa đề VSTEP35 nào dùng (387/387 slot trong dữ liệu production đều static) —
  dự kiến dùng cho đề luyện thi/TUYCHON sau này. Không cắt phạm vi.

## Phát hiện khi đối chiếu với code Laravel 5.6 thật (chạy trong container PHP 7.2)

- `QuizAttempt::start()` (đã golden-master) **hầu như không dùng cho đề thi thật hiện
  tại** — 628/633 `exam_quizzes` thật dùng `type=2` (→ `::generate()`), chỉ 5 dòng dùng
  `::start()` và cả 5 đều `quiz_id=0`. Đã golden-master thêm `::generate()` —
  xem `tests/Legacy/LegacyQuizGenerateTest.php`.
- `tbl_quiz_finals` (bảng "mã đề" mà `::generate()` clone từ đó) **đang hoàn toàn rỗng**
  trong bản dump đã restore — cron `apiClearDB` dọn bảng này sau mỗi đợt thi. Golden
  master của `::generate()` phải dùng dữ liệu synthetic (nhưng chạy bằng code thật qua
  container để xác nhận field-mapping đúng) — chi tiết: `tests/Legacy/docker/php72/README.md`.
- Chạy `composer install` sạch trên filesystem phân biệt hoa/thường (Linux, kể cả
  production) sẽ crash do lệch case namespace của `unisharp/laravel-filemanager` —
  production hiện không gặp chỉ vì `vendor/` đã build sẵn từ lâu.

## Lộ trình

1. [x] Scaffold Laravel 13 + Inertia + Vue 3, xác nhận build chạy được
2. [ ] Golden-master test cho 3 thuật toán rủi ro cao — viết trước khi đụng vào bất kỳ
       module nghiệp vụ nào:
    - [x] Random câu hỏi theo slot (`tests/Legacy/LegacyQuizAttemptGenerationTest.php`)
    - [x] Tính điểm + lệch điểm giữa giám khảo (`tests/Legacy/LegacyGradingDeviationTest.php`)
    - [x] Điều kiện mở/đóng ca thi theo giờ (`tests/Legacy/LegacyExamShiftTimingTest.php`)
    - [x] (bổ sung) `QuizAttempt::generate()` — hàm thực sự dùng cho 628/633 đề thi thật
          (`tests/Legacy/LegacyQuizGenerateTest.php`), đã đối chiếu với code Laravel 5.6
          thật chạy trong container PHP 7.2 — xem "Phát hiện" bên dưới.
    - **28 test, 591 assertion, pass toàn bộ.** Phát hiện 1 quirk thật của code gốc cần
      quyết định trước khi migrate: xem "Quirk cần quyết định" bên dưới.
3. [x] CI (lint + test) chạy trên GitHub Actions — `.github/workflows/tests.yml`
       (pint --test, phpstan/larastan, phpunit, `vp check`, `vue-tsc`). Test DB-backed
       (`LegacyQuizAttemptGenerationTest`, cần MySQL thật qua Docker) tự `markTestSkipped`
       nếu không có DB — CI không restore dữ liệu production, chỉ chạy các test thuần.
4. [~] Module 1: Ngân hàng câu hỏi & đề thi — đang làm, xem mục bên dưới
5. [ ] Module 2: Đăng ký thi, tổ chức ca/phòng
6. [ ] Module 3: Chấm thi & phúc khảo
7. [ ] Module 4: Làm bài thi trực tiếp + giám sát phòng thi realtime (Reverb)
8. [ ] Tích hợp HiFACE — tách thành adapter riêng, có interface rõ ràng

## Module 1 — Ngân hàng câu hỏi & đề thi (tiến độ)

Đã làm (lớp dữ liệu, chưa có UI):

- Migration + model cho ngân hàng câu hỏi: `question_categories`, `topics`, `questions`,
  `question_answers`, `question_options`. Phạm vi hiện tại: chỉ loại multiplechoice/group
  (chiếm đa số dữ liệu thật, 88+7/103) — các loại khác (matching/cloze/drag-drop/
  speaking_mindmap) và bảng con tương ứng để đợt sau, khi xây editor riêng cho từng loại.
- Migration + model cho cấu trúc đề thi mẫu (KHÁC quiz_attempt/quiz_final đã golden-master):
  `quizzes`, `quiz_sections`, `quiz_parts`, `quiz_slots`.
- 3 quyết định đã chốt với người dùng:
    1. `question_options` giữ nguyên dạng key-value đa năng như code gốc (không chuẩn hoá
       thành cột thật).
    2. Section→Part→Slot giữ khoá ghép `[quiz_id, index]` như code gốc (không đổi sang
       `section_id`/`part_id` chuẩn) — dùng package `awobaz/compoships` (tương thích
       Laravel 13/PHP 8.3, đã xác nhận cài & chạy được) để khai báo quan hệ
       `hasMany`/`belongsTo` nhiều cột.
    3. Bật lại rule tổng `time_limit` các section không vượt quá đề (đã bị comment out
       ngầm trong code gốc) — **chưa làm ở bước này**, sẽ thêm khi viết `QuizSectionRequest`.
- Test `tests/Feature/QuestionBankModelsTest.php`: xác nhận quan hệ khoá ghép
  Quiz→Section→Part→Slot hoạt động đúng (phát hiện và sửa 1 lỗi thật: tham số
  `foreignKey`/`localKey` của Compoships bị đảo ngược — xem lịch sử commit).

Việc còn lại: CRUD Inertia/Vue cho danh mục câu hỏi + soạn câu hỏi multiplechoice/group,
sau đó UI soạn cấu trúc đề thi.

## Quirk cần quyết định (phát hiện khi viết golden-master test)

`QuizController::confirm()` tính giờ kết thúc kỳ thi bằng mốc `23:59:00` của ngày cuối
(`end_date`), **không phải `23:59:59`** — mất đúng 59 giây cuối ngày. Một thí sinh bấm
vào thi lúc 23:59:30 ngày cuối sẽ bị coi là "kỳ thi đã kết thúc" dù vẫn còn trong ngày.
Đã ghi lại đúng hành vi này trong golden-master test (`test_quirk_exam_is_considered_ended_at_23_59_30_on_last_day`)
để giữ nguyên nghiệp vụ mặc định. **Cần hỏi người phụ trách nghiệp vụ**: đây là chủ đích
(có lý do) hay chỉ là lỗi viết `23:59:00` nhầm thay vì `23:59:59`, trước khi quyết định
giữ nguyên hay sửa khi viết module mới.
