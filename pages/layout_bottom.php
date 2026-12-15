<?php
require_once __DIR__ . '/../config/auth.php';
if (!isset($pageTitle)) redirect('dashboard');
?></main><footer class="footer"><span>Hadir · Mitra Mas Motor</span><span>Zona waktu <?= e(date_default_timezone_get()) ?></span></footer></div></body></html>
