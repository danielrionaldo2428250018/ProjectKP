<?php
require_once __DIR__.'/attendance_policy.php';
// Fixed queries only. The optional reader allows the chatbot to use a SELECT-only account.
function attendance_snapshot(string $from, string $to, ?callable $reader=null, ?DateTimeImmutable $now=null, ?int $onlyUserId=null): array {
    $read=$reader ?? 'rows';$now??=new DateTimeImmutable();
    if (!valid_date($from)||!valid_date($to)||$from<'2000-01-01'||$from>$to||$to>$now->format('Y-m-d')||(new DateTimeImmutable($from))->diff(new DateTimeImmutable($to))->days>92) throw new InvalidArgumentException('Pilih periode hingga hari ini, maksimal 93 hari.');
    if($onlyUserId!==null && $onlyUserId<1)throw new InvalidArgumentException('Akun tidak valid.');
    $users=$read("SELECT id,nama,role,is_active,attendance_required,employment_start,employment_end FROM users WHERE role <> 'SUPER_ADMIN'".($onlyUserId!==null?' AND id=?':'').' ORDER BY nama',$onlyUserId!==null?[$onlyUserId]:[]);
    $records=$read('SELECT a.id,a.user_id,a.tanggal,a.status,a.jam_masuk,a.sumber,a.sumber_masuk,u.nama FROM absensi a JOIN users u ON u.id=a.user_id WHERE a.tanggal BETWEEN ? AND ? AND u.role <> ?'.($onlyUserId!==null?' AND a.user_id=?':'').' ORDER BY a.tanggal,u.nama',$onlyUserId!==null?[$from,$to,'SUPER_ADMIN',$onlyUserId]:[$from,$to,'SUPER_ADMIN']);
    $holidays=$read('SELECT tanggal,status FROM hari_libur WHERE tanggal BETWEEN ? AND ?',[$from,$to]);
    $schedules=$read('SELECT effective_from,starts_at,grace_minutes FROM work_schedules WHERE effective_from<=? ORDER BY effective_from',[$to]);
    $pendingParams=[$from.' 00:00:00',(new DateTimeImmutable($to))->modify('+1 day')->format('Y-m-d H:i:s')];
    if($onlyUserId!==null)$pendingParams[]=$onlyUserId;
    $pending=$read('SELECT COUNT(*) n FROM attendance_logs WHERE processed_at IS NULL AND scanned_at>=? AND scanned_at<?'.($onlyUserId!==null?' AND user_id=?':''),$pendingParams);
    $byUser=[];foreach($records as $a)$byUser[$a['user_id']][$a['tanggal']]=$a;
    $calendar=[];foreach($holidays as $h)$calendar[$h['tanggal']]=$h['status'];
    $result=['from'=>$from,'to'=>$to,'generated_at'=>$now->format('Y-m-d H:i:s'),'present'=>0,'excused'=>0,'late'=>0,'late_unknown'=>0,'absent'=>0,'missing'=>0,'sources'=>[],'days'=>[],'details'=>[],'pending_scans'=>(int)($pending[0]['n']??0),'lateness_configured'=>false];
    for($day=new DateTimeImmutable($from);$day->format('Y-m-d')<=$to;$day=$day->modify('+1 day')){
        $date=$day->format('Y-m-d');$holiday=isset($calendar[$date])?$calendar[$date]==='libur':$day->format('w')==='0';
        $schedule=null;foreach($schedules as $s)if($s['effective_from']<=$date)$schedule=$s;
        if($schedule)$result['lateness_configured']=true;
        $daily=['date'=>$date,'present'=>0,'missing'=>0,'excused'=>0,'late'=>0,'holiday'=>$holiday,'has_schedule'=>(bool)$schedule];
        foreach($users as $u){
            $a=$byUser[$u['id']][$date]??null;
            // Inactive accounts remain visible in recorded history. Expectations use employment dates where available.
            $historical=$u;if($date<$now->format('Y-m-d')&&!empty($u['employment_end']))$historical['is_active']=1;
            $expected=!$holiday && attendance_expected($historical,$date);
            if(!$a&&!$expected)continue;
            $status=$a['status']??'';$state='MISSING';$late=null;$source=$a?attendance_source($a):null;
            if(in_array($status,['HADIR','H'],true)){
                $state='PRESENT';$result['present']++;$daily['present']++;$result['sources'][$source]=($result['sources'][$source]??0)+1;
                if($expected && $schedule && !empty($a['jam_masuk'])){
                    $limit=(new DateTimeImmutable($date.' '.$schedule['starts_at']))->modify('+'.(int)$schedule['grace_minutes'].' minutes');
                    $late=max(0,(int)ceil(((new DateTimeImmutable($date.' '.$a['jam_masuk']))->getTimestamp()-$limit->getTimestamp())/60));
                    if($late>0){$result['late']++;$daily['late']++;}
                }elseif($expected){$result['late_unknown']++;}
            }elseif(in_array($status,['IZIN','I','SAKIT','S'],true)){$state='EXCUSED';$result['excused']++;$daily['excused']++;}
            elseif($expected){$result['missing']++;$daily['missing']++;if($date<$now->format('Y-m-d')){$state='ABSENT';$result['absent']++;}}
            else{$state='NOT_REQUIRED';}
            $result['details'][]=['user_id'=>(int)$u['id'],'name'=>$u['nama'],'date'=>$date,'status'=>$status,'state'=>$state,'source'=>$source,'checkin'=>$a['jam_masuk']??null,'late_minutes'=>$late,'expected'=>$expected];
        }
        $result['days'][]=$daily;
    }
    return $result;
}
