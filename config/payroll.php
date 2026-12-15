<?php
require_once __DIR__.'/attendance_policy.php';
function payroll_amount(string $input): int {
    $input=trim(preg_replace('/^Rp\.?\s*/i','',trim($input)));
    if(!preg_match('/^(?:[1-9][0-9]{0,11}|[1-9][0-9]{0,2}(?:\.[0-9]{3}){1,3})$/D',$input))throw new InvalidArgumentException('Isi gaji dalam rupiah bulat, misalnya 3000000 atau 3.000.000, maksimal 999.999.999.999.');
    return (int)str_replace('.','',$input);
}
function latest_payday(int $day,int $month,DateTimeImmutable $now): string {
    if(!checkdate($month,$day,2000))throw new InvalidArgumentException('Tanggal gajian tidak valid untuk bulan tersebut.');
    $today=$now->format('Y-m-d');$year=(int)$now->format('Y');
    // Eight years covers the Gregorian leap-year gap around non-leap centuries.
    for($candidate=$year;$candidate>=$year-8;$candidate--){
        if(!checkdate($month,$day,$candidate))continue;
        $date=sprintf('%04d-%02d-%02d',$candidate,$month,$day);
        if($date<=$today)return $date;
    }
    throw new InvalidArgumentException('Tanggal gajian terakhir tidak dapat ditentukan.');
}
function payroll_calculation(int $salary,string $from,string $to,array $attendance,array $holidays,array $employment=[]): array {
    if($salary<=0||!valid_date($from)||!valid_date($to)||$from>$to||(new DateTimeImmutable($from))->diff(new DateTimeImmutable($to))->days>3000)throw new InvalidArgumentException('Periode perhitungan tidak valid.');
    $present=[];$paid=[];
    foreach($attendance as$a)if(in_array($a['status'],['HADIR','H'],true))$present[$a['tanggal']]=true;
    foreach($holidays as$h)if($h['status']==='libur'&&(int)($h['payroll_paid']??0)===1&&!empty($h['payroll_approved_by']))$paid[$h['tanggal']]=true;
    $r=['salary'=>$salary,'from'=>$from,'to'=>$to,'attendance_days'=>0,'holiday_days'=>0,'overlap_days'=>0,'counted_days'=>0,'total'=>0,'months'=>[]];
    for($date=new DateTimeImmutable($from);$date->format('Y-m-d')<=$to;$date=$date->modify('+1 day')){
        $day=$date->format('Y-m-d');$month=$date->format('Y-m');$calendar=(int)$date->format('t');
        $r['months'][$month]??=['month'=>$month,'calendar_days'=>$calendar,'rate'=>intdiv($salary,$calendar),'counted_days'=>0,'subtotal'=>0];
        if((!empty($employment['employment_start'])&&$day<$employment['employment_start'])||(!empty($employment['employment_end'])&&$day>$employment['employment_end']))continue;
        $a=isset($present[$day]);$h=isset($paid[$day]);
        if($a)$r['attendance_days']++;if($h)$r['holiday_days']++;if($a&&$h)$r['overlap_days']++;
        if(!$a&&!$h)continue;
        $r['counted_days']++;$r['months'][$month]['counted_days']++;
        $r['months'][$month]['subtotal']+=$r['months'][$month]['rate'];
        $r['total']+=$r['months'][$month]['rate'];
    }
    $r['months']=array_values($r['months']);return $r;
}
function payroll_estimate(int $uid,string $salary,int $day,int $month,?DateTimeImmutable $now=null): array {
    require_features();$now??=new DateTimeImmutable();$today=$now->format('Y-m-d');
    $amount=payroll_amount($salary);$from=latest_payday($day,$month,$now);
    $user=row('SELECT id,role,is_active,employment_start,employment_end FROM users WHERE id=?',[$uid]);
    if(!$user||$user['role']==='SUPER_ADMIN'||!$user['is_active'])throw new InvalidArgumentException('Kalkulator tersedia untuk akun peserta absensi yang aktif.');
    // Identity comes only from the authenticated session, never a form user_id.
    $attendance=rows('SELECT tanggal,status FROM absensi WHERE user_id=? AND tanggal BETWEEN ? AND ?',[$uid,$from,$today]);
    $holidays=rows('SELECT tanggal,status,payroll_paid,payroll_approved_by FROM hari_libur WHERE tanggal BETWEEN ? AND ? AND payroll_paid=1',[$from,$today]);
    return payroll_calculation($amount,$from,$today,$attendance,$holidays,$user)+['user_id'=>$uid,'generated_at'=>$now->format('Y-m-d H:i:s'),'expires_at'=>$now->getTimestamp()+1800];
}
function payroll_session_result(int $uid): ?array {
    $r=$_SESSION['payroll_estimate']??null;
    if(!is_array($r)||(int)($r['user_id']??0)!==$uid||(int)($r['expires_at']??0)<time()||($r['to']??'')!==date('Y-m-d')){unset($_SESSION['payroll_estimate']);return null;}
    return $r;
}
function rupiah(int $amount): string {return 'Rp'.number_format($amount,0,',','.');}
function payroll_explanation(?array $r): string {
    if(!$r)return 'Buka Kalkulator Gaji dan isi nominal serta tanggal gajian terlebih dahulu. Hasil tersedia dalam sesi ini selama 30 menit atau sampai pergantian hari.';
    return 'Berdasarkan perhitungan backend pada '.$r['generated_at'].', estimasi Anda untuk '.$r['from'].' sampai '.$r['to'].' adalah '.rupiah($r['total']).'. Terdapat '.$r['attendance_days'].' hari hadir dan '.$r['holiday_days'].' hari libur yang disetujui, dengan '.$r['overlap_days'].' tanggal beririsan. Total '.$r['counted_days'].' tanggal dihitung sekali. Tarif tiap hari adalah gaji bulanan dibagi jumlah hari kalender bulannya, dibulatkan turun. Ini estimasi pribadi, bukan payroll resmi. Hitung ulang untuk mengambil data terbaru.';
}
