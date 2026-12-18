<?php
use App\Lib\ClientInfo;
use Carbon\Carbon;
// use App\Models\AuditTrail;


// function getRealIP()
// {
//     $ip = $_SERVER["REMOTE_ADDR"];
//     //Deep detect ip
//     if (filter_var(@$_SERVER['HTTP_FORWARDED'], FILTER_VALIDATE_IP)) {
//         $ip = $_SERVER['HTTP_FORWARDED'];
//     }
//     if (filter_var(@$_SERVER['HTTP_FORWARDED_FOR'], FILTER_VALIDATE_IP)) {
//         $ip = $_SERVER['HTTP_FORWARDED_FOR'];
//     }
//     if (filter_var(@$_SERVER['HTTP_X_FORWARDED_FOR'], FILTER_VALIDATE_IP)) {
//         $ip = $_SERVER['HTTP_X_FORWARDED_FOR'];
//     }
//     if (filter_var(@$_SERVER['HTTP_CLIENT_IP'], FILTER_VALIDATE_IP)) {
//         $ip = $_SERVER['HTTP_CLIENT_IP'];
//     }
//     if (filter_var(@$_SERVER['HTTP_X_REAL_IP'], FILTER_VALIDATE_IP)) {
//         $ip = $_SERVER['HTTP_X_REAL_IP'];
//     }
//     if (filter_var(@$_SERVER['HTTP_CF_CONNECTING_IP'], FILTER_VALIDATE_IP)) {
//         $ip = $_SERVER['HTTP_CF_CONNECTING_IP'];
//     }
//     if ($ip == '::1') {
//         $ip = '127.0.0.1';
//     }

//     return $ip;
// }

function getIpInfo()
{
    $ipInfo = ClientInfo::ipInfo();
    return $ipInfo;
}


function osBrowser()
{
    $osBrowser = ClientInfo::osBrowser();
    return $osBrowser;
}

// function auditTrail($action,$status,$user=null)
// {
     
//     $audit = new auditTrail();
//     $audit->user = auth()->user()->name ?? auth()->guard('admin')->user()->name ?? $user;
//     $audit->action = $action;
//     $audit->ip_address = getRealIP();
//     $audit->ip_info = json_encode(getIpInfo());
//     $audit->os_browser = json_encode(osBrowser());
//     $audit->status = $status;
//     $audit->save();

    
// }

// if (!function_exists('auditTrail')) {
//     function auditTrail(string $action, string $status = 'success', ?string $name = null): void
//     {
//         \App\Support\Audit::log($action, $status, null, $name ? ['name' => $name] : []);
//     }
// }

function getRealIP()
{
    $valid = fn ($v) => ($v && filter_var(trim($v), FILTER_VALIDATE_IP)) ? trim($v) : null;

    // 1. Set by the CDN in front of Render. A visitor cannot forge these.
    foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_TRUE_CLIENT_IP'] as $header) {
        if ($ip = $valid($_SERVER[$header] ?? null)) return $ip;
    }

    // 2. X-Forwarded-For is a list ("client, proxy1, proxy2"): take the first public address
    if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        foreach (explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']) as $candidate) {
            $ip = trim($candidate);
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return $ip;
            }
        }
    }

    // 3. Last resort
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    return $ip === '::1' ? '127.0.0.1' : $ip;
}

function auditTrail($action, $status = 'success', $user = null)
{
    \App\Support\Audit::log((string) $action, (string) $status, null, $user ? ['name' => $user] : []);
}