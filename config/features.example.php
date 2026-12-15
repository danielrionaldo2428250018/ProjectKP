<?php
// Copy to features.local.php on the server. Environment variables take priority.
// Keep outside disabled until migration, private directory and GD are ready.
return [
 // Aktifkan setelah kunci widget Managed dan hostname produksi diisi.
 'TURNSTILE_ENABLED'=>'0',
 'TURNSTILE_SITE_KEY'=>'',
 'TURNSTILE_SECRET_KEY'=>'',
 'TURNSTILE_HOSTNAME'=>'localdan.web.id',
 'OUTSIDE_ENABLED'=>'0',
 'EVIDENCE_STORAGE_PATH'=>'/var/lib/hadir/evidence',
 'GEMINI_ENABLED'=>'0',
 'GEMINI_API_KEY'=>'',
 'GEMINI_MODEL'=>'',
 'REPORT_DB_USER'=>'',
 'REPORT_DB_PASSWORD'=>'',
 // Enable on HTTPS production behind a trusted reverse proxy. Do not use on HTTP preview.
 'SESSION_COOKIE_SECURE'=>'1',
];
