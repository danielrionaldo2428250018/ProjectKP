<?php
require dirname(__DIR__).'/vendor/autoload.php';
$app=require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(!app()->environment('local','testing') || !str_ends_with(setting('DB_NAME'),'_test'))throw new RuntimeException('Regression tests require a local _test database.');
App\Support\HadirRuntime::database();
$_SESSION=[];
function test_env(string $assignment):bool{
    [$key,$value]=array_pad(explode('=',$assignment,2),2,'');
    config(['hadir.'.$key=>$value]);
    return putenv($assignment);
}
