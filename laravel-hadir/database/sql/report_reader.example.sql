-- TEMPLATE ONLY: replace database, username, host and password before executing as DB administrator.
-- Run after Laravel migrations. Never grant write access to this account.
CREATE USER 'hadir_reader'@'localhost' IDENTIFIED BY 'REPLACE_WITH_RANDOM_PRIVATE_PASSWORD';
GRANT SELECT (id,nama,role,is_active,attendance_required,employment_start,employment_end) ON hadir_laravel_test.users TO 'hadir_reader'@'localhost';
GRANT SELECT (id,user_id,tanggal,status,jam_masuk,sumber,sumber_masuk) ON hadir_laravel_test.absensi TO 'hadir_reader'@'localhost';
GRANT SELECT (tanggal,status) ON hadir_laravel_test.hari_libur TO 'hadir_reader'@'localhost';
GRANT SELECT (effective_from,starts_at,grace_minutes) ON hadir_laravel_test.work_schedules TO 'hadir_reader'@'localhost';
GRANT SELECT (id,user_id,processed_at,scanned_at) ON hadir_laravel_test.attendance_logs TO 'hadir_reader'@'localhost';
