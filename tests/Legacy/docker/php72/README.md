# Chạy THẬT code Laravel 5.6 (không port lại) để đối chiếu golden-master

Thư mục này dựng container PHP 7.2 + chạy thẳng code production thật từ
`../omegatest-prod` (KHÔNG port lại logic như `LegacyQuizAttemptGenerationTest.php`)
để kiểm chứng ở mức tin cậy cao nhất: gọi đúng hàm `QuizAttempt::start()` thật, trên
dữ liệu MySQL thật đã restore, rồi so kết quả với golden-master đã viết.

## Cách dựng lại

```bash
# 1. MySQL 5.7 chứa dữ liệu thật (xem ../README.md nếu chưa restore)
docker run -d --name omegatest-legacy-mysql -e MYSQL_ROOT_PASSWORD=testpass \
  -e MYSQL_DATABASE=testing -p 127.0.0.1:33061:3306 mysql:5.7
gunzip -c mysql_testing.sql.gz | docker exec -i omegatest-legacy-mysql mysql -uroot -ptestpass testing

# 2. Build image PHP 7.2 (bản production dùng đúng PHP ^7.2.34)
cd tests/Legacy/docker/php72
docker build -t omegatest-legacy-php72 .

# 3. Chạy container, mount CODE THẬT từ omegatest-prod + thư mục script này
docker run -d --name omegatest-legacy-app \
  -v /path/to/omegatest-prod:/var/www/html \
  -v $(pwd):/shim \
  -w /var/www/html \
  omegatest-legacy-php72 sleep infinity

# 4. composer install (dùng đúng composer.lock, không đổi version nào)
docker exec omegatest-legacy-app composer install --no-interaction --prefer-dist \
  --ignore-platform-req=ext-mongodb

# 5. Trỏ .env của container sang DB test (không đụng .env thật của omegatest-prod) —
#    copy .env.docker-test (tạo thủ công, DB_HOST=<ip container mysql>, CACHE/SESSION/
#    QUEUE driver = file/sync để tránh cần MongoDB thật) đè .env BÊN TRONG container.

# 6. Chạy script gọi thật QuizAttempt::start()
docker exec omegatest-legacy-app php -d auto_prepend_file=/shim/legacy-provider-shim.php \
  /shim/run_real_start.php
```

## 2 lỗ hổng CÓ THẬT phát hiện khi chạy production code sạch (không phải lỗi mình tạo ra)

1. **`legacy-provider-shim.php`** — `composer.lock` pin cứng `unisharp/laravel-filemanager
   v1.8.0`, package này tự khai `namespace Unisharp\Laravelfilemanager` (chữ thường ở
   "filemanager") nhưng `config/app.php` đăng ký provider với case khác hẳn:
   `UniSharp\LaravelFilemanager\...`. Trên filesystem phân biệt hoa/thường (Linux, kể cả
   production CentOS), `composer install` sạch từ đầu sẽ crash ngay khi boot vì autoload
   PSR-4 của Composer so khớp case. Production hiện không gặp vì `vendor/` +
   `bootstrap/cache/*.php` đã build sẵn từ rất lâu, không ai `composer install` lại —
   nhưng bất kỳ ai cần build lại từ đầu (CI, máy dev mới, server mới) sẽ gãy y hệt.
   Fix tạm (chỉ trong container test, KHÔNG sửa code production): ép autoload đúng case
   một lần qua `auto_prepend_file`.
2. **`array_index_by()` (dùng trong `QuizAttempt::start()`) chỉ tồn tại trên luồng HTTP.**
   `public/index.php` require thẳng `app/functions.php` TRƯỚC KHI boot app — KHÔNG qua
   composer autoload. File `artisan` (CLI) không require file này. Nghĩa là
   `QuizAttempt::start()` không thể gọi được từ artisan command/tinker/cron CLI thật sự —
   chỉ chạy được khi tới từ 1 HTTP request thật. Script `run_real_start.php` phải tự
   require lại file này để mô phỏng đúng thứ tự boot của `public/index.php`.

## Kết quả đối chiếu (đã chạy thật, quiz_id=1 "Matran01")

Gọi `QuizAttempt::start(null, 0, 0, $quiz)` thật (đúng cách `moodleConfirm()` trong
`QuizController.php:453` gọi) trên dữ liệu MySQL thật, trong 1 transaction rồi ROLLBACK
(không để lại rác). Kết quả ghi vào `tbl_question_attempts` gồm **85 dòng**, không phải
12 như golden-master hiện tại — vì câu hỏi dạng `group` (đoạn văn có nhiều câu con) được
**isertQuestionTyle() (hàm RIÊNG, lines ~600+, KHÔNG nằm trong phạm vi đã port) bung ra
nhiều dòng con**, mỗi câu con 1 slot số tăng dần, câu cha chỉ là header (`max_mark=0`).

Tuy nhiên — đối chiếu đúng phạm vi mà `LegacyQuizAttemptGenerationTest.php` port (thuật
toán CHỌN câu hỏi theo từng slot gốc trong `quiz['slots']`, không phải bước bung group
thành câu con): **câu hỏi được chọn cho cả 12 slot gốc khớp CHÍNH XÁC 100%** với golden
master đã viết — slot đầu tiên (header) của mỗi part lần lượt là
`1, 11, 24, 41, 51, 64, 77, 95, 96, 88, 89, 94`, đúng từng số với
`test_golden_master_static_quiz_matran01()`. **Phần thuật toán rủi ro cao nhất (chọn
câu hỏi) đã được xác nhận đúng ở mức tin cậy cao nhất: chạy thật code Laravel 5.6 thật.**

## Phát hiện phụ: `::start()` gần như không được dùng trong production hiện tại

Quét toàn bộ `exam_quizzes` thật: 628/633 dòng có `type=2` (dùng `QuizAttempt::generate()`
— "clone từ mã đề thi", một hàm KHÁC, chưa được golden-master). Chỉ 5 dòng có `type=1`
(dùng `::start()`) và cả 5 đều có `quiz_id=0` — tức **không có đề thi thật nào trong
production hiện tại thực sự đi qua `QuizAttempt::start()` với 1 quiz cụ thể**. Hàm này
vẫn tồn tại và được gọi thật ở nơi khác (luồng tích hợp Moodle — `moodleConfirm()`), và
vẫn đáng giữ golden-master (nhất là nếu dùng lại cho đề luyện thi sau này — xem quyết
định "Giữ để dùng sau" trong README gốc). Nhưng nếu muốn golden-master đúng cái đang
chạy NHIỀU NHẤT trong production thật hôm nay, mục tiêu tiếp theo nên là
`QuizAttempt::generate()`, không phải `::start()`.
