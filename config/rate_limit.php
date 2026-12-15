<?php
require_once __DIR__.'/database.php';

// Reserve capacity atomically, across PHP workers and browser sessions. Keys contain no raw credentials.
function consume_request_limits(array $limits): bool {
    global $conn;
    // Bound expired limiter storage; indexed cleanup is occasional and never touches business data.
    if(random_int(1,100)===1)db('DELETE FROM login_attempts WHERE window_start<DATE_SUB(NOW(),INTERVAL 2 DAY) LIMIT 200');
    ksort($limits);$allowed=true;$conn->begin_transaction();
    try{
        foreach($limits as $key=>$rule){
            [$maximum,$seconds]=$rule;
            if(!preg_match('/^[a-f0-9]{64}$/D',$key)||$maximum<1||$seconds<1||$seconds>86400)throw new InvalidArgumentException('Batas permintaan tidak valid.');
            db('INSERT INTO login_attempts(attempt_key,attempts,window_start) VALUES(?,1,NOW()) ON DUPLICATE KEY UPDATE attempts=IF(window_start<=DATE_SUB(NOW(),INTERVAL ? SECOND),1,LEAST(attempts+1,1000000)),window_start=IF(window_start<=DATE_SUB(NOW(),INTERVAL ? SECOND),NOW(),window_start)',[$key,$seconds,$seconds]);
            $count=(int)row('SELECT attempts FROM login_attempts WHERE attempt_key=? FOR UPDATE',[$key])['attempts'];
            if($count>$maximum)$allowed=false;
        }
        $conn->commit();
    }catch(Throwable $error){$conn->rollback();throw $error;}
    return $allowed;
}

function ai_request_allowed(int $uid): bool {
    if($uid<1)throw new InvalidArgumentException('Akun tidak valid.');
    return consume_request_limits([
        hash('sha256','ai-minute|'.$uid)=>[6,60],
        hash('sha256','ai-hour|'.$uid)=>[60,3600],
    ]);
}
