<?php
// Kotak masuk notifikasi untuk APK ChartFlow 2.4+ (dibaca tiap ±15 menit oleh pemeriksa latar belakang aplikasi).
// GET ?after=<n>  → notifikasi dengan nomor > n. Pemanggilan dari aplikasi (header X-ChartFlow-App) menandai akun
// "punya aplikasi aktif", sehingga alarm & peringatan portofolio ikut masuk ke sini walau Telegram belum terhubung.
// GET ?off=1 dari aplikasi → notifikasi HP dimatikan pengguna: berhenti mengisi kotak masuk.
// APK 2.6: header X-ChartFlow-FCM berisi token Firebase perangkat → notifikasi baru juga dikirim instan (api/fcm.php).
require __DIR__ . '/lib.php';
require __DIR__ . '/fcm.php';
$u = session_user();
if (!$u) json_out(['ok' => false, 'msg' => 'Sesi habis. Masuk lagi.'], 401);
$code = $u['code'];
$after = max(0, (int)($_GET['after'] ?? 0));
$isApp = !empty($_SERVER['HTTP_X_CHARTFLOW_APP']);
$out = function (array $db) use ($code, $after) {
    $items = array_values(array_filter($db['inbox'][$code] ?? [], function ($x) use ($after) { return $x['n'] > $after; }));
    return ['ok' => true, 'push' => fcm_ready(), 'last' => (int)($db['inboxSeq'][$code] ?? 0), 'items' => $items, 'on' => app_active($db['codes'][$code] ?? [])];
};
if ($isApp) {
    $tok = trim((string)($_SERVER['HTTP_X_CHARTFLOW_FCM'] ?? ''));
    [$fh, $db] = db_open();
    if (!empty($_GET['off'])) {
        unset($db['codes'][$code]['app']);
        if ($tok !== '') unset($db['codes'][$code]['fcm'][$tok]);
        if (empty($db['codes'][$code]['fcm'])) unset($db['codes'][$code]['fcm']);
    } else {
        $ch = $tok !== '' && fcm_register($db, $code, $tok);
        if (($db['codes'][$code]['app'] ?? 0) < now() - 3600) { $db['codes'][$code]['app'] = now(); $ch = true; }   // tulis paling sering sejam sekali
        if (!$ch) { db_close($fh); json_out($out($db)); }
    }
    db_save($fh, $db);
    json_out($out($db));
}
$fh = fopen(CF_DB, 'r'); flock($fh, LOCK_SH); $db = json_decode((string)stream_get_contents($fh), true) ?: []; flock($fh, LOCK_UN); fclose($fh);
json_out($out($db));
