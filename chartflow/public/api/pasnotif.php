<?php
// Pengaturan notifikasi "Waktunya pas" per akun. GET → status; POST {set:{id|us|kripto: true|false}}.
// Notifikasinya dikirim pas_check.php setelah data harian masuk (ke HP lewat inbox.php dan/atau Telegram).
require __DIR__ . '/lib.php';
$u = session_user();
if (!$u) json_out(['ok' => false, 'msg' => 'Sesi habis. Masuk lagi.'], 401);
$code = $u['code'];
$MK = ['id', 'us', 'kripto'];
$view = function (array $db) use ($code, $MK) {
    $c = $db['codes'][$code] ?? [];
    $on = [];
    foreach ($MK as $m) $on[$m] = !empty($c['pasn'][$m]);
    return ['ok' => true, 'on' => $on, 'linked' => !empty($c['tg']), 'app' => app_active($c)];
};
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $fh = fopen(CF_DB, 'r'); flock($fh, LOCK_SH); $db = json_decode((string)stream_get_contents($fh), true) ?: []; flock($fh, LOCK_UN); fclose($fh);
    json_out($view($db));
}
if (!same_origin()) json_out(['ok' => false, 'msg' => 'Permintaan tidak sah.'], 400);
$set = body()['set'] ?? null;
if (!is_array($set)) json_out(['ok' => false, 'msg' => 'format'], 422);
[$fh, $db] = db_open();
if (!isset($db['codes'][$code])) { db_close($fh); json_out(['ok' => false, 'msg' => 'Akun tidak ditemukan.'], 404); }
foreach ($MK as $m) {
    if (!array_key_exists($m, $set)) continue;
    if ($set[$m]) $db['codes'][$code]['pasn'][$m] = 1; else unset($db['codes'][$code]['pasn'][$m]);
}
if (empty($db['codes'][$code]['pasn'])) unset($db['codes'][$code]['pasn']);
db_save($fh, $db);
json_out($view($db));
