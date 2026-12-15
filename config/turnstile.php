<?php
declare(strict_types=1);
require_once __DIR__.'/app.php';

function turnstile_enabled(): bool {
    return filter_var(setting('TURNSTILE_ENABLED','0'), FILTER_VALIDATE_BOOLEAN);
}

function turnstile_hostname(): string {
    return strtolower(trim((string)setting('TURNSTILE_HOSTNAME','')));
}

function turnstile_ready(): bool {
    $site=trim((string)setting('TURNSTILE_SITE_KEY',''));
    $secret=trim((string)setting('TURNSTILE_SECRET_KEY',''));
    $host=turnstile_hostname();
    // Public testing keys always pass/fail by design; never accept them as protection.
    return extension_loaded('curl') && $site!=='' && $secret!==''
        && !preg_match('/^[123]x/', $site) && !preg_match('/^[123]x/', $secret)
        && $host!=='' && filter_var($host,FILTER_VALIDATE_DOMAIN,FILTER_FLAG_HOSTNAME)!==false;
}

function turnstile_context(): string {
    return hash('sha256',csrf_token());
}

function turnstile_response_valid(array $result, string $hostname, string $context): bool {
    return ($result['success']??false)===true
        && is_string($result['hostname']??null)
        && strtolower($result['hostname'])===$hostname
        && ($result['action']??null)==='login'
        && is_string($result['cdata']??null)
        && hash_equals($context,$result['cdata']);
}

function turnstile_verify(mixed $token): bool {
    if(!turnstile_ready() || !is_string($token) || trim($token)==='' || strlen($token)>2048) return false;
    $body='';
    $curl=curl_init('https://challenges.cloudflare.com/turnstile/v0/siteverify');
    if($curl===false)return false;
    curl_setopt_array($curl,[
        CURLOPT_POST=>true,
        CURLOPT_POSTFIELDS=>http_build_query(['secret'=>trim((string)setting('TURNSTILE_SECRET_KEY')),'response'=>$token]),
        CURLOPT_HTTPHEADER=>['Content-Type: application/x-www-form-urlencoded'],
        CURLOPT_CONNECTTIMEOUT=>3, CURLOPT_TIMEOUT=>10,
        CURLOPT_FOLLOWLOCATION=>false, CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,
        CURLOPT_SSL_VERIFYPEER=>true, CURLOPT_SSL_VERIFYHOST=>2,
        CURLOPT_WRITEFUNCTION=>static function($handle,string $chunk)use(&$body):int{
            if(strlen($body)+strlen($chunk)>16384)return 0;
            $body.=$chunk;return strlen($chunk);
        },
    ]);
    $ok=curl_exec($curl);$status=curl_getinfo($curl,CURLINFO_HTTP_CODE);curl_close($curl);
    // No fail-open on timeout, invalid JSON, provider error, or missing configuration.
    // Tokens and keys are intentionally never logged.
    if($ok===false || $status!==200)return false;
    $result=json_decode($body,true);
    return is_array($result) && turnstile_response_valid($result,turnstile_hostname(),turnstile_context());
}
