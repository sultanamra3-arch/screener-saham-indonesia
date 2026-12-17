<?php
// Fitur bot Telegram lanjutan: 🖼️ grafik mini (PHP GD), 📊 laporan mingguan, 📣 pengumuman pengelola.

/** Bar harian dari _appfiles/<pasar>/data/ohlc/<KODE>.json: [[tgl, o, h, l, c, vol], ...] */
function ext_bars(string $mk, string $tk): array {
    if (!preg_match('/^[A-Z0-9.\-]{1,12}$/', $tk)) return [];
    $f = __DIR__ . '/../_appfiles/' . SCR_DIR[scr_mk($mk)] . '/data/ohlc/' . $tk . '.json';
    $j = is_file($f) ? json_decode((string)file_get_contents($f), true) : null;
    return is_array($j['b'] ?? null) ? $j['b'] : [];
}

// ---------- 🖼️ grafik mini
/** Gambar candlestick ±3 bulan + SMA20/50 + garis harga terakhir. Kembalikan path PNG sementara atau null. */
function ext_chart_png(string $mk, string $tk): ?string {
    if (!function_exists('imagecreatetruecolor')) return null;
    $b = array_slice(ext_bars($mk, $tk), -66);
    if (count($b) < 10) return null;
    $all = ext_bars($mk, $tk); $cl = array_map(function ($x) { return (float)$x[4]; }, $all);
    $sma = function (int $n) use ($cl, $b) {   // SMA untuk 66 bar terakhir
        $out = []; $off = count($cl) - count($b);
        foreach ($b as $i => $_) { $k = $off + $i; $out[] = $k + 1 >= $n ? array_sum(array_slice($cl, $k + 1 - $n, $n)) / $n : null; }
        return $out;
    };
    $s20 = $sma(20); $s50 = $sma(50);
    $W = 900; $H = 520; $L = 14; $R = 96; $T = 50; $B = 150; $VH = 70;
    $im = imagecreatetruecolor($W, $H);
    $c = function ($hex) use ($im) { return imagecolorallocate($im, hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))); };
    $bg = $c('ffffff'); $grid = $c('eceef3'); $txt = $c('1b2733'); $mut = $c('7a8794'); $up = $c('0f9960'); $dn = $c('d9363e');
    $c20 = $c('3b6fd8'); $c50 = $c('e08a00'); $lastc = $c('7a4dff'); $volc = $c('c9d1dc');
    imagefill($im, 0, 0, $bg);
    $hi = max(array_map(function ($x) { return (float)$x[2]; }, $b)); $lo = min(array_map(function ($x) { return (float)$x[3]; }, $b));
    foreach ([$s20, $s50] as $s) foreach ($s as $v) if ($v !== null) { $hi = max($hi, $v); $lo = min($lo, $v); }
    $pad = ($hi - $lo) * 0.06 ?: $hi * 0.02; $hi += $pad; $lo -= $pad;
    $ph = $H - $T - $B;
    $y = function ($v) use ($hi, $lo, $T, $ph) { return (int)round($T + ($hi - $v) / ($hi - $lo) * $ph); };
    $n = count($b); $cw = ($W - $L - $R) / $n;
    // garis bantu + label harga kanan
    for ($k = 0; $k <= 4; $k++) {
        $v = $lo + ($hi - $lo) * $k / 4; $yy = $y($v);
        imageline($im, $L, $yy, $W - $R, $yy, $grid);
        imagestring($im, 3, $W - $R + 6, $yy - 7, ext_short($v, $mk), $mut);
    }
    $vmax = max(1, max(array_map(function ($x) { return (float)($x[5] ?? 0); }, $b)));
    $vy0 = $H - 40;
    foreach ($b as $i => $x) {
        [$d, $o, $h, $l, $cc] = [$x[0], (float)$x[1], (float)$x[2], (float)$x[3], (float)$x[4]];
        $xc = (int)round($L + ($i + 0.5) * $cw); $col = $cc >= $o ? $up : $dn; $bw = max(1, (int)floor($cw * 0.32));
        imageline($im, $xc, $y($h), $xc, $y($l), $col);
        imagefilledrectangle($im, $xc - $bw, min($y($o), $y($cc)), $xc + $bw, max($y($o), $y($cc)) + ($y($o) === $y($cc) ? 1 : 0), $col);
        $vh = (int)round((float)($x[5] ?? 0) / $vmax * $VH);
        if ($vh > 0) imagefilledrectangle($im, $xc - $bw, $vy0 - $vh, $xc + $bw, $vy0, $volc);
        if ($i % 15 === 0) imagestring($im, 2, max(0, $xc - 14), $vy0 + 6, substr($d, 5), $mut);
    }
    foreach ([[$s20, $c20], [$s50, $c50]] as [$s, $col]) {
        $prev = null; imagesetthickness($im, 2);
        foreach ($s as $i => $v) { if ($v === null) { $prev = null; continue; } $pt = [(int)round($L + ($i + 0.5) * $cw), $y($v)]; if ($prev) imageline($im, $prev[0], $prev[1], $pt[0], $pt[1], $col); $prev = $pt; }
        imagesetthickness($im, 1);
    }
    $last = (float)end($b)[4]; $yl = $y($last);
    imagedashedline($im, $L, $yl, $W - $R, $yl, $lastc);
    imagefilledrectangle($im, $W - $R + 2, $yl - 9, $W - 2, $yl + 9, $lastc);
    imagestring($im, 3, $W - $R + 6, $yl - 7, ext_short($last, $mk), $bg);
    // judul + keterangan
    $first = (float)$b[0][4]; $chg = $first ? ($last / $first - 1) * 100 : 0;
    imagestring($im, 5, $L, 12, $tk . '  ' . ext_short($last, $mk) . '  (' . ($chg >= 0 ? '+' : '') . number_format($chg, 1, ',', '.') . '% 3 bln)', $txt);
    imagestring($im, 3, $W - 330, 16, 'SMA20', $c20); imagestring($im, 3, $W - 280, 16, 'SMA50', $c50);
    imagestring($im, 3, $W - 220, 16, 'ChartFlow - ' . substr((string)end($b)[0], 0, 10), $mut);
    $f = tempnam(sys_get_temp_dir(), 'cfc') . '.png';
    imagepng($im, $f, 6); imagedestroy($im);
    return $f;
}
function ext_short(float $v, string $mk): string {
    if ($mk === 'us') return '$' . number_format($v, 2, '.', ',');
    if ($v >= 1e9) return number_format($v / 1e9, 2, ',', '.') . 'M';
    if ($v >= 1e6) return number_format($v / 1e6, 2, ',', '.') . 'jt';
    if ($v >= 1000) return number_format($v, 0, ',', '.');
    return rtrim(rtrim(number_format($v, $v >= 1 ? 2 : 6, ',', '.'), '0'), ',');
}
/** Kirim foto (multipart; tg() hanya JSON). */
function ext_send_photo($cid, string $file, string $caption, array $kb): ?array {
    $ch = curl_init('https://api.telegram.org/bot' . CF_BOT_TOKEN . '/sendPhoto');
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30,
        CURLOPT_POSTFIELDS => ['chat_id' => (string)$cid, 'caption' => $caption, 'parse_mode' => 'HTML',
            'photo' => new CURLFile($file, 'image/png', 'grafik.png'), 'reply_markup' => json_encode(['inline_keyboard' => $kb])]]);
    $r = curl_exec($ch); curl_close($ch);
    return $r ? json_decode((string)$r, true) : null;
}
/** Tombol 📈 Grafik: kirim foto setelah jawaban webhook (menggambar butuh sesaat). */
function ext_chart($cid, array $ctx, string $mk, string $tk): void {
    $o = scr_find($mk, $tk);
    tg_flush();
    tg('sendChatAction', ['chat_id' => $cid, 'action' => 'upload_photo']);
    $f = ext_chart_png($mk, $tk);
    $kb = [[['text' => '📊 Grafik lengkap di ChartFlow', 'url' => SCR_SITE . '/app/' . SCR_DIR[$mk] . '/#t=' . rawurlencode($tk)]], [scr_btn('🔎 Detail ' . $tk, "s:d:$mk:$tk:menu:0")]];
    if (!$f) { tg('sendMessage', ['chat_id' => $cid, 'text' => 'Grafik ' . $tk . ' belum bisa dibuat (data harga belum ada).', 'reply_markup' => ['inline_keyboard' => $kb]]); return; }
    ext_send_photo($cid, $f, '<b>' . h($tk) . '</b> · ' . h((string)($o['company'] ?? '')) . ' · ' . SCR_MK[$mk] . "\nCandlestick ±3 bulan, SMA20 (biru) dan SMA50 (oranye), volume di bawah." . ($mk === 'kr' ? "\n<i>Kripto berisiko sangat tinggi.</i>" : ''), $kb);
    @unlink($f);
}

// ---------- 📊 laporan mingguan (Senin pagi, untuk yang menyalakannya di 🔔 Notifikasi)
function ext_close_ago(string $mk, string $tk, int $days): ?float {
    $b = ext_bars($mk, $tk); if (!$b) return null;
    $lim = (new DateTime('-' . $days . ' days', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');
    $v = null; foreach ($b as $x) { if ($x[0] <= $lim) $v = (float)$x[4]; else break; }
    return $v;
}
function ext_weekly(array &$db): int {
    $sent = 0;
    foreach ($db['codes'] as $code => $c) {
        if (empty($c['wk']) || empty($c['tg']) || ($c['status'] ?? '') !== 'active' || ($c['exp'] ?? 0) < now()) continue;
        $u = more_user($code); $parts = []; $own = is_owner($c);
        foreach (['id', 'us', 'kr'] as $mk) {
            $d = scr_data($mk); if (!$d) continue;
            $P = json_decode((string)($u['data'][MORE_PORTO[$mk]] ?? ''), true); $open = is_array($P['open'] ?? null) ? $P['open'] : [];
            $stars = scr_stars(['code' => $code], $mk);
            if (!$open && !$stars) continue;
            $unit = $mk === 'id' ? 100 : 1; $now = 0.0; $ago = 0.0; $L = [];
            foreach ($open as $ps) {
                $o = scr_find($mk, (string)($ps['code'] ?? '')); if (!$o || empty($o['price'])) continue;
                $q = (float)$ps['qty'] * $unit; $p0 = ext_close_ago($mk, (string)$ps['code'], 7) ?? (float)$ps['price'];
                if (!empty($ps['date']) && $ps['date'] > (new DateTime('-7 days'))->format('Y-m-d')) $p0 = (float)$ps['price'];   // dibeli minggu ini
                $now += $q * (float)$o['price']; $ago += $q * $p0;
                $w = $p0 ? ((float)$o['price'] / $p0 - 1) * 100 : 0;
                $st = $o['m'][(string)($ps['method'] ?? '')]['s'] ?? '';
                $L[] = ($w >= 0 ? '🟩 ' : '🟥 ') . '<b>' . h((string)$ps['code']) . '</b> ' . ($w >= 0 ? '+' : '') . scr_num($w) . '% minggu ini' . ($st === 'sell' ? ' · 🔴 tanda jual' : '');
            }
            $s = '<b>' . SCR_MK[$mk] . '</b>';
            if ($mk === 'kr') $s .= ' · Lampu BTC ' . (!empty($d['lamp']['g50']) ? '🟢' : '🔴');
            else $s .= ' · ' . ($mk === 'us' ? 'S&amp;P 500' : 'IHSG') . ' ' . (!empty($d['market']['ok']) ? 'naik ✅' : 'tertekan ⚠️');
            if ($open) { $wk = $ago ? ($now / $ago - 1) * 100 : 0; $s .= "\n💼 Portofolio " . ($wk >= 0 ? '+' : '') . scr_num($wk) . '% minggu ini (' . ($now - $ago >= 0 ? '+' : '-') . scr_px(abs($now - $ago), $mk === 'kr' ? 'id' : $mk) . ')' . "\n" . implode("\n", array_slice($L, 0, 8)); }
            if ($stars) {
                $mv = [];
                foreach ($stars as $t) { $o = scr_find($mk, $t); $p0 = ext_close_ago($mk, $t, 7); if ($o && $p0) $mv[$t] = ((float)$o['price'] / $p0 - 1) * 100; }
                arsort($mv);
                if ($mv) { $top = array_slice($mv, 0, 2, true); $bot = array_slice(array_reverse($mv, true), 0, 2, true);
                    $f = function ($a) { $o = []; foreach ($a as $t => $v) $o[] = h($t) . ' ' . ($v >= 0 ? '+' : '') . scr_num($v) . '%'; return implode(', ', $o); };
                    $s .= "\n⭐ Watchlist terkuat: " . $f($top) . "\n⭐ Watchlist terlemah: " . $f($bot); }
            }
            $ly = 0; foreach (scr_methods($mk) as $mid) foreach ($stars as $t) { $o = scr_find($mk, $t); if ($o && scr_layak($o, $mid)) { $ly++; break; } }
            if ($stars) $s .= "\n🟢 " . $ly . ' ' . scr_unit($mk) . ' di watchlist sedang ' . ($own ? 'layak beli' : 'memenuhi syarat beli');
            $parts[] = $s;
        }
        if (!$parts) continue;
        $t = "📊 <b>Laporan mingguan ChartFlow</b>\n" . fmt_date(now()) . "\n\n" . implode("\n\n", $parts)
            . "\n\n<i>" . ($own ? 'Hitungan otomatis, bukan nasihat keuangan pribadi.' : 'Informasi edukasi dari aturan metode, bukan ajakan membeli atau menjual.') . ' Perubahan harga dari penutupan 7 hari lalu. Atur lewat /screen → 🔔 Notifikasi.</i>';
        $r = tg('sendMessage', ['chat_id' => $c['tg'], 'parse_mode' => 'HTML', 'disable_web_page_preview' => true, 'text' => $t,
            'reply_markup' => ['inline_keyboard' => [[scr_btn('💼 Portofolio', 's:pf'), scr_btn('🔎 Screening', 's:menu')]]]]);
        if (!empty($r['ok'])) $sent++; elseif (($r['error_code'] ?? 0) === 403) unset($db['codes'][$code]['tg']);
    }
    return $sent;
}

// ---------- 📣 pengumuman pengelola
function ext_recipients(array $db): array {
    $r = [];
    foreach ($db['codes'] as $code => $c) if (!empty($c['tg']) && ($c['status'] ?? '') === 'active' && ($c['exp'] ?? 0) > now() && (string)$c['tg'] !== (string)CF_CHAT_ID) $r[$code] = $c['tg'];
    return $r;
}
function ext_ann_preview(array $db): array {
    $txt = (string)($db['adm']['ann'] ?? ''); $n = count(ext_recipients($db));
    if ($txt === '') return ['Belum ada pengumuman.', [[adm_btn('🏠 Panel', 'a:home')]]];
    return ["📣 <b>Pratinjau pengumuman</b> (akan dikirim ke $n pengguna yang menghubungkan Telegram):\n\n────────\n📣 <b>Pengumuman ChartFlow</b>\n\n" . h($txt) . "\n────────",
        [[adm_btn("✅ Kirim ke $n pengguna", 'a:an:y'), adm_btn('✏️ Ubah', 'a:an')], [adm_btn('Batal', 'a:an:n')]]];
}
function ext_ann_send(array &$db): int {
    $txt = (string)($db['adm']['ann'] ?? ''); if ($txt === '') return 0;
    $n = 0;
    foreach (ext_recipients($db) as $code => $tgid) {
        $r = tg('sendMessage', ['chat_id' => $tgid, 'parse_mode' => 'HTML', 'disable_web_page_preview' => true, 'text' => "📣 <b>Pengumuman ChartFlow</b>\n\n" . h($txt),
            'reply_markup' => ['inline_keyboard' => [[scr_btn('🔎 Buka bot', 's:menu')]]]]);
        if (!empty($r['ok'])) $n++; elseif (($r['error_code'] ?? 0) === 403) unset($db['codes'][$code]['tg']);
        usleep(60000);   // batas kirim Telegram ±30 pesan/detik
    }
    $db['adm']['annLog'][] = ['t' => now(), 'n' => $n, 'x' => mb_substr($txt, 0, 80)];
    $db['adm']['annLog'] = array_slice($db['adm']['annLog'], -10);
    unset($db['adm']['ann']);
    return $n;
}

// ---------- 📋 daftar HSC (diperbarui pengelola lewat bot; workflow update-data mengambilnya dari api/hsc.php)
const EXT_HSC_FILE = __DIR__ . '/../_data/hsc.json';
const EXT_HSC_REPO = __DIR__ . '/../_data/hsc_repo.txt';   // salinan data/hsc.txt dari repo (ditaruh saat deploy)
const EXT_HSC_STOP = ['KSEI', 'PENG', 'EFEK', 'DATA', 'LIST', 'HIGH', 'BURS', 'NAMA', 'KODE', 'CODE', 'NAME'];
const EXT_HSC_META = __DIR__ . '/../_data/hsc_meta.json';
/** Catatan pemeriksaan otomatis (checked, fail, blocked, proposed). Dengan argumen: simpan. */
function ext_hsc_meta(?array $m = null): array {
    if ($m !== null) { @file_put_contents(EXT_HSC_META, json_encode($m)); return $m; }
    $j = is_file(EXT_HSC_META) ? json_decode((string)file_get_contents(EXT_HSC_META), true) : null;
    return is_array($j) ? $j : [];
}
function ext_hsc_parse_txt(string $s): array {
    $meta = []; $codes = [];
    foreach (preg_split('/\R/', $s) as $ln) {
        $ln = trim(explode('#', $ln, 2)[0]);
        if (preg_match('/^(pengumuman|tanggal)\s*:\s*(.+)$/i', $ln, $m)) { $meta[strtolower($m[1])] = trim($m[2]); continue; }
        foreach (preg_split('/[\s,;]+/', $ln) as $w) if (preg_match('/^[A-Z]{4}$/', $w)) $codes[$w] = 1;
    }
    $c = array_keys($codes); sort($c);
    return ['ann' => $meta['pengumuman'] ?? null, 'date' => $meta['tanggal'] ?? null, 'codes' => $c];
}
function ext_hsc_current(): array {
    $j = is_file(EXT_HSC_FILE) ? json_decode((string)file_get_contents(EXT_HSC_FILE), true) : null;
    if (is_array($j) && !empty($j['codes'])) return $j + ['src' => 'bot'];
    return is_file(EXT_HSC_REPO) ? ext_hsc_parse_txt((string)file_get_contents(EXT_HSC_REPO)) + ['src' => 'repo'] : ['ann' => null, 'date' => null, 'codes' => [], 'src' => 'kosong'];
}
function ext_hsc_txt(array $h): string {
    $c = $h['codes']; sort($c);
    return "# Daftar saham Kepemilikan Saham Terkonsentrasi Tinggi (HSC) dari BEI.\n# Saham di daftar ini dikeluarkan dari perhitungan IHSG, tapi tetap bisa diperdagangkan.\n"
        . "# Sumber resmi: idx.co.id > Perusahaan Tercatat > Kepemilikan Saham Terkonsentrasi Tinggi\n# Diperbarui pengelola lewat bot Telegram (/menu → 📋 Daftar HSC); jangan diubah manual bila daftar di server lebih baru.\n#\n"
        . 'pengumuman: ' . ($h['ann'] ?: '-') . "\ntanggal: " . ($h['date'] ?: date('Y-m-d')) . "\n#\n" . implode("\n", array_map(function ($x) { return implode(' ', $x); }, array_chunk($c, 12))) . "\n";
}
function ext_hsc_view(string $note = ''): array {
    $h = ext_hsc_current();
    $mt = ext_hsc_meta();
    $auto = !empty($mt['checked']) ? '🤖 Otomatis: terakhir dicek ' . fmt_date((int)$mt['checked']) . (($mt['fail'] ?? 0) > ($mt['checked'] ?? 0) ? ' · ⚠️ pemeriksaan terakhir gagal' : ' ✅')
        : '🤖 Otomatis: dicek tiap hari bursa setelah bursa tutup (belum berjalan)';
    $t = ($note !== '' ? $note . "\n\n" : '') . '📋 <b>Daftar HSC</b> (label ⚠️ HSC di screener)' . "\n" . count($h['codes']) . ' saham · ' . h((string)($h['ann'] ?: 'tanpa nomor pengumuman')) . ' · ' . h((string)($h['date'] ?: '?'))
        . "\n" . $auto . "\nPerubahan kecil dipakai langsung dan Anda dikabari; perubahan besar menunggu ✅ Simpan dari Anda."
        . "\n\nPerbaikan manual (opsional): tekan 📥 lalu kirim:\n• <b>tambahan/pengurangan</b>: <code>+AUTO +DGIK -LUCY</code>, atau\n• <b>daftar lengkap</b>: tempel semua kode dari pengumuman.\nTambahkan nomor pengumuman (mis. <code>Peng-HSC-00090/BEI.WAS/01-2027</code>) bila ada.\n\n<i>Label di screener ikut berubah pada pembaruan data berikutnya (±30 menit saat bursa buka, atau setelah bursa tutup).</i>";
    return [$t, [[['text' => '🌐 Buka halaman HSC di idx.co.id', 'url' => 'https://www.idx.co.id/id/perusahaan-tercatat/kepemilikan-saham-terkonsentrasi-tinggi/']], [adm_btn('📥 Kirim pembaruan', 'a:hs:in'), adm_btn('🏠 Panel', 'a:home')]]];
}
/** Baca ketikan pengelola → pratinjau perubahan (disimpan sementara di db adm.hsc). */
function ext_hsc_preview(array &$db, string $txt, ?string $force = null): array {
    $cur = ext_hsc_current(); $old = array_flip($cur['codes']);
    preg_match('/Peng-HSC-[A-Za-z0-9.\/\-]+/i', $txt, $am);
    $ann = $am[0] ?? null;
    preg_match_all('/(^|[\s,;])([+\-−])\s*([A-Z]{4})\b/u', $txt, $dm, PREG_SET_ORDER);
    $all = []; preg_match_all('/\b[A-Z]{4}\b/', preg_replace('/Peng-HSC-[A-Za-z0-9.\/\-]+/i', ' ', $txt), $wm);
    foreach ($wm[0] as $w) if (!in_array($w, EXT_HSC_STOP, true)) $all[$w] = 1;
    $mode = $force ?: ($dm ? 'delta' : (count($all) >= 100 ? 'full' : 'ask'));
    if (!$all && !$dm) return ['Tidak ada kode saham yang terbaca. Kirim mis. <code>+AUTO +DGIK -LUCY</code> atau tempel daftar lengkap.', [[adm_btn('📥 Coba lagi', 'a:hs:in'), adm_btn('🏠 Panel', 'a:home')]]];
    $new = $old;
    if ($mode === 'delta') { foreach ($dm as $x) { if ($x[2] === '+') $new[$x[3]] = 1; else unset($new[$x[3]]); } if (!$dm) foreach ($all as $c => $_) $new[$c] = 1; }
    elseif ($mode === 'full') $new = $all;
    else {   // sedikit kode tanpa +/-: tanya maksudnya
        $db['adm']['hscTxt'] = mb_substr($txt, 0, 8000);
        return ['Terbaca ' . count($all) . ' kode: ' . h(implode(', ', array_slice(array_keys($all), 0, 30))) . "\nIni tambahan ke daftar yang ada, atau daftar lengkap pengganti?",
            [[adm_btn('➕ Tambahkan ke daftar', 'a:hs:add'), adm_btn('🔁 Ganti seluruh daftar', 'a:hs:full')], [adm_btn('Batal', 'a:hs')]]];
    }
    $add = array_keys(array_diff_key($new, $old)); $rem = array_keys(array_diff_key($old, $new)); sort($add); sort($rem);
    $codes = array_keys($new); sort($codes);
    $db['adm']['hscNew'] = ['ann' => $ann ?: $cur['ann'], 'date' => (new DateTime('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d'), 'codes' => $codes];
    $t = "📋 <b>Pratinjau daftar HSC</b>\nSekarang " . count($old) . ' → menjadi <b>' . count($codes) . '</b> saham' . ($ann ? "\nPengumuman: " . h($ann) : '')
        . "\n\n➕ Masuk (" . count($add) . '): ' . ($add ? h(implode(', ', array_slice($add, 0, 60))) . (count($add) > 60 ? ' …' : '') : '–')
        . "\n➖ Keluar (" . count($rem) . '): ' . ($rem ? h(implode(', ', array_slice($rem, 0, 60))) . (count($rem) > 60 ? ' …' : '') : '–');
    if ($mode === 'full' && count($rem) > 30) $t .= "\n\n⚠️ Banyak saham keluar dari daftar. Pastikan yang ditempel adalah daftar lengkap.";
    return [$t, [[adm_btn('✅ Simpan', 'a:hs:ok'), adm_btn('Batal', 'a:hs')]]];
}
