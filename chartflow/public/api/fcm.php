<?php
// APK 2.6: notifikasi instan lewat Firebase Cloud Messaging (FCM HTTP v1).
// Kunci akun layanan ada di _data/fcm.json (ditulis saat deploy dari secret FCM_SERVICE_ACCOUNT, tidak di repo).
// Isi notifikasi ikut dalam pesan data; aplikasi menampilkannya bila nomornya lebih baru dari catatan HP.
// Pemeriksaan kotak masuk tiap ±15 menit tetap berjalan sebagai cadangan.
declare(strict_types=1);

const CF_FCM_SA = __DIR__ . '/../_data/fcm.json';
const CF_FCM_AT = __DIR__ . '/../_data/fcm_at.json';
const CF_FCM_MAX = 5;   // token (perangkat) per akun

function fcm_ready(): bool { return is_file(CF_FCM_SA); }

function fcm_b64(string $s): string { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }

/** Token akses OAuth2 (berlaku 1 jam, disimpan sementara di _data/fcm_at.json). */
function fcm_access(bool $fresh = false): ?array {
    $sa = json_decode((string)@file_get_contents(CF_FCM_SA), true);
    if (!is_array($sa) || empty($sa['private_key']) || empty($sa['client_email']) || empty($sa['project_id'])) return null;
    if (!$fresh) {
        $c = json_decode((string)@file_get_contents(CF_FCM_AT), true);
        if (is_array($c) && ($c['exp'] ?? 0) > now() + 120 && !empty($c['t'])) return [$c['t'], $sa['project_id']];
    }
    $t = now();
    $uri = $sa['token_uri'] ?? 'https://oauth2.googleapis.com/token';
    $head = fcm_b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
    $body = fcm_b64(json_encode(['iss' => $sa['client_email'], 'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
        'aud' => $uri, 'iat' => $t, 'exp' => $t + 3600]));
    $key = openssl_pkey_get_private($sa['private_key']);
    if (!$key || !openssl_sign("$head.$body", $sig, $key, OPENSSL_ALGO_SHA256)) return null;
    $ch = curl_init($uri);
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15,
        CURLOPT_POSTFIELDS => http_build_query(['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => "$head.$body." . fcm_b64($sig)])]);
    $r = json_decode((string)curl_exec($ch), true);
    curl_close($ch);
    if (empty($r['access_token'])) return null;
    @file_put_contents(CF_FCM_AT, json_encode(['t' => $r['access_token'], 'exp' => $t + (int)($r['expires_in'] ?? 3600)]), LOCK_EX);
    return [$r['access_token'], $sa['project_id']];
}

/** Kirim satu pesan data. Hasil: 'ok' | 'dead' (token tidak berlaku lagi) | 'auth' | 'err'. */
function fcm_post($ch, string $at, string $proj, string $token, array $data): string {
    $msg = ['message' => ['token' => $token, 'data' => array_map('strval', $data),
        'android' => ['priority' => 'HIGH', 'ttl' => '86400s']]];
    curl_setopt_array($ch, [CURLOPT_URL => (defined('CF_FCM_URL') ? CF_FCM_URL : 'https://fcm.googleapis.com') . "/v1/projects/$proj/messages:send", CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $at, 'Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode($msg, JSON_UNESCAPED_UNICODE)]);
    $r = (string)curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if ($code === 200) return 'ok';
    if ($code === 401) return 'auth';
    if ($code === 404 || strpos($r, 'UNREGISTERED') !== false || ($code === 400 && strpos($r, 'registration token') !== false)) return 'dead';
    return 'err';
}

/** $q: daftar [kode, item kotak masuk] dari inbox_add. Dipanggil db_save setelah db.json ditulis & dibuka kuncinya. */
function fcm_send_queue(array $db, array $q): void {
    if (!fcm_ready() || !function_exists('curl_init') || !function_exists('openssl_sign')) return;
    $acc = fcm_access();
    if (!$acc) return;
    [$at, $proj] = $acc;
    $ch = curl_init();
    $dead = [];
    foreach ($q as [$code, $it]) {
        $c = $db['codes'][$code] ?? null;
        if (!$c || !app_active($c)) continue;   // notifikasi HP dimatikan / aplikasi lama tidak dipakai
        foreach (array_keys($c['fcm'] ?? []) as $tok) {
            $data = ['n' => $it['n'], 'at' => $it['at'], 'k' => $it['k'], 'title' => $it['title'], 'text' => $it['text'], 'url' => $it['url']];
            $r = fcm_post($ch, $at, $proj, (string)$tok, $data);
            if ($r === 'auth') {   // token akses kedaluwarsa lebih cepat: minta baru sekali
                $acc = fcm_access(true);
                if (!$acc) { curl_close($ch); return; }
                [$at, $proj] = $acc;
                $r = fcm_post($ch, $at, $proj, (string)$tok, $data);
            }
            if ($r === 'dead') $dead[$code][] = (string)$tok;
        }
    }
    curl_close($ch);
    if ($dead) {   // token yang sudah tidak berlaku (aplikasi dihapus) dibuang
        [$fh, $d2] = db_open();
        foreach ($dead as $code => $toks) foreach ($toks as $tok) unset($d2['codes'][$code]['fcm'][$tok]);
        db_save($fh, $d2);
    }
}

/** Catat token perangkat untuk akun $code (pindahkan dari akun lain bila HP berganti akun). True bila db berubah. */
function fcm_register(array &$db, string $code, string $tok): bool {
    if (!preg_match('/^[A-Za-z0-9:_\-]{20,400}$/', $tok)) return false;
    if (isset($db['codes'][$code]['fcm'][$tok]) && $db['codes'][$code]['fcm'][$tok] > now() - 86400) return false;
    foreach ($db['codes'] as $k => $c) if ($k !== $code && isset($c['fcm'][$tok])) unset($db['codes'][$k]['fcm'][$tok]);
    $m = $db['codes'][$code]['fcm'] ?? [];
    $m[$tok] = now();
    arsort($m);
    $db['codes'][$code]['fcm'] = array_slice($m, 0, CF_FCM_MAX, true);
    return true;
}
