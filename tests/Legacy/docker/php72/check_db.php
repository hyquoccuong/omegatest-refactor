<?php
$app = require '/var/www/html/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();
echo \DB::connection()->getPdo() ? "DB OK\n" : "DB FAIL\n";
echo \DB::table('tbl_quizzes')->count() . " quizzes\n";
