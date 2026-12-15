<?php
require_once __DIR__.'/app.php';
function session_access_valid(array $session,string $passwordHash,int $now): bool {
    $idle=max(300,min(7200,(int)setting('SESSION_IDLE_SECONDS','1800')));
    $lifetime=max(1800,min(86400,(int)setting('SESSION_MAX_SECONDS','28800')));
    return isset($session['authenticated_at'],$session['last_activity'],$session['credential_stamp'])
        && is_string($session['credential_stamp'])
        && $session['authenticated_at']<=$now && $session['last_activity']<=$now
        && $now-$session['last_activity']<$idle && $now-$session['authenticated_at']<$lifetime
        && hash_equals(hash('sha256',$passwordHash),$session['credential_stamp']);
}
