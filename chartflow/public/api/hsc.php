<?php
// Daftar HSC untuk workflow update-data (format data/hsc.txt).
// POST k=<hook>                → daftar dari server (204 bila belum ada; repo dipakai)
// POST k, act=ok               → pemeriksaan otomatis berhasil, tidak ada perubahan
// POST k, act=fail, why        → pemeriksaan otomatis gagal (pengelola dikabari paling sering seminggu sekali)
// POST k, act=set, txt, add, rem   → perubahan kecil otomatis dipakai; pengelola dikabari + tombol Batalkan (409 bila pernah dibatalkan)
// POST k, act=propose, codes, ann, add, rem → perubahan besar: usulan ke pengelola dengan tombol Simpan
require __DIR__ . '/lib.php';
require __DIR__ . '/screen_bot.php';
require __DIR__ . '/admin_bot.php';
if (!hash_equals(CF_HOOK_SECRET, (string)($_POST['k'] ?? ''))) { http_response_code(403); exit; }
$act = (string)($_POST['act'] ?? '');
$meta = ext_hsc_meta();
$list = function (string $s) { return array_values(array_filter(preg_split('/\s+/', trim($s)), function ($x) { return (bool)preg_match('/^[A-Z]{4}$/', $x); })); };
$fmt = function (array $a) { return $a ? h(implode(', ', array_slice($a, 0, 40))) . (count($a) > 40 ? ' …' : '') : '–'; };

if ($act === 'ok') { $meta['checked'] = now(); unset($meta['failSent']); ext_hsc_meta($meta); json_out(['ok' => true]); }
if ($act === 'fail') {
    $meta['fail'] = now();
    if (($meta['failSent'] ?? 0) < now() - 7 * 86400) {
        $meta['failSent'] = now();
        tg('sendMessage', ['chat_id' => CF_CHAT_ID, 'parse_mode' => 'HTML', 'text' => "⚠️ <b>Pembaruan daftar HSC otomatis gagal</b>\n" . h(mb_substr((string)($_POST['why'] ?? ''), 0, 200))
            . "\nDaftar lama tetap dipakai. Bila BEI mengumumkan perubahan, perbarui lewat 📋 Daftar HSC.", 'reply_markup' => ['inline_keyboard' => [[adm_btn('📋 Daftar HSC', 'a:hs')]]]]);
    }
    ext_hsc_meta($meta); json_out(['ok' => true]);
}
if ($act === 'set') {
    $add = $list((string)($_POST['add'] ?? '')); $rem = $list((string)($_POST['rem'] ?? ''));
    $sig = md5(implode(',', $add) . '|' . implode(',', $rem));
    if (in_array($sig, $meta['blocked'] ?? [], true)) json_out(['ok' => false, 'msg' => 'dibatalkan pengelola'], 409);
    $new = ext_hsc_parse_txt((string)($_POST['txt'] ?? ''));
    if (count($new['codes']) < 200) json_out(['ok' => false, 'msg' => 'terlalu sedikit'], 422);
    $cur = ext_hsc_current();
    $new['t'] = now(); $new['prev'] = ['ann' => $cur['ann'], 'date' => $cur['date'], 'codes' => $cur['codes']]; $new['sig'] = $sig;
    file_put_contents(EXT_HSC_FILE, json_encode($new));
    $meta['checked'] = now(); unset($meta['failSent']); ext_hsc_meta($meta);
    tg('sendMessage', ['chat_id' => CF_CHAT_ID, 'parse_mode' => 'HTML', 'text' => "📋 <b>Daftar HSC diperbarui otomatis</b> (" . count($new['codes']) . " saham)\n➕ Masuk: " . $fmt($add) . "\n➖ Keluar: " . $fmt($rem)
        . "\n\n<i>Label ⚠️ HSC di screener ikut berubah. Bila janggal, tekan Batalkan.</i>",
        'reply_markup' => ['inline_keyboard' => [[adm_btn('↩️ Batalkan', 'a:hs:undo'), adm_btn('📋 Lihat daftar', 'a:hs')]]]]);
    json_out(['ok' => true]);
}
if ($act === 'propose') {
    $codes = $list((string)($_POST['codes'] ?? '')); $add = $list((string)($_POST['add'] ?? '')); $rem = $list((string)($_POST['rem'] ?? ''));
    if (count($codes) < 200) json_out(['ok' => false], 422);
    $sig = md5(implode(',', $add) . '|' . implode(',', $rem));
    if (($meta['proposed'] ?? '') === $sig) json_out(['ok' => true, 'msg' => 'sudah diusulkan']);   // jangan kirim ulang tiap hari
    $meta['proposed'] = $sig; $meta['checked'] = now(); ext_hsc_meta($meta);
    [$fh, $db] = db_open();
    $db['adm']['hscNew'] = ['ann' => mb_substr((string)($_POST['ann'] ?? ''), 0, 120), 'date' => (new DateTime('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d'), 'codes' => $codes];
    db_save($fh, $db);
    tg('sendMessage', ['chat_id' => CF_CHAT_ID, 'parse_mode' => 'HTML', 'text' => "📋 <b>Perubahan besar daftar HSC terdeteksi</b>\nSekarang " . count(ext_hsc_current()['codes']) . ' → ' . count($codes) . " saham\n➕ Masuk (" . count($add) . '): ' . $fmt($add)
        . "\n➖ Keluar (" . count($rem) . '): ' . $fmt($rem) . "\n\nKarena perubahannya besar, daftar belum diubah. Simpan bila sesuai pengumuman BEI.",
        'reply_markup' => ['inline_keyboard' => [[adm_btn('✅ Simpan', 'a:hs:ok'), adm_btn('Abaikan', 'a:hs')], [['text' => '🌐 Cek di idx.co.id', 'url' => 'https://www.idx.co.id/id/perusahaan-tercatat/kepemilikan-saham-terkonsentrasi-tinggi/']]]]]);
    json_out(['ok' => true]);
}
$h = ext_hsc_current();
if ($h['src'] !== 'bot' || !$h['codes']) { http_response_code(204); exit; }
header('Content-Type: text/plain; charset=utf-8');
echo ext_hsc_txt($h);
