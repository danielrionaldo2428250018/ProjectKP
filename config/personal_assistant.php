<?php
require_once __DIR__.'/payroll.php';
require_once __DIR__.'/attendance_queries.php';

function personal_period(string $question,string $from,string $to,DateTimeImmutable $now): array {
    $today=$now->format('Y-m-d');$q=mb_strtolower($question);
    if(preg_match_all('/\b\d{4}-\d{2}-\d{2}\b/u',$q,$matches)){
        if(count($matches[0])>2)throw new InvalidArgumentException('Gunakan satu tanggal atau dua tanggal batas periode.');
        $from=$matches[0][0];$to=$matches[0][1]??$from;
    }elseif(preg_match('/bulan (lalu|kemarin)/u',$q)){
        $from=$now->modify('first day of last month')->format('Y-m-d');$to=$now->modify('last day of last month')->format('Y-m-d');
    }elseif(str_contains($q,'bulan ini')){$from=$now->format('Y-m-01');$to=$today;}
    elseif(str_contains($q,'minggu lalu')){$start=$now->modify('monday this week')->modify('-7 days');$from=$start->format('Y-m-d');$to=$start->modify('+6 days')->format('Y-m-d');}
    elseif(str_contains($q,'minggu ini')){$from=$now->modify('monday this week')->format('Y-m-d');$to=$today;}
    elseif(preg_match('/\b(7|30) hari terakhir\b/u',$q,$m)){$from=$now->modify('-'.((int)$m[1]-1).' days')->format('Y-m-d');$to=$today;}
    elseif(str_contains($q,'kemarin')){$from=$to=$now->modify('-1 day')->format('Y-m-d');}
    elseif(str_contains($q,'hari ini')||preg_match('/\b(sudah|udah|belum) (absen|masuk)\b/u',$q)){$from=$to=$today;}
    elseif(preg_match('/\b(besok|lusa|tahun ini|tahun lalu|bulan depan|minggu depan)\b/u',$q))throw new InvalidArgumentException('Untuk riwayat, pilih tanggal yang sudah terjadi, maksimal 93 hari.');
    if(!valid_date($from)||!valid_date($to)||$from<'2000-01-01'||$from>$to||$to>$today||(new DateTimeImmutable($from))->diff(new DateTimeImmutable($to))->days>92)throw new InvalidArgumentException('Pilih periode hingga hari ini, maksimal 93 hari. Tanggal harus valid.');
    return [$from,$to];
}

function personal_answer(int $uid,string $question,string $from,string $to,?DateTimeImmutable $now=null): array {
    require_features();$now??=new DateTimeImmutable();$q=mb_strtolower(trim($question));
    if($q===''||mb_strlen($q)>500)throw new InvalidArgumentException('Tulis pertanyaan antara 1 dan 500 karakter.');
    $user=row('SELECT id,nama,role,is_active FROM users WHERE id=?',[$uid]);
    if(!$user||!$user['is_active']||$user['role']==='SUPER_ADMIN')throw new InvalidArgumentException('Asisten pribadi hanya tersedia untuk akun peserta yang aktif.');
    $r=['text'=>'','items'=>[],'from'=>null,'to'=>null,'name'=>$user['nama'],'generated_at'=>$now->format('Y-m-d H:i:s'),'total_items'=>0];
    if(preg_match('/\b(hapus|ubah|tambah|insert|update|delete|drop|alter|sql|password|token|api key)\b/u',$q)){
        $r['text']='Saya hanya membaca data dan menjelaskan aturan. Saya tidak mengubah absensi, gaji, atau kredensial. Untuk koreksi catatan, hubungi admin.';return $r;
    }
    if(preg_match('/\b(siapa|karyawan lain|pegawai lain|orang lain|semua karyawan|data tim)\b/u',$q)){
        $r['text']='Asisten Saya hanya menampilkan data akun Anda. Laporan karyawan lain hanya tersedia melalui fitur admin yang berwenang.';return $r;
    }
    if(preg_match('/cara.*(luar toko|gps|foto)|syarat.*(luar toko|foto)|jam.*(luar toko)|luar toko.*(jam|syarat|cara)|\b(gps|kamera)\b/u',$q)){
        $r['text']='Absensi Luar Toko dapat dikirim pukul 07:55:00–08:55:59 WIB menurut waktu server. Isi lokasi GPS, dua foto (selfie dan pekerjaan), serta keterangan. Izinkan lokasi/kamera bila diperlukan dan gunakan HTTPS pada server publik. Foto JPEG/PNG maksimal 5 MB per foto, 12 megapiksel, dan sisi 6000 piksel. Satu kehadiran per hari; scan setelah absensi luar toko dicatat sebagai konflik untuk diperiksa admin.';
        if(!filter_var(setting('OUTSIDE_ENABLED','0'),FILTER_VALIDATE_BOOLEAN))$r['text'].=' Fitur luar toko saat ini belum diaktifkan pada server ini.';
        return $r;
    }
    if(preg_match('/(kartu|scan|mesin).*(gagal|tidak|belum|hilang)|kenapa.*(absen|absensi|scan).*(tidak|belum)|cara.*(kartu|rfid)/u',$q)){
        $r['text']='Pastikan kartu terdaftar pada mesin. Jika scan berhasil tetapi riwayat belum muncul, minta admin memeriksa koneksi mesin, waktu scan, dan pemetaan PIN ke akun Anda di Mesin & kartu. Catatan yang belum dipetakan tidak otomatis menjadi kehadiran. Jangan membuat absensi pengganti sebelum admin memeriksa scan tersebut.';return $r;
    }
    if(preg_match('/cara.*(izin|sakit)|mengajukan.*(izin|sakit)/u',$q)){
        $r['text']='Hubungi admin untuk mencatat izin atau sakit melalui Input manual. Setelah dicatat, periksa Riwayat absensi Anda. Asisten tidak mengajukan atau menyetujui izin.';return $r;
    }
    if(preg_match('/\b(pulang|checkout)\b/u',$q)){
        $r['text']=checkout_enabled()?'Fitur Pulang aktif. Ikuti arahan admin untuk kode scan pulang pada mesin.':'Saat ini hanya Masuk yang digunakan. Anda tidak perlu scan Pulang. Data pulang lama tetap disimpan dan fiturnya dapat diaktifkan oleh administrator bila diperlukan.';return $r;
    }
    if(preg_match('/\b(gaji|estimasi|perhitungan|pendapatan|upah|pembulatan|dibulatkan|tarif|pembagi)\b/u',$q)||preg_match('/minggu.*(hitung|bayar)|libur.*(hitung|bayar)/u',$q)){
        if(preg_match('/cara|rumus|pembulatan|dibulatkan|pembagi|minggu|libur/u',$q)){
            $r['text']='Isi nominal gaji bulanan serta tanggal dan bulan gajian terakhir di Kalkulator Gaji. Tahun dan hari ini ditentukan oleh server. Periode mencakup kedua batas tanggal. Tarif harian = gaji bulanan dibagi hari kalender bulan masing-masing, dibulatkan turun sebelum dijumlahkan. Hari hadir atau libur yang disetujui untuk estimasi dihitung satu kali per tanggal. Hari Minggu tetap masuk pembagi, tetapi tidak otomatis menjadi hari dibayar. Izin/sakit/alpa tidak menambah hari hadir. Nominal hanya disimpan sementara dalam sesi, bukan menjadi payroll resmi.';return $r;
        }
        $pay=payroll_session_result($uid);$r['text']=payroll_explanation($pay);
        if($pay && preg_match('/rincian|tarif|per bulan|tiap bulan/u',$q))foreach($pay['months']as$m)$r['items'][]=$m['month'].': '.rupiah($m['rate']).'/hari × '.$m['counted_days'].' tanggal = '.rupiah($m['subtotal']).' ('.$m['calendar_days'].' hari kalender).';
        $r['total_items']=count($r['items']);return $r;
    }
    if(preg_match('/^(halo|hai|pagi|siang|sore|malam|terima kasih)[!.\s]*$/u',$q)||preg_match('/bisa apa|bisa.*jawab|bantuan|panduan|cara.*(pakai|gunakan)/u',$q)){
        $r['text']='Saya bisa menjelaskan status dan jam masuk, ringkasan kehadiran, tanggal izin/sakit, hari belum tercatat, sumber scan, keterlambatan jika jadwal tersedia, kalender libur, estimasi gaji, serta cara absensi luar toko. Coba “Jam berapa saya masuk hari ini?” atau “Berapa hari saya hadir bulan ini?”.';return $r;
    }
    if(!preg_match('/absen|hadir|masuk|izin|sakit|alpa|alpha|terlambat|keterlambatan|riwayat|ringkasan|rekap|rfid|kartu|sidik|fingerprint|luar toko|libur|hari kerja/u',$q)){
        $r['text']='Pertanyaan ini belum saya pahami. Saya bisa membantu tentang absensi pribadi, hari libur, estimasi gaji, dan penggunaan sistem. Pilih contoh pertanyaan atau tulis topik tersebut dengan lebih jelas.';return $r;
    }
    [$from,$to]=personal_period($q,$from,$to,$now);$r['from']=$from;$r['to']=$to;
    if(preg_match('/libur|hari kerja/u',$q)){
        $calendar=rows('SELECT tanggal,status,keterangan,payroll_paid,payroll_approved_by FROM hari_libur WHERE tanggal BETWEEN ? AND ? ORDER BY tanggal',[$from,$to]);
        $r['text']='Kalender terdaftar pada '.$from.' sampai '.$to.'. Jika tidak ada pengaturan khusus, hari Minggu dianggap libur untuk kewajiban absensi. Libur hanya masuk estimasi gaji bila disetujui untuk estimasi oleh Super Admin.';
        foreach($calendar as$h)$r['items'][]=$h['tanggal'].' — '.($h['status']==='libur'?'Libur':'Hari kerja').($h['keterangan']!==''?': '.$h['keterangan']:'').($h['status']==='libur'&&$h['payroll_paid']&&!empty($h['payroll_approved_by'])?' (disetujui untuk estimasi gaji)':'');
        if(!$calendar)$r['text'].=' Belum ada tanggal khusus yang terdaftar dalam periode ini.';
    }else{
        // User ID always originates from the authenticated account; every personal query is scoped.
        $s=attendance_snapshot($from,$to,null,$now,$uid);$details=$s['details'];$selected=[];
        if(preg_match('/terlambat|keterlambatan/u',$q)){
            $r['text']=$s['lateness_configured']?$s['late'].' kejadian terlambat pada periode ini. '.$s['late_unknown'].' kehadiran wajib belum dapat dihitung karena jadwal/jam tidak lengkap.':'Perhitungan keterlambatan belum aktif pada periode ini karena jadwal masuk belum ditetapkan.';
            $selected=array_filter($details,fn($d)=>($d['late_minutes']??0)>0);
        }elseif(preg_match('/izin|sakit/u',$q)){
            $wantIzin=str_contains($q,'izin');$wantSakit=str_contains($q,'sakit');
            $selected=array_filter($details,fn($d)=>($wantIzin&&in_array($d['status'],['IZIN','I'],true))||($wantSakit&&in_array($d['status'],['SAKIT','S'],true)));
            $r['text']=count($selected).' hari '.($wantIzin&&$wantSakit?'izin/sakit':($wantIzin?'izin':'sakit')).' tercatat pada periode ini.';
        }elseif(preg_match('/belum|tidak hadir|alpa|alpha/u',$q)){
            $selected=array_filter($details,fn($d)=>in_array($d['state'],['MISSING','ABSENT'],true));
            $r['text']=count($selected).' hari wajib belum memiliki kehadiran atau izin/sakit pada periode ini. Tidak adanya catatan bukan penetapan pelanggaran; scan tertunda perlu diperiksa admin.';
        }elseif(preg_match('/rfid|kartu|sidik|fingerprint|luar toko/u',$q)){
            $source=preg_match('/rfid|kartu/u',$q)?'RFID':(preg_match('/sidik|fingerprint/u',$q)?'FINGERPRINT':'LUAR_TOKO');
            $selected=array_filter($details,fn($d)=>$d['state']==='PRESENT'&&$d['source']===$source);
            $r['text']=count($selected).' hari hadir melalui '.source_label($source).' pada periode ini.';
        }elseif(preg_match('/jam|terakhir|sudah|udah/u',$q)){
            $selected=array_values(array_filter($details,fn($d)=>$d['state']==='PRESENT'));
            if(str_contains($q,'terakhir'))$selected=$selected?[end($selected)]:[];
            $r['text']=$selected?'Berikut catatan masuk Anda pada periode yang ditampilkan.':'Belum ada catatan Hadir pada periode ini. Periksa izin/sakit atau hubungi admin jika sudah scan.';
        }else{
            $selected=array_filter($details,fn($d)=>$d['status']!=='');
            $r['text']='Tercatat '.$s['present'].' hari hadir, '.$s['excused'].' hari izin/sakit, dan '.$s['missing'].' hari wajib belum tercatat pada periode ini. Hari tanpa kewajiban absensi tidak dihitung sebagai belum tercatat.';
        }
        foreach($selected as$d){
            $status=match($d['state']){'PRESENT'=>'Hadir','EXCUSED'=>in_array($d['status'],['IZIN','I'],true)?'Izin':'Sakit','MISSING','ABSENT'=>'Belum tercatat',default=>$d['status']?:'Tidak wajib'};
            $line=$d['date'].' — '.$status;
            if($d['state']==='PRESENT')$line.='; masuk '.($d['checkin']?substr($d['checkin'],0,5):'tanpa jam tercatat').'; '.source_label($d['source']);
            if(($d['late_minutes']??0)>0)$line.='; terlambat '.$d['late_minutes'].' menit';
            $r['items'][]=$line;
        }
        if($s['pending_scans']>0)$r['text'].=' Ada '.$s['pending_scans'].' scan yang terkait akun Anda belum diproses.';
    }
    $r['total_items']=count($r['items']);$r['items']=array_slice(array_reverse($r['items']),0,31);return $r;
}
