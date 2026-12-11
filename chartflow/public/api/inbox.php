<?php
// Kotak masuk notifikasi untuk APK ChartFlow 2.4+ (dibaca tiap ±15 menit oleh pemeriksa latar belakang aplikasi).
// GET ?after=<n>  → notifikasi dengan nomor > n. Pemanggilan dari aplikasi (header X-ChartFlow-App) menandai akun
// "punya aplikasi aktif", sehingga alarm & peringatan portofolio ikut masuk ke sini walau Telegram belum terhubung.
// GET ?off=1 dari aplikasi → notifikasi HP dimatikan pengguna: berhenti mengisi kotak masuk.
require __DIR__ . '/lib.php';
$u = session_user();
if (!$u) json_out(['ok' => false, 'msg' => 'Sesi habis. Masuk lagi.'], 401);
$code = $u['code'];
$after = max(0, (int)($_GET['after'] ?? 0));
$isApp = !empty($_SERVER['HTTP_X_CHARTFLOW_APP']);
$out = function (array $db) use ($code, $after) {
    $items = array_values(array_filter($db['inbox'][$code] ?? [], function ($x) use ($after) { return $x['n'] > $after; }));
    return ['ok' => true, 'last' => (int)($db['inboxSeq'][$code] ?? 0), 'items' => $items, 'on' => app_active($db['codes'][$code] ?? [])];
};
if ($isApp) {
    [$fh, $db] = db_open();
    if (!empty($_GET['off'])) unset($db['codes'][$code]['app']);
    elseif (($db['codes'][$code]['app'] ?? 0) < now() - 3600) $db['codes'][$code]['app'] = now();   // tulis paling sering sejam sekali
    else { db_close($fh); json_out($out($db)); }
    db_save($fh, $db);
    json_out($out($db));
}
$fh = fopen(CF_DB, 'r'); flock($fh, LOCK_SH); $db = json_decode((string)stream_get_contents($fh), true) ?: []; flock($fh, LOCK_UN); fclose($fh);
json_out($out($db));
