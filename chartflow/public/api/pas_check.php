<?php
// Dipanggil GitHub Actions setelah data dikirim: baca _appfiles/<pasar>/data/pas.json (dibuat scripts/pas_json.py
// dengan kode halaman yang sama), cari saham/koin yang BARU masuk daftar "Waktunya pas" dibanding pemeriksaan
// sebelumnya, lalu kabari akun yang menyalakan notifikasinya (pasnotif.php) lewat HP (inbox.php) dan/atau Telegram.
// Satu kali per tanggal data per pasar; saham yang sama tidak dikirim ulang selama masih di daftar.
require __DIR__ . '/lib.php';
if (!hash_equals(CF_HOOK_SECRET, (string)($_POST['k'] ?? ''))) { http_response_code(403); exit; }
$m = (string)($_POST['m'] ?? '');
if (!in_array($m, ['id', 'us', 'kripto'], true)) json_out(['ok' => false, 'msg' => 'pasar'], 400);
$f = realpath(__DIR__ . '/../_appfiles/' . $m . '/data/pas.json');
$P = $f ? json_decode((string)@file_get_contents($f), true) : null;
if (!$P || !isset($P['date'], $P['now']) || !is_array($P['now'])) json_out(['ok' => false, 'msg' => 'pas.json belum ada'], 404);
$day = (string)$P['date'];

[$fh, $db] = db_open();
$st = $db['pasSt'][$m] ?? null;
if ($st && ($st['d'] ?? '') === $day) { db_close($fh); json_out(['ok' => true, 'm' => $m, 'date' => $day, 'skip' => 'sudah diperiksa']); }
$prev = array_flip($st['t'] ?? []);
$now = array_values(array_filter($P['now'], function ($x) { return isset($x['t']) && preg_match('/^[A-Z0-9.\-]{1,12}$/', (string)$x['t']); }));
$new = array_values(array_filter($now, function ($x) use ($prev) { return !isset($prev[$x['t']]); }));
$db['pasSt'][$m] = ['d' => $day, 't' => array_map(function ($x) { return $x['t']; }, $now), 'at' => now()];
if (!$new) { db_save($fh, $db); json_out(['ok' => true, 'm' => $m, 'date' => $day, 'now' => count($now), 'new' => 0]); }

$KR = $m === 'kripto';
$MK = ['id' => 'BEI', 'us' => 'AS', 'kripto' => 'Kripto'][$m];
$unit = $KR ? 'koin' : 'saham';
$fmt = function ($v) use ($m, $KR) {
    if ($v === null || $v === '') return '–';
    $v = (float)$v;
    if (!$KR) return money_fmt($v, $m);
    $d = $v >= 1000 ? 0 : ($v >= 10 ? 2 : ($v >= 1 ? 3 : 6));
    return 'Rp' . rtrim(rtrim(number_format($v, $d, ',', '.'), '0'), ',');
};
$line = function (array $x, bool $html) use ($fmt, $KR) {
    $t = $html ? '<b>' . h($x['t']) . '</b>' : $x['t'];
    if ($KR) {
        $why = ($x['k'] ?? '') === 'btc' ? 'di atas rata-rata 200 hari' : 'Momentum 90 hari' . (isset($x['r']) ? ' #' . (int)$x['r'] : '') . (isset($x['x']) ? ', batas jual ' . $fmt($x['x']) : '');
        return $t . ' ' . $fmt($x['p'] ?? null) . ' · ' . $why;
    }
    $met = implode(', ', array_map('strval', array_slice($x['m'] ?? [], 0, 2)));
    return $t . ' ' . $fmt($x['p'] ?? null) . ' · batas rugi ' . $fmt($x['s'] ?? null) . (!empty($x['g']) ? ', target ' . $fmt($x['g']) : '') . ($met !== '' ? ' (' . $met . ')' : '');
};
$MAX = 8;
$sent = 0; $app = 0; $users = 0;
foreach ($db['codes'] as $code => $c) {
    if (empty($c['pasn'][$m]) || ($c['status'] ?? '') !== 'active' || ($c['exp'] ?? 0) < now()) continue;
    $toApp = app_active($c); $toTg = tg_on($c, 'pas');
    if (!$toApp && !$toTg) continue;
    // metode yang dimatikan pengguna di bot (🔔 Notifikasi → Metode); kripto hanya satu metode
    $mine = $KR ? $new : array_values(array_filter($new, function ($x) use ($c) { return method_on($c, (array)($x['m'] ?? [])); }));
    if (!$mine) continue;
    $users++;
    $own = is_owner($c);
    $label = $own ? 'waktunya pas' : ($KR ? 'memenuhi syarat' : 'di area beli');
    $title = '🟢 ' . count($mine) . ' ' . $unit . ' baru ' . $label . ' (' . $MK . ')';
    $more = count($mine) > $MAX ? count($mine) - $MAX : 0;
    $note = ($own ? 'Hitungan otomatis, bukan nasihat keuangan pribadi.' : 'Informasi edukasi dari aturan metode, bukan ajakan membeli atau menjual.')
        . ($KR ? ' Kripto berisiko sangat tinggi.' : '') . ' Harga penutupan ' . $day . '.';
    if ($toApp) {
        $txt = implode("\n", array_map(function ($x) use ($line) { return $line($x, false); }, array_slice($mine, 0, $MAX)))
            . ($more ? "\n+" . $more . ' lainnya' : '') . "\n" . $note;
        inbox_add($db, $code, 'pas', $title, $txt, '/app/' . $m . '/#pas');
        $app++;
    }
    if ($toTg) {
        $r = tg('sendMessage', ['chat_id' => $c['tg'], 'parse_mode' => 'HTML', 'disable_web_page_preview' => true,
            'text' => '<b>' . h($title) . "</b>\n\n" . implode("\n", array_map(function ($x) use ($line) { return $line($x, true); }, array_slice($mine, 0, $MAX)))
                . ($more ? "\n+" . $more . ' lainnya' : '') . "\n\nDaftar lengkap: https://chartflow.my.id/app/" . $m . "/#pas\n<i>" . h($note) . ' Matikan di Pengaturan ChartFlow.</i>']);
        if (!empty($r['ok'])) $sent++;
        elseif (($r['error_code'] ?? 0) === 403) unset($db['codes'][$code]['tg']);   // bot diblokir pengguna
    }
}
db_save($fh, $db);
json_out(['ok' => true, 'm' => $m, 'date' => $day, 'now' => count($now), 'new' => count($new), 'users' => $users, 'app' => $app, 'tg' => $sent]);
