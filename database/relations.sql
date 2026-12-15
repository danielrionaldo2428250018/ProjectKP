-- Relasi tabel sistem Hadir (foreign key).
-- Dihasilkan dari scripts/migrate_relations.php --print-sql.
-- Gunakan scripts/migrate_relations.php --apply agar data yatim diperiksa lebih dahulu.

ALTER TABLE `absensi` ADD CONSTRAINT `fk_absensi_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT;
ALTER TABLE `absensi` ADD CONSTRAINT `fk_absensi_log` FOREIGN KEY (`masuk_log_id`) REFERENCES `attendance_logs` (`id`) ON UPDATE CASCADE ON DELETE SET NULL;
ALTER TABLE `device_users` ADD CONSTRAINT `fk_device_users_device` FOREIGN KEY (`device_id`) REFERENCES `devices` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT;
ALTER TABLE `device_users` ADD CONSTRAINT `fk_device_users_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT;
ALTER TABLE `attendance_logs` ADD CONSTRAINT `fk_logs_device` FOREIGN KEY (`device_id`) REFERENCES `devices` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT;
ALTER TABLE `attendance_logs` ADD CONSTRAINT `fk_logs_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE SET NULL;
ALTER TABLE `attendance_outside` ADD CONSTRAINT `fk_outside_attendance` FOREIGN KEY (`attendance_id`) REFERENCES `absensi` (`id`) ON UPDATE CASCADE ON DELETE CASCADE;
ALTER TABLE `attendance_outside` ADD CONSTRAINT `fk_outside_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT;
ALTER TABLE `attendance_evidence` ADD CONSTRAINT `fk_evidence_outside` FOREIGN KEY (`outside_id`) REFERENCES `attendance_outside` (`id`) ON UPDATE CASCADE ON DELETE CASCADE;
