<?php

use Unisharp\Laravelfilemanager\LaravelFilemanagerServiceProvider;

/**
 * Bịt lỗ hổng CÓ THẬT trong composer.lock của omegatest-prod: gói
 * unisharp/laravel-filemanager (v1.8.0, pin cứng trong composer.lock) tự khai
 * namespace là `Unisharp\Laravelfilemanager` (chữ thường ở "filemanager"), nhưng
 * config/app.php của app lại đăng ký provider bằng case khác hẳn:
 * `UniSharp\LaravelFilemanager\LaravelFilemanagerServiceProvider`.
 *
 * Trên hệ thống file phân biệt hoa/thường (Linux, kể cả production CentOS), PSR-4
 * autoload của Composer tra theo đúng case đã khai báo nên KHÔNG tìm thấy class ở
 * case sai -> "Class ... not found" khi Laravel boot provider. Production hiện
 * không gặp lỗi này chỉ vì vendor/ + bootstrap/cache/*.php đã được build sẵn từ
 * trước (không ai chạy `composer install` sạch trên production nữa) — một clean
 * install thực sự sẽ gãy y như container này, kể cả trên production.
 *
 * File này KHÔNG sửa gì trong code omegatest-prod — chỉ nạp thêm (qua
 * auto_prepend_file) để class_alias case đúng -> case app đang gọi, cho mục đích
 * chạy golden-master test với code Laravel 5.6 thật trong container PHP 7.2.
 */

require '/var/www/html/vendor/autoload.php';

/*
 * PHP coi tên class/namespace là KHÔNG phân biệt hoa/thường ở tầng engine — chỉ
 * riêng bước autoload (so khớp prefix PSR-4 của Composer) mới phân biệt hoa/thường.
 * Nên chỉ cần ép autoload đúng case MỘT LẦN ở đây; sau đó mọi tham chiếu case khác
 * (như trong config/app.php) đều tự resolve đúng, không cần class_alias.
 */
class_exists(LaravelFilemanagerServiceProvider::class);
