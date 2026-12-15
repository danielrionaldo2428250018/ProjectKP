<?php
// Only started by the test harness; the application router blocks /tests.
if(PHP_SAPI!=='cli-server'||!str_ends_with((string)getenv('DB_NAME'),'_test')){http_response_code(404);exit;}
require __DIR__.'/../config/evidence_storage.php';
try{$photo=store_evidence($_FILES['photo']??[]);echo json_encode($photo);}catch(InvalidArgumentException $e){http_response_code(422);echo 'Invalid photo';}
