<?php
require_once __DIR__ . '/app.php';
start_session();
if (!isset($_SESSION['id'])) redirect('login');
require_once __DIR__ . '/database.php';
require_once __DIR__ . '/session_security.php';
$currentUser = row('SELECT * FROM users WHERE id=?', [(int) $_SESSION['id']]);
if (!$currentUser || (int)($currentUser['is_active']??1)!==1 || !session_access_valid($_SESSION,$currentUser['password'],time())) { $_SESSION = []; session_destroy(); redirect('login'); }
$_SESSION['last_activity']=time();
unset($currentUser['password']);
$_SESSION['role'] = $currentUser['role'];
$_SESSION['username'] = $currentUser['username'];
