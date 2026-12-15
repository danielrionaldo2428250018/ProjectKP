<?php
// Retired route; overwrite the old handler on existing installations.
http_response_code(404);
header('Content-Type: text/plain; charset=utf-8');
exit('Halaman tidak tersedia.');
