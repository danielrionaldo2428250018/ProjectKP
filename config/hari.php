<?php
require_once __DIR__ . '/database.php';
function normalizeStatus($status) {
    return ['H'=>'HADIR','HADIR'=>'HADIR','I'=>'IZIN','IZIN'=>'IZIN','S'=>'SAKIT','SAKIT'=>'SAKIT','A'=>'ALPA','ALPA'=>'ALPA','ALPHA'=>'ALPA','LIBUR'=>'HARI LIBUR','HARI LIBUR'=>'HARI LIBUR'][strtoupper(trim($status))] ?? '-';
}
function labelStatus($status) { return ['HADIR'=>'Hadir','IZIN'=>'Izin','SAKIT'=>'Sakit','ALPA'=>'Alpa','HARI LIBUR'=>'Hari Libur'][normalizeStatus($status)] ?? '-'; }
function isMinggu($tanggal) { return date('w', strtotime($tanggal)) == 0; }
function &holiday_cache(): array {
    static $cache = [];
    return $cache;
}
function preload_holidays(string $from,string $to): void {
    if(!valid_date($from)||!valid_date($to)||$from>$to||(new DateTimeImmutable($from))->diff(new DateTimeImmutable($to))->days>366)throw new InvalidArgumentException('Periode kalender tidak valid.');
    $cache=&holiday_cache();
    for($date=new DateTimeImmutable($from);$date->format('Y-m-d')<=$to;$date=$date->modify('+1 day'))$cache[$date->format('Y-m-d')]=null;
    foreach(rows('SELECT tanggal,status,keterangan FROM hari_libur WHERE tanggal BETWEEN ? AND ?',[$from,$to])as$day)$cache[$day['tanggal']]=['status'=>$day['status'],'keterangan'=>$day['keterangan']];
}
function holiday_data($tanggal) {
    $cache=&holiday_cache();
    if (!array_key_exists($tanggal, $cache)) $cache[$tanggal] = row('SELECT status,keterangan FROM hari_libur WHERE tanggal=?', [$tanggal]);
    return $cache[$tanggal];
}
function isHariLiburDB($conn, $tanggal) { $d = holiday_data($tanggal); return $d && $d['status'] === 'libur'; }
function keteranganHariLibur($conn, $tanggal) { return holiday_data($tanggal)['keterangan'] ?? 'Hari Libur'; }
function isHariLibur($conn, $tanggal) { $d = holiday_data($tanggal); return $d ? $d['status'] === 'libur' : isMinggu($tanggal); }
function labelHariLibur($conn, $tanggal) { return isHariLibur($conn, $tanggal) ? (holiday_data($tanggal)['keterangan'] ?? 'Hari Minggu') : ''; }
