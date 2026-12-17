<?php
// Panel pengelola dengan tombol di bot Telegram (dipanggil dari tg.php). Hanya chat pengelola (CF_CHAT_ID).
// Data tombol diawali "a:". Perintah ketik lama (/daftar, /perpanjang, dst.) tetap berfungsi di tg.php.

const ADM_PAGE = 8;
const ADM_WAIT = 600; // detik menunggu balasan ketikan (nama)

function adm_btn(string $t, string $cb): array { return ['text' => $t, 'callback_data' => $cb]; }
function adm_is($cid): bool { return (string)$cid === (string)CF_CHAT_ID; }
function adm_days_left(array $v): int { return (int)floor((($v['exp'] ?? 0) - now()) / 86400); }
function adm_state(array $v): string {
    if (($v['status'] ?? '') === 'revoked') return 'revoked';
    return ($v['exp'] ?? 0) < now() ? 'expired' : 'active';
}
function adm_devices(array $db, string $code): int {
    return count(array_filter($db['sessions'] ?? [], function ($s) use ($code) { return ($s['code'] ?? '') === $code; }));
}
function adm_pending(array $db): array {
    return array_filter($db['reqs'] ?? [], function ($r) { return ($r['status'] ?? '') === 'pending'; });
}

// ---------- layar
function adm_home(array $db): array {
    $act = count(array_filter($db['codes'] ?? [], function ($v) { return adm_state($v) === 'active'; }));
    $np = count(adm_pending($db));
    $t = "🛠️ <b>Panel ChartFlow</b>\n$act akun aktif" . ($np ? " · <b>$np permintaan menunggu</b>" : '') . "\n\nPilih menu:";
    return [$t, [
        [adm_btn('🔎 Screening', 'a:scr'), adm_btn("👥 Pengguna ($act)", 'a:ul:a:0')],
        [adm_btn('➕ Kode baru', 'a:k'), adm_btn('📨 Permintaan' . ($np ? " ($np)" : ''), 'a:q')],
        [adm_btn('📈 Statistik', 'a:st'), adm_btn('📣 Pengumuman', 'a:an')],
        [adm_btn('📋 Daftar HSC', 'a:hs')],
    ]];
}

function adm_stats(array $db): array {
    $now = now(); $w = 7 * 86400;
    $c = $db['codes'] ?? []; $act = []; $n = ['exp' => 0, 'rev' => 0];
    foreach ($c as $k => $v) { $s = adm_state($v); if ($s === 'active') $act[$k] = $v; elseif ($s === 'expired') $n['exp']++; else $n['rev']++; }
    $seen7 = count(array_filter($act, function ($v) use ($now, $w) { return ($v['seen'] ?? 0) > $now - $w; }));
    $app = count(array_filter($act, 'app_active'));
    $tgl = count(array_filter($act, function ($v) { return !empty($v['tg']); }));
    $bot = 0; foreach ($db['scrseen'] ?? [] as $t) if ($t > $now - $w) $bot++;
    $wd = count(array_filter($act, function ($v) { return !empty($v['wd']); }));
    $alarms = 0; foreach ($db['alarms'] ?? [] as $l) $alarms += count($l);
    $never = array_filter($act, function ($v) { return empty($v['seen']); });
    $soon = array_filter($act, function ($v) use ($now) { return ($v['exp'] ?? 0) < $now + 7 * 86400; });
    uasort($soon, function ($x, $y) { return ($x['exp'] ?? 0) <=> ($y['exp'] ?? 0); });
    $flo = (($db['flo']['day'] ?? '') === (new DateTime('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d')) ? (int)($db['flo']['all'] ?? 0) : 0;
    $t = "📈 <b>Statistik ChartFlow</b>

<b>Akun</b>: " . count($act) . ' aktif · ' . $n['exp'] . ' habis · ' . $n['rev'] . ' dicabut'
        . "
Aktif 7 hari terakhir: <b>$seen7</b> dari " . count($act)
        . "
Aplikasi Android aktif: $app
Telegram terhubung: $tgl
Memakai bot (7 hari): $bot chat"
        . "
Ringkasan watchlist harian: $wd akun
Alarm harga aktif: $alarms
Pertanyaan Flo hari ini: $flo";
    if ($never) $t .= "

<b>Belum pernah masuk</b> (" . count($never) . '): ' . h(implode(', ', array_map(function ($v) { return (string)($v['name'] ?? '?'); }, array_slice($never, 0, 15))));
    $kb = [];
    if ($soon) {
        $t .= "

<b>Habis ≤ 7 hari</b> (" . count($soon) . '):';
        foreach (array_slice($soon, 0, 8, true) as $k => $v) $kb[] = [adm_btn('⏳ ' . mb_substr((string)($v['name'] ?? $k), 0, 22) . ' · ' . fmt_date((int)$v['exp']), "a:u:$k:a:0")];
    }
    if (!empty($db['grp'])) $t .= "\n\n<b>Grup ringkasan</b>: " . h(implode(', ', array_map(function ($g) { return ($g['title'] ?? 'grup') . ' (' . implode('/', array_map(function ($m) { return SCR_MK[$m]; }, array_keys($g['mk'] ?? []))) . ')'; }, $db['grp'])));
    $kb[] = [adm_btn('🔄 Muat ulang', 'a:st'), adm_btn('🏠 Panel', 'a:home')];
    return [$t, $kb];
}

function adm_list(array $db, string $f, int $pg): array {
    $f = in_array($f, ['a', 'h', 's'], true) ? $f : 'a';
    $codes = $db['codes'] ?? [];
    $codes = array_filter($codes, function ($v) use ($f) {
        $s = adm_state($v);
        return $f === 's' || ($f === 'a' ? $s === 'active' : $s !== 'active');
    });
    uasort($codes, function ($x, $y) { return ($y['exp'] ?? 0) <=> ($x['exp'] ?? 0); });
    $n = count($codes); $pages = max(1, (int)ceil($n / ADM_PAGE)); $pg = max(0, min($pg, $pages - 1));
    $lbl = ['a' => 'aktif', 'h' => 'habis / dicabut', 's' => 'semua'][$f];
    $t = "👥 <b>Pengguna</b> ($lbl): $n akun" . ($n ? "\nKetuk nama untuk mengelola." : "\nBelum ada.");
    $kb = [[
        adm_btn(($f === 'a' ? '● ' : '') . 'Aktif', 'a:ul:a:0'),
        adm_btn(($f === 'h' ? '● ' : '') . 'Habis', 'a:ul:h:0'),
        adm_btn(($f === 's' ? '● ' : '') . 'Semua', 'a:ul:s:0')]];
    foreach (array_slice($codes, $pg * ADM_PAGE, ADM_PAGE, true) as $c => $v) {
        $s = adm_state($v); $d = adm_days_left($v);
        $ic = $s === 'revoked' ? '🚫' : ($s === 'expired' ? '⌛' : (!empty($v['owner']) ? '👑' : '🟢'));
        $info = $s === 'revoked' ? 'dicabut' : ($s === 'expired' ? 'habis' : "$d hari");
        $kb[] = [adm_btn("$ic " . mb_substr((string)($v['name'] ?? $c), 0, 24) . " · $info", "a:u:$c:$f:$pg")];
    }
    $nav = [adm_btn('◀️ Panel', 'a:home')];
    if ($pg > 0) $nav[] = adm_btn('⬅️', "a:ul:$f:" . ($pg - 1));
    if ($pg < $pages - 1) $nav[] = adm_btn('➡️ (' . ($pg + 2) . "/$pages)", "a:ul:$f:" . ($pg + 1));
    $kb[] = $nav;
    return [$t, $kb];
}

function adm_user(array $db, string $c, string $f, int $pg, string $note = ''): array {
    $v = $db['codes'][$c] ?? null;
    if (!$v) return ["Kode <code>" . h($c) . "</code> tidak ditemukan (mungkin sudah dihapus).", [[adm_btn('◀️ Daftar pengguna', "a:ul:$f:$pg")]]];
    $s = adm_state($v); $now = now();
    $seen = isset($v['seen']) ? (($now - $v['seen'] < 86400) ? 'hari ini' : fmt_date((int)$v['seen'])) : 'belum pernah masuk';
    $t = ($note !== '' ? $note . "\n\n" : '')
        . '👤 <b>' . h((string)($v['name'] ?? '')) . '</b>' . (is_owner($v) ? ' 👑' : '') . "\n<code>$c</code>"
        . "\nStatus: " . ['active' => '🟢 aktif', 'expired' => '⌛ habis', 'revoked' => '🚫 dicabut'][$s]
        . "\nBerlaku s.d. " . fmt_date((int)($v['exp'] ?? 0)) . ($s === 'active' ? ' (' . adm_days_left($v) . ' hari lagi)' : '')
        . "\nPerangkat: " . adm_devices($db, $c) . '/' . max_devices($v)
        . "\nTerakhir aktif: $seen"
        . "\nPosisi portofolio: " . (int)($v['npos'] ?? 0)
        . "\nTelegram: " . (!empty($v['tg']) ? 'terhubung' : 'belum')
        . (!empty($v['contact']) ? "\nKontak: " . h((string)$v['contact']) : '')
        . (isset($v['created']) ? "\nDibuat: " . fmt_date((int)$v['created']) : '');
    $b = ":$c:$f:$pg";
    $kb = [
        [adm_btn('⏳ +30 hari', "a:x$b:30"), adm_btn('+90', "a:x$b:90"), adm_btn('+365', "a:x$b:365")],
        [adm_btn('♻️ Reset perangkat', "a:r$b"), adm_btn('✏️ Ganti nama', "a:n$b")],
        [adm_btn(!empty($v['owner']) ? '👑 Lepas pemilik' : '👑 Tandai pemilik', "a:o$b"),
         $s === 'revoked' ? adm_btn('✅ Aktifkan lagi', "a:on$b") : adm_btn('🚫 Cabut', "a:c$b")],
        [adm_btn('🗑️ Hapus permanen', "a:d$b")],
        [adm_btn('◀️ Daftar pengguna', "a:ul:$f:$pg"), adm_btn('🏠 Panel', 'a:home')],
    ];
    return [$t, $kb];
}

function adm_confirm(array $db, string $what, string $c, string $f, int $pg): array {
    $v = $db['codes'][$c] ?? null;
    if (!$v) return adm_user($db, $c, $f, $pg);
    $nm = '<b>' . h((string)($v['name'] ?? '')) . "</b> (<code>$c</code>)";
    if ($what === 'c') {
        $t = "🚫 Cabut kode $nm?\nSemua perangkatnya langsung keluar. Data disimpan 90 hari, dan kode bisa diaktifkan lagi.";
        $yes = adm_btn('Ya, cabut', "a:cy:$c:$f:$pg");
    } else {
        $t = "🗑️ <b>Hapus permanen</b> $nm?\nKode, nama, kontak, portofolio, watchlist, dan alarm akun ini dihapus dan <b>tidak bisa dikembalikan</b>.";
        $yes = adm_btn('Ya, hapus permanen', "a:dy:$c:$f:$pg");
    }
    return [$t, [[$yes, adm_btn('Batal', "a:u:$c:$f:$pg")]]];
}

function adm_new_menu(): array {
    return ["➕ <b>Kode baru</b>\nPilih masa berlaku. Setelah itu bot meminta nama pemiliknya.", [
        [adm_btn('30 hari', 'a:kd:30'), adm_btn('90 hari', 'a:kd:90'), adm_btn('365 hari', 'a:kd:365')],
        [adm_btn('◀️ Panel', 'a:home')]]];
}

// ---------- tindakan
function adm_delete(array &$db, string $code): void {
    foreach ($db['sessions'] as $k => $s2) if (($s2['code'] ?? '') === $code) unset($db['sessions'][$k]);
    @unlink(user_file($code));
    unset($db['codes'][$code], $db['inbox'][$code], $db['inboxSeq'][$code], $db['alarms'][$code]);
    foreach ($db['reqs'] as $rid => $rq) if (($rq['code'] ?? '') === $code) unset($db['reqs'][$rid]);
}
function adm_new_code(array &$db, int $days, string $name): array {
    do { $code = new_code(); } while (isset($db['codes'][$code]));
    $exp = now() + $days * 86400;
    $db['codes'][$code] = ['name' => $name, 'contact' => '', 'status' => 'active', 'created' => now(), 'exp' => $exp, 'devices' => CF_DEVICES];
    return [$code, $exp];
}
function adm_ask($cid, string $q, string $placeholder): void {
    tg('sendMessage', ['chat_id' => $cid, 'text' => $q, 'parse_mode' => 'HTML',
        'reply_markup' => ['force_reply' => true, 'input_field_placeholder' => $placeholder]]);
}
function adm_view($cid, int $msg, array $v): void {
    if ($msg) { scr_edit($cid, $msg, $v); return; }
    tg_reply('sendMessage', ['chat_id' => $cid, 'text' => $v[0], 'parse_mode' => 'HTML', 'disable_web_page_preview' => true,
        'reply_markup' => ['inline_keyboard' => $v[1]]]);
}

/** Tombol "a:...". Hanya chat pengelola. */
function adm_handle_callback(array $q): void {
    $cid = $q['message']['chat']['id'] ?? null; $msg = (int)($q['message']['message_id'] ?? 0);
    if (!adm_is($cid)) { tg('answerCallbackQuery', ['callback_query_id' => $q['id']]); return; }
    $p = explode(':', (string)($q['data'] ?? '')); $a = $p[1] ?? 'home';
    $ans = function (string $t = '') use ($q) { tg_later('answerCallbackQuery', ['callback_query_id' => $q['id']] + ($t !== '' ? ['text' => $t] : [])); };
    $c = (string)($p[2] ?? ''); $f = (string)($p[3] ?? 'a'); $pg = (int)($p[4] ?? 0);

    if ($a === 'scr') {   // menu screening (screen_bot.php)
        [$fh, $db] = db_open(); $ctx = scr_access($db, $cid); $pf = scr_prefs($db, $cid); db_close($fh);
        $ans(); adm_view($cid, $msg, scr_menu($ctx, $pf)); return;
    }
    if ($a === 'kd') {   // kode baru: tunggu nama
        $days = max(1, min(3650, (int)($p[2] ?? CF_DAYS)));
        [$fh, $db] = db_open(); $db['adm']['wait'] = ['k' => 'kode', 'days' => $days, 't' => now()]; db_save($fh, $db);
        $ans(); adm_ask($cid, "✍️ Balas pesan ini dengan <b>nama pemilik</b> kode baru ($days hari).\nKetik /batal untuk membatalkan.", 'Nama pemilik');
        return;
    }
    if ($a === 'n') {   // ganti nama: tunggu nama
        [$fh, $db] = db_open();
        if (!isset($db['codes'][$c])) { db_close($fh); $ans('Kode tidak ditemukan'); return; }
        $db['adm']['wait'] = ['k' => 'nama', 'code' => $c, 'f' => $f, 'pg' => $pg, 't' => now()]; db_save($fh, $db);
        $ans(); adm_ask($cid, "✍️ Balas pesan ini dengan <b>nama baru</b> untuk <code>$c</code> (" . h((string)($db['codes'][$c]['name'] ?? '')) . ").\nKetik /batal untuk membatalkan.", 'Nama baru');
        return;
    }
    if ($a === 'hs') {   // 📋 daftar HSC (bot_extra.php)
        $x = (string)($p[2] ?? '');
        [$fh, $db] = db_open();
        if ($x === 'in') { $db['adm']['wait'] = ['k' => 'hsc', 't' => now()]; db_save($fh, $db); $ans();
            adm_ask($cid, "📥 Kirim perubahan daftar HSC: <code>+AUTO +DGIK -LUCY</code>, atau tempel daftar lengkap dari pengumuman BEI (satu pesan, maks. ±4.000 huruf).\nKetik /batal untuk membatalkan.", 'Kode HSC'); return; }
        if ($x === 'add' || $x === 'full') { $v = ext_hsc_preview($db, (string)($db['adm']['hscTxt'] ?? ''), $x === 'add' ? 'delta' : 'full'); db_save($fh, $db); $ans(); adm_view($cid, $msg, $v); return; }
        if ($x === 'undo') {   // batalkan perubahan otomatis terakhir dan jangan pakai perubahan yang sama lagi
            $cur = is_file(EXT_HSC_FILE) ? json_decode((string)file_get_contents(EXT_HSC_FILE), true) : null;
            db_close($fh);
            if (!is_array($cur) || empty($cur['prev']['codes'])) { $ans('Tidak ada yang bisa dibatalkan'); adm_view($cid, $msg, ext_hsc_view()); return; }
            $mt = ext_hsc_meta(); if (!empty($cur['sig'])) { $mt['blocked'][] = $cur['sig']; $mt['blocked'] = array_slice($mt['blocked'], -20); } ext_hsc_meta($mt);
            file_put_contents(EXT_HSC_FILE, json_encode($cur['prev'] + ['t' => now()]));
            $ans('Dibatalkan'); adm_view($cid, $msg, ext_hsc_view('↩️ Perubahan otomatis dibatalkan; daftar kembali ke ' . count($cur['prev']['codes']) . ' saham. Perubahan yang sama tidak akan dipakai lagi.')); return;
        }
        if ($x === 'ok' && !empty($db['adm']['hscNew'])) {
            $nw = $db['adm']['hscNew']; $nw['t'] = now();
            if (!is_dir(dirname(EXT_HSC_FILE))) @mkdir(dirname(EXT_HSC_FILE), 0750, true);
            file_put_contents(EXT_HSC_FILE, json_encode($nw));
            unset($db['adm']['hscNew'], $db['adm']['hscTxt']); db_save($fh, $db); $ans('Tersimpan');
            adm_view($cid, $msg, ext_hsc_view('✅ Daftar HSC disimpan: ' . count($nw['codes']) . ' saham.')); return;
        }
        unset($db['adm']['hscNew'], $db['adm']['hscTxt']); db_save($fh, $db); $ans();
        adm_view($cid, $msg, ext_hsc_view()); return;
    }
    if ($a === 'an') {   // 📣 pengumuman (bot_extra.php)
        $x = (string)($p[2] ?? '');
        if ($x === 'y') {
            $ans('Mengirim…'); tg_flush();
            [$fh, $db] = db_open(); $n = ext_ann_send($db); db_save($fh, $db);
            tg('sendMessage', ['chat_id' => $cid, 'text' => "📣 Pengumuman terkirim ke $n pengguna.", 'reply_markup' => ['inline_keyboard' => [[adm_btn('🏠 Panel', 'a:home')]]]]);
            return;
        }
        [$fh, $db] = db_open();
        if ($x === 'n') { unset($db['adm']['ann'], $db['adm']['wait']); db_save($fh, $db); $ans('Dibatalkan'); adm_view($cid, $msg, adm_home($db)); return; }
        $db['adm']['wait'] = ['k' => 'ann', 't' => now()]; db_save($fh, $db); $ans();
        adm_ask($cid, '📣 Balas pesan ini dengan <b>isi pengumuman</b> untuk semua pengguna yang menghubungkan Telegram (' . count(ext_recipients($db)) . " orang).\nAnda bisa melihat pratinjau dulu sebelum dikirim. Ketik /batal untuk membatalkan.", 'Isi pengumuman');
        return;
    }
    if ($a === 'q') {   // permintaan menunggu: kirim ulang dengan tombol Setujui/Tolak (ditangani tg.php)
        [$fh, $db] = db_open(); $pend = adm_pending($db); db_close($fh);
        $ans($pend ? count($pend) . ' permintaan dikirim ulang' : 'Tidak ada permintaan');
        uasort($pend, function ($x, $y) { return ($x['t'] ?? 0) <=> ($y['t'] ?? 0); });
        foreach (array_slice($pend, 0, 10, true) as $id => $r) {
            tg('sendMessage', ['chat_id' => $cid, 'parse_mode' => 'HTML',
                'text' => "📩 <b>Permintaan akses ChartFlow</b>\n👤 " . h((string)$r['name']) . "\n📞 " . h((string)$r['contact'])
                    . (!empty($r['why']) ? "\n💬 " . h((string)$r['why']) : '') . "\n🕒 " . fmt_date((int)$r['t']),
                'reply_markup' => ['inline_keyboard' => [[adm_btn('✅ Setujui 30 hari', "ok:$id:30"), adm_btn('✅ 90 hari', "ok:$id:90"), adm_btn('❌ Tolak', "no:$id")]]]]);
        }
        if (!$pend) { [$fh, $db] = db_open(); db_close($fh); adm_view($cid, $msg, adm_home($db)); }
        return;
    }

    [$fh, $db] = db_open(); $note = ''; $toast = '';
    $exists = $c !== '' && isset($db['codes'][$c]);
    switch ($a) {
        case 'x':
            if ($exists) {
                $days = max(1, min(3650, (int)($p[5] ?? CF_DAYS)));
                $db['codes'][$c]['exp'] = max(now(), (int)$db['codes'][$c]['exp']) + $days * 86400;
                $db['codes'][$c]['status'] = 'active'; unset($db['codes'][$c]['revoked']);
                $note = "⏳ Diperpanjang $days hari, sampai " . fmt_date((int)$db['codes'][$c]['exp']) . '.'; $toast = "+$days hari";
            }
            break;
        case 'r':
            if ($exists) { foreach ($db['sessions'] as $k => $s) if (($s['code'] ?? '') === $c) unset($db['sessions'][$k]);
                $note = '♻️ Semua perangkat dikeluarkan. Pemilik bisa masuk lagi di perangkat baru.'; $toast = 'Perangkat direset'; }
            break;
        case 'o':
            if ($exists) {
                $on = empty($db['codes'][$c]['owner']);
                if ($on) foreach ($db['codes'] as $k => $v) unset($db['codes'][$k]['owner']);
                if ($on) $db['codes'][$c]['owner'] = true; else unset($db['codes'][$c]['owner']);
                $note = $on ? '👑 Ditandai sebagai akun pemilik: saran bergaya santai, ' . CF_DEVICES_OWNER . ' perangkat. Muat ulang halaman di perangkat Anda.'
                            : '👑 Tanda pemilik dilepas: saran kembali memakai bahasa aman.';
            }
            break;
        case 'cy':
            if ($exists) { $db['codes'][$c]['status'] = 'revoked'; $db['codes'][$c]['revoked'] = now();
                foreach ($db['sessions'] as $k => $s) if (($s['code'] ?? '') === $c) unset($db['sessions'][$k]);
                $note = '🚫 Kode dicabut. Semua perangkatnya keluar.'; $toast = 'Dicabut'; }
            break;
        case 'on':
            if ($exists) { $db['codes'][$c]['status'] = 'active'; unset($db['codes'][$c]['revoked']);
                $note = '✅ Kode aktif lagi' . ($db['codes'][$c]['exp'] < now() ? ', tapi masa berlakunya sudah habis: tekan ⏳ untuk memperpanjang.' : '.'); }
            break;
        case 'dy':
            if ($exists) { $nm = (string)($db['codes'][$c]['name'] ?? ''); adm_delete($db, $c);
                db_save($fh, $db); $ans('Dihapus permanen');
                [$fh2, $db2] = db_open(); db_close($fh2);
                $v = adm_list($db2, $f, $pg); $v[0] = "🗑️ <code>$c</code> (" . h($nm) . ") dan seluruh datanya dihapus permanen.\n\n" . $v[0];
                adm_view($cid, $msg, $v); return; }
            break;
    }
    if ($note !== '') db_save($fh, $db); else db_close($fh);
    $ans($toast);
    switch ($a) {
        case 'ul': $v = adm_list($db, (string)($p[2] ?? 'a'), (int)($p[3] ?? 0)); break;
        case 'u': case 'x': case 'r': case 'o': case 'cy': case 'on': case 'dy': $v = adm_user($db, $c, $f, $pg, $note); break;
        case 'c': case 'd': $v = adm_confirm($db, $a, $c, $f, $pg); break;
        case 'k': $v = adm_new_menu(); break;
        case 'st': $v = adm_stats($db); break;
        default: $v = adm_home($db);
    }
    adm_view($cid, $msg, $v);
}

/** Pesan teks di chat pengelola: /start, /menu, /batal, atau balasan nama yang sedang ditunggu. True bila ditangani. */
function adm_handle_text(array $m): bool {
    $cid = $m['chat']['id'] ?? null; $t = trim((string)($m['text'] ?? ''));
    if (!adm_is($cid) || $t === '') return false;
    if (preg_match('#^/(start|menu|panel)(@\w+)?$#i', $t)) {
        [$fh, $db] = db_open(); unset($db['adm']['wait']); db_save($fh, $db);
        adm_view($cid, 0, adm_home($db)); return true;
    }
    [$fh, $db] = db_open(); $w = $db['adm']['wait'] ?? null;
    if (!$w || ($w['t'] ?? 0) < now() - ADM_WAIT) { if ($w) { unset($db['adm']['wait']); db_save($fh, $db); } else db_close($fh); return false; }
    if (preg_match('#^/batal#i', $t)) { unset($db['adm']['wait']); db_save($fh, $db); adm_view($cid, 0, ['Dibatalkan.', [[adm_btn('🏠 Panel', 'a:home')]]]); return true; }
    if ($t[0] === '/') { db_close($fh); return false; }   // perintah lain: biarkan tg.php
    unset($db['adm']['wait']);
    if (($w['k'] ?? '') === 'hsc') {
        $v = ext_hsc_preview($db, $t); db_save($fh, $db);
        adm_view($cid, 0, $v);
        return true;
    }
    if (($w['k'] ?? '') === 'ann') {
        $db['adm']['ann'] = mb_substr($t, 0, 3000); db_save($fh, $db);
        adm_view($cid, 0, ext_ann_preview($db));
        return true;
    }
    $name = trim(mb_substr($t, 0, 60));
    if (($w['k'] ?? '') === 'nama') {
        $c = (string)($w['code'] ?? '');
        if (!isset($db['codes'][$c])) { db_save($fh, $db); adm_view($cid, 0, ['Kode sudah tidak ada.', [[adm_btn('🏠 Panel', 'a:home')]]]); return true; }
        $db['codes'][$c]['name'] = $name; db_save($fh, $db);
        adm_view($cid, 0, adm_user($db, $c, (string)($w['f'] ?? 'a'), (int)($w['pg'] ?? 0), '✏️ Nama diganti menjadi ' . h($name) . '.'));
        return true;
    }
    [$code, $exp] = adm_new_code($db, (int)($w['days'] ?? CF_DAYS), $name);
    db_save($fh, $db);
    $share = "Halo! Ini kode akses ChartFlow Anda: $code\nBerlaku sampai " . fmt_date($exp) . ", untuk maksimal " . CF_DEVICES . " perangkat.\nMasuk di https://chartflow.my.id lalu tekan \"Masuk\".";
    adm_view($cid, 0, ["🔑 Kode baru untuk <b>" . h($name) . "</b>:\n<code>$code</code>\nBerlaku sampai " . fmt_date($exp) . ".\n\nTeruskan pesan ini:\n\n<code>" . h($share) . "</code>",
        [[adm_btn('👤 Kelola akun ini', "a:u:$code:a:0"), adm_btn('🏠 Panel', 'a:home')]]]);
    return true;
}
