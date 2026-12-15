<?php
require_once __DIR__.'/attendance_queries.php';
function chat_reader_connection(): mysqli {
    $user=(string)setting('REPORT_DB_USER');$password=(string)setting('REPORT_DB_PASSWORD');
    if($user==='' || $password==='' || $user===(string)setting('DB_USER'))throw new RuntimeException('Administrator perlu menyiapkan akun database khusus baca untuk asisten.');
    $db=new mysqli((string)setting('DB_HOST','127.0.0.1'),$user,$password,(string)setting('DB_NAME'),(int)setting('DB_PORT',3306));
    $db->set_charset('utf8mb4');$db->begin_transaction(MYSQLI_TRANS_START_READ_ONLY|MYSQLI_TRANS_START_WITH_CONSISTENT_SNAPSHOT);
    return $db;
}
function chat_intent(string $question): string {
    $q=mb_strtolower(trim($question));
    if($q===''||mb_strlen($q)>500)throw new InvalidArgumentException('Tulis pertanyaan maksimal 500 karakter.');
    if(preg_match('/\b(hapus|ubah|tambah|insert|update|delete|drop|alter|sql|password|token|kunci|uid)\b/u',$q))throw new InvalidArgumentException('Asisten hanya membaca laporan kehadiran. Tindakan perubahan dan akses rahasia tidak tersedia.');
    if(preg_match('/belum|tidak hadir/u',$q))return 'missing';
    if(preg_match('/terlambat|keterlambatan/u',$q))return 'late';
    if(preg_match('/izin.*sakit|sakit.*izin/u',$q))return 'excused';
    if(preg_match('/\bizin\b/u',$q))return 'IZIN';
    if(preg_match('/\bsakit\b/u',$q))return 'SAKIT';
    if(preg_match('/\b(alpa|alpha)\b/u',$q))return 'missing';
    if(preg_match('/hari libur|hari kerja/u',$q))return 'holiday';
    if(preg_match('/rfid|kartu/u',$q))return 'RFID';
    if(preg_match('/fingerprint|sidik/u',$q))return 'FINGERPRINT';
    if(preg_match('/luar toko/u',$q))return 'LUAR_TOKO';
    if(preg_match('/hadir|absensi|ringkasan|statistik/u',$q))return 'summary';
    throw new InvalidArgumentException('Gunakan pertanyaan tentang belum absen, izin/sakit, terlambat, hari libur, hadir, RFID, sidik jari, luar toko, atau ringkasan.');
}
function chat_ai_statistics(array $snapshot,bool $individual): array {
    $data=array_intersect_key($snapshot,array_flip(['from','to','present','excused','late','late_unknown','absent','missing','sources','pending_scans','lateness_configured']));
    $data['scope']=$individual?'employee':'all';
    return $data;
}
function chat_answer(string $question,string $from,string $to,?int $onlyUserId=null): array {
    $intent=chat_intent($question);$db=chat_reader_connection();
    try{
        $reader=static function(string $sql,array $params)use($db):array{
            if(!str_starts_with($sql,'SELECT '))throw new LogicException('Hanya query laporan tetap yang diperbolehkan.');
            $stmt=$db->prepare($sql);if($params)$stmt->bind_param(str_repeat('s',count($params)),...$params);$stmt->execute();return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        };
        $scope=['type'=>'all','label'=>'Seluruh karyawan (gabungan)','user_id'=>null];
        if($onlyUserId!==null){
            if($onlyUserId<1)throw new InvalidArgumentException('Pilih karyawan yang valid.');
            $selected=$reader("SELECT id,nama,is_active FROM users WHERE id=? AND role <> 'SUPER_ADMIN'",[$onlyUserId]);
            if(!$selected)throw new InvalidArgumentException('Karyawan tidak ditemukan atau bukan peserta absensi. Pilih ulang karyawan.');
            $scope=['type'=>'employee','label'=>$selected[0]['nama'].((int)$selected[0]['is_active']===1?'':' (nonaktif)'),'user_id'=>$onlyUserId];
        }
        $snapshot=attendance_snapshot($from,$to,$reader,null,$onlyUserId);
        $db->commit();
    }finally{$db->close();}
    $people=[];
    foreach($snapshot['details'] as $p){
        $include=match($intent){'missing'=>in_array($p['state'],['MISSING','ABSENT'],true),'late'=>($p['late_minutes']??0)>0,'excused'=>$p['state']==='EXCUSED','IZIN'=>in_array($p['status'],['IZIN','I'],true),'SAKIT'=>in_array($p['status'],['SAKIT','S'],true),'RFID','FINGERPRINT','LUAR_TOKO'=>$p['state']==='PRESENT'&&$p['source']===$intent,default=>false};
        if($include)$people[]=$p;
    }
    $answer=match($intent){
        'missing'=>count($people).' catatan karyawan/hari belum memiliki kehadiran sah pada periode ini.',
        'late'=>$snapshot['lateness_configured']?count($people).' kejadian terlambat. Jam atau jadwal yang tidak tersedia tidak ditebak.':'Perhitungan keterlambatan belum aktif. Jam masuk kerja belum ditetapkan.',
        'IZIN','SAKIT','excused'=>count($people).' catatan karyawan/hari '.match($intent){'IZIN'=>'izin','SAKIT'=>'sakit',default=>'izin/sakit'}.' pada periode ini.',
        'holiday'=>count(array_filter($snapshot['days'],fn($d)=>$d['holiday'])).' hari libur menurut kalender kerja pada periode ini (termasuk Minggu tanpa pengaturan khusus). Ini bukan jumlah libur yang disetujui untuk estimasi gaji.',
        'RFID','FINGERPRINT','LUAR_TOKO'=>count($people).' hari hadir melalui '.source_label($intent).'.',
        default=>"Tercatat {$snapshot['present']} hari hadir, {$snapshot['excused']} izin/sakit, dan {$snapshot['absent']} hari tidak hadir pada hari kerja yang sudah selesai."
    };
    if($snapshot['pending_scans'])$answer.=' Ada '.$snapshot['pending_scans'].' scan belum diproses; hasil dapat berubah setelah pemetaan.';
    if($onlyUserId!==null)$answer.=' Scan yang belum diketahui pemiliknya tidak dimasukkan dalam laporan karyawan ini.';
    $ai=null;$notice=null;
    if(filter_var(setting('GEMINI_ENABLED','0'),FILTER_VALIDATE_BOOLEAN)){
        require_once __DIR__.'/gemini.php';
        require_once __DIR__.'/rate_limit.php';
        // Only fixed aggregate fields leave the server. No names, free text, photos, PIN, or GPS.
        $minimum=chat_ai_statistics($snapshot,$onlyUserId!==null);
        try{if(!ai_request_allowed((int)($_SESSION['id']??0)))throw new RuntimeException('Batas AI akun tercapai.');$ai=gemini_summary($minimum,$intent);}catch(Throwable $error){$notice='Ringkasan AI belum tersedia. Hasil perhitungan aplikasi tetap ditampilkan.';}
    }
    return ['answer'=>$answer,'scope'=>$scope,'people'=>array_slice($people,0,100),'total'=>count($people),'from'=>$from,'to'=>$to,'generated_at'=>$snapshot['generated_at'],'ai'=>$ai,'notice'=>$notice];
}
