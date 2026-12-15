<?php
require_once __DIR__.'/app.php';
function gemini_summary(array $statistics,string $intent): string {
    $key=(string)setting('GEMINI_API_KEY');$model=(string)setting('GEMINI_MODEL');
    if($key===''||preg_match('/[\r\n]/',$key)||!preg_match('/^[a-zA-Z0-9.-]{1,100}$/D',$model))throw new RuntimeException('Konfigurasi Gemini belum lengkap.');
    // Leave room for reasoning and the final text; the requested summary stays at 120 words.
    $instruction='Jelaskan statistik absensi dalam bahasa Indonesia sehari-hari, maksimal 120 kata, berupa paragraf teks biasa tanpa Markdown. Gunakan hanya angka JSON yang tersedia. scope=employee berarti satu karyawan yang dipilih; scope=all berarti gabungan karyawan dan satuannya catatan karyawan per hari, bukan jumlah orang unik. Jangan menyebut nama atau menebak identitas. Jangan menyalin nama field Inggris. present=hadir, excused=izin/sakit, late=kejadian terlambat, late_unknown=kehadiran yang keterlambatannya belum dapat dinilai, absent=tidak hadir pada hari kerja yang sudah selesai, missing=catatan belum hadir termasuk hari berjalan. absent merupakan bagian dari missing, jangan dijumlahkan. pending_scans=scan belum diproses sesuai cakupan laporan. Jangan menghitung ulang angka, menebak data hilang, membuat keputusan disipliner, atau memberi perintah perubahan. Jika lateness_configured=false, katakan keterlambatan belum dihitung.';
    $body=['systemInstruction'=>['parts'=>[['text'=>$instruction]]],'contents'=>[['role'=>'user','parts'=>[['text'=>json_encode(['report'=>$intent,'statistics'=>$statistics],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]]]],'generationConfig'=>['maxOutputTokens'=>4096,'temperature'=>0.2]];
    return gemini_generate($body);
}

function gemini_available(): bool {
    return filter_var(setting('GEMINI_ENABLED','0'),FILTER_VALIDATE_BOOLEAN)
        && trim((string)setting('GEMINI_API_KEY'))!==''
        && (bool)preg_match('/^[a-zA-Z0-9.-]{1,100}$/D',(string)setting('GEMINI_MODEL'))
        && extension_loaded('curl');
}

function gemini_extract_text(array $json): string {
    $candidate=$json['candidates'][0]??[];
    if(!empty($json['promptFeedback']['blockReason']))
        throw new RuntimeException('Jawaban AI ditolak oleh penyedia (PROMPT_BLOCKED).');
    if(($candidate['finishReason']??'')!=='STOP') {
        // Only known status labels leave the parser; never echo model output or raw responses.
        $reason=$candidate['finishReason']??'NO_FINISH_REASON';
        $safe=in_array($reason,['MAX_TOKENS','SAFETY','RECITATION','LANGUAGE','OTHER','BLOCKLIST','PROHIBITED_CONTENT','SPII','MALFORMED_FUNCTION_CALL','UNEXPECTED_TOOL_CALL','IMAGE_SAFETY','CONTINUATION','NO_FINISH_REASON'],true)?$reason:'UNKNOWN';
        throw new RuntimeException('Jawaban AI tidak lengkap atau tidak tersedia (finishReason='.$safe.').');
    }
    $answer='';
    foreach($candidate['content']['parts']??[] as $part)
        if(isset($part['text'])&&is_string($part['text'])&&empty($part['thought']))$answer.=$part['text'];
    if(trim($answer)==='')throw new RuntimeException('AI tidak menghasilkan jawaban.');
    return mb_substr(trim($answer),0,12000);
}

function gemini_generate(array $body): string {
    $key=(string)setting('GEMINI_API_KEY');$model=(string)setting('GEMINI_MODEL');
    if(!extension_loaded('curl')||$key===''||preg_match('/[\r\n]/',$key)||!preg_match('/^[a-zA-Z0-9.-]{1,100}$/D',$model))throw new RuntimeException('Konfigurasi Gemini belum lengkap.');
    $ch=curl_init('https://generativelanguage.googleapis.com/v1beta/models/'.$model.':generateContent');$response='';
    curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode($body,JSON_THROW_ON_ERROR),CURLOPT_HTTPHEADER=>['Content-Type: application/json','x-goog-api-key: '.$key],CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>20,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_WRITEFUNCTION=>static function($handle,$chunk)use(&$response){if(strlen($response)+strlen($chunk)>262144)return 0;$response.=$chunk;return strlen($chunk);}]);
    $ok=curl_exec($ch);$status=curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);
    if($ok===false||$status!==200)throw new RuntimeException('Ringkasan AI tidak tersedia (HTTP '.(int)$status.').');
    return gemini_extract_text(json_decode($response,true,32,JSON_THROW_ON_ERROR));
}
