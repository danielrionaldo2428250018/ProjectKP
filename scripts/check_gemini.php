<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../config/app.php';
if(($argv[1]??'')==='--chat-sample'){
    require __DIR__.'/../config/gemini.php';
    $payload=['systemInstruction'=>['parts'=>[['text'=>'Jawab pertanyaan umum dengan singkat dalam bahasa Indonesia.']]],'contents'=>[['role'=>'user','parts'=>[['text'=>'Jelaskan perbedaan Wi-Fi dan internet dalam dua kalimat.']]]],'generationConfig'=>['maxOutputTokens'=>4096,'temperature'=>0.3]];
    gemini_generate($payload);
    echo "Percakapan Gemini berhasil dengan pertanyaan umum. Tidak ada data karyawan dikirim.\n";exit;
}
if(($argv[1]??'')==='--sample'){
    require __DIR__.'/../config/gemini.php';
    $sample=['present'=>2,'excused'=>1,'absent'=>0,'missing'=>0,'sources'=>['RFID'=>2],'late'=>0,'lateness_configured'=>false,'pending_scans'=>0];
    gemini_summary($sample,'summary');
    echo "Ringkasan Gemini berhasil untuk angka sintetis. Tidak ada data karyawan dikirim.\n";exit;
}
$key=(string)setting('GEMINI_API_KEY');
if($key===''||preg_match('/[\r\n]/',$key)){fwrite(STDERR,"API key belum diisi dengan format yang dapat digunakan.\n");exit(1);}
$c=curl_init('https://generativelanguage.googleapis.com/v1beta/models?pageSize=100');
curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_HTTPHEADER=>['x-goog-api-key: '.$key],CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>20,CURLOPT_FOLLOWLOCATION=>false]);
$body=curl_exec($c);$status=curl_getinfo($c,CURLINFO_HTTP_CODE);$code=curl_errno($c);curl_close($c);
if($status!==200){fwrite(STDERR,"Pemeriksaan Gemini gagal: HTTP $status, kode koneksi $code. Tidak ada data absensi dikirim.\n");exit(1);}
$json=json_decode($body,true);$models=[];
foreach($json['models']??[] as $m)if(in_array('generateContent',$m['supportedGenerationMethods']??[],true))$models[]=preg_replace('~^models/~','',$m['name']);
echo "Kunci diterima oleh API daftar model. Tidak ada data absensi dikirim.\nModel untuk GEMINI_MODEL:\n".implode("\n",$models)."\n";
