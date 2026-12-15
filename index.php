<?php
require_once __DIR__ . '/config/app.php';
start_session();
redirect(isset($_SESSION['id']) ? 'dashboard' : 'login');
