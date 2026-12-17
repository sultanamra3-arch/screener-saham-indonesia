<?php
// Dipanggil GitHub Actions: ringkasan watchlist harian lewat Telegram (per pasar, sekali per tanggal data)
// dan pengingat kode akses yang habis ≤3 hari (sekali per hari). POST k=<hook>&m=id|us|kripto
require __DIR__ . '/lib.php';
require __DIR__ . '/screen_bot.php';
require __DIR__ . '/admin_bot.php';
if (!hash_equals(CF_HOOK_SECRET, (string)($_POST['k'] ?? ''))) { http_response_code(403); exit; }
if (($_POST['m'] ?? '') === 'hscrem') {   // 📋 pengingat bulanan untuk pengelola: hanya bila pemeriksaan otomatis tidak jalan
    $mt = ext_hsc_meta();
    if (($mt['checked'] ?? 0) > now() - 10 * 86400) json_out(['ok' => true, 'hscrem' => 'otomatis berjalan, pengingat dilewati']);
    $v = ext_hsc_view('⏰ <b>Waktunya cek daftar HSC bulan ini.</b> BEI biasanya mengumumkan evaluasi HSC di awal bulan.');
    tg('sendMessage', ['chat_id' => CF_CHAT_ID, 'parse_mode' => 'HTML', 'disable_web_page_preview' => true, 'text' => $v[0], 'reply_markup' => ['inline_keyboard' => $v[1]]]);
    json_out(['ok' => true, 'hscrem' => 1]);
}
if (($_POST['m'] ?? '') === 'weekly') {   // 📊 laporan mingguan: sekali per minggu (ISO)
    [$fh, $db] = db_open(); $wk = (new DateTime('now', new DateTimeZone('Asia/Jakarta')))->format('o-W');
    if (($db['weekly'] ?? '') === $wk) { db_close($fh); json_out(['ok' => true, 'weekly' => 'sudah dikirim ' . $wk]); }
    $db['weekly'] = $wk; $n = ext_weekly($db); db_save($fh, $db);
    json_out(['ok' => true, 'weekly' => $n]);
}
$m = ['id' => 'id', 'us' => 'us', 'kripto' => 'kr', 'kr' => 'kr'][(string)($_POST['m'] ?? '')] ?? 'id';
$d = scr_data($m);
$out = ['ok' => true, 'm' => $m];

[$fh, $db] = db_open();
// ringkasan watchlist: hanya data penutupan final (BEI/AS), sekali per tanggal data
$day = (string)($d['priceDate'] ?? '');
if (!$d) $out['watch'] = 'data belum ada';
elseif ($m !== 'kr' && !empty($d['intraday'])) $out['watch'] = 'harga sementara, tunggu penutupan';
elseif (($db['daily'][$m] ?? '') === $day) $out['watch'] = 'sudah dikirim untuk ' . $day;
else { $db['daily'][$m] = $day; $out['watch'] = more_daily_watch($db, $m); $out['grup'] = ext_group_daily($db, $m); }

// pengingat masa berlaku: sekali per hari (WIB)
$today = (new DateTime('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');
if (($db['remDay'] ?? '') !== $today) {
    $db['remDay'] = $today;
    [$n, $list] = more_daily_expiry($db);
    $out['remind'] = $n;
    if ($list) {   // kabari pengelola sekali per hari
        $kb = []; foreach (array_slice($list, 0, 8) as $x) $kb[] = [adm_btn('⏳ ' . mb_substr($x[1], 0, 22) . ' · ' . $x[2] . ' hari', "a:u:{$x[0]}:a:0")];
        tg('sendMessage', ['chat_id' => CF_CHAT_ID, 'parse_mode' => 'HTML', 'text' => '⏰ <b>' . count($list) . " akun habis dalam ≤3 hari</b>\nPengguna yang terhubung Telegram sudah diberi tombol minta perpanjangan.", 'reply_markup' => ['inline_keyboard' => $kb]]);
    }
}
db_save($fh, $db);
json_out($out);
