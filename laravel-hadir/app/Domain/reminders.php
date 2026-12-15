<?php
// Compatibility stub for old jobs: the reminder feature has been removed.
function collect_reminders(bool $save=false, ?DateTimeImmutable $now=null): array {
    return ['eligible'=>false,'candidates'=>0,'review'=>0,'message'=>'Fitur pengingat telah dihapus. Tidak ada tindakan dijalankan.'];
}
