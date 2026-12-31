# Legacy golden-master tests

Các test trong thư mục này **không kiểm thử code của repo refactor** — chúng kiểm
thử lại đúng thuật toán của hệ thống cũ (`omegatest-prod`) chạy trên **dữ liệu thật**
đã backup từ production, để làm "golden master" / "characterization test": khi
module tương ứng được viết lại trong Laravel 13, output phải khớp với các test này.

## Vì sao không chạy thẳng code Laravel 5.6 cũ

Máy dev hiện chỉ có PHP 8.3 (không có PHP 7.2), nên không bootstrap được app Laravel
5.6 cũ trực tiếp. Thay vào đó, các test port lại **chính xác logic** của
`QuizAttempt::start()` (xem `C:\src\omegatest-prod\app\QuizAttempt.php:510-575`)
bằng PHP thuần + PDO, chạy trên **MySQL chứa dữ liệu thật** restore từ backup
production (không phải dữ liệu giả lập).

⚠️ Đây là **port, không phải chạy trực tiếp code gốc** — độ tin cậy thấp hơn một bậc
so với golden master lý tưởng. Nếu cần độ tin cậy tuyệt đối, bước tiếp theo nên dựng
thêm 1 container PHP 7.2 + Laravel 5.6 thật (đã có Dockerfile mẫu trong
`docs/HUONG-DAN-DEPLOY-VPS.md` của repo prod) để gọi thẳng `QuizAttempt::start()`.

## Môi trường cần có để chạy test này

```bash
docker run -d --name omegatest-legacy-mysql \
  -e MYSQL_ROOT_PASSWORD=testpass -e MYSQL_DATABASE=testing \
  -p 127.0.0.1:33061:3306 mysql:5.7

# Restore dump thật (lấy từ production qua SSH, xem lịch sử phiên làm việc)
gunzip -c mysql_testing.sql.gz | docker exec -i omegatest-legacy-mysql mysql -uroot -ptestpass testing
```

Biến môi trường (có default khớp lệnh trên, override được qua phpunit.xml hoặc env):
`LEGACY_DB_HOST` (127.0.0.1), `LEGACY_DB_PORT` (33061), `LEGACY_DB_USER` (root),
`LEGACY_DB_PASS` (testpass), `LEGACY_DB_NAME` (testing).

Không có DB này → test tự `markTestSkipped`, không fail CI.
