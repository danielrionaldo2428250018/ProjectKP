<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../config/reminders.php';
if(!in_array($argv[1]??'--dry-run',['--dry-run','--collect'],true))throw new InvalidArgumentException('Gunakan --dry-run atau --collect.');
echo json_encode(collect_reminders(($argv[1]??'')==='--collect'),JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE).PHP_EOL;
