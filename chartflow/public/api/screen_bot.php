<?php
// Screening BEI lewat bot Telegram dengan tombol (dipanggil dari tg.php).
// Hanya untuk chat pengelola dan pengguna yang sudah menghubungkan Telegram ke kode akses aktif
// (website → 🔔 Alarm → Hubungkan Telegram). Data dibaca dari salinan aplikasi: _appfiles/id/data.
// Data tombol (callback_data, maks 64 byte) selalu diawali "s:".

const SCR_PAGE = 8;
const SCR_SITE = 'https://chartflow.my.id';
const SCR_ORDER = ['value', 'growth', 'quality', 'qvalue', 'dividend', 'canslim', 'momentum', 'swing'];
const SCR_NAME = ['value' => 'Value', 'growth' => 'Growth', 'quality' => 'Quality', 'qvalue' => 'Quality Value',
    'dividend' => 'Dividen', 'canslim' => 'CAN SLIM', 'momentum' => 'Momentum', 'swing' => 'Swing'];
const SCR_ICON = ['value' => '💎', 'growth' => '🚀', 'quality' => '🏆', 'qvalue' => '🧪', 'dividend' => '💰',
    'canslim' => '📈', 'momentum' => '⚡', 'swing' => '🔁'];
const SCR_SEC = ['Industrials' => 'Industri', 'Consumer Cyclical' => 'Konsumen siklikal', 'Consumer Defensive' => 'Konsumen primer',
    'Financial Services' => 'Keuangan', 'Basic Materials' => 'Bahan baku', 'Real Estate' => 'Properti', 'Energy' => 'Energi',
    'Communication Services' => 'Komunikasi', 'Healthcare' => 'Kesehatan', 'Technology' => 'Teknologi', 'Utilities' => 'Utilitas'];

/** Siapa yang boleh memakai: ['owner'=>bool, 'code'=>?string], atau null. */
function scr_access(array $db, $cid): ?array {
    $own = (string)$cid === (string)CF_CHAT_ID;
    $code = null;
    foreach ($db['codes'] as $c => $v) {
        if (($v['tg'] ?? null) != $cid || ($v['status'] ?? '') !== 'active' || ($v['exp'] ?? 0) < now()) continue;
        $code = $c; if (is_owner($v)) $own = true;
        break;
    }
    return ($own || $code) ? ['owner' => $own, 'code' => $code, 'admin' => (string)$cid === (string)CF_CHAT_ID] : null;
}

function scr_data(): ?array {
    static $d = false;
    if ($d === false) {
        $f = __DIR__ . '/../_appfiles/id/data/stocks.json';
        $d = is_file($f) ? json_decode((string)file_get_contents($f), true) : null;
        if (!is_array($d) || empty($d['stocks'])) $d = null;
    }
    return $d;
}
function scr_pas(): ?array {
    $f = __DIR__ . '/../_appfiles/id/data/pas.json';
    $p = is_file($f) ? json_decode((string)file_get_contents($f), true) : null;
    return is_array($p) && isset($p['now']) ? $p : null;
}

function scr_prefs(array $db, $cid): array {
    $p = $db['scr'][(string)$cid] ?? [];
    return ['liq' => in_array($p['liq'] ?? '', ['L', 'LK', 'ALL'], true) ? $p['liq'] : 'L',
        'syr' => !empty($p['syr']), 'nohsc' => !empty($p['nohsc']), 'sec' => (string)($p['sec'] ?? '')];
}

function scr_rp($v): string { return $v === null || $v === '' ? '–' : 'Rp' . number_format((float)$v, 0, ',', '.'); }
function scr_num($v, int $d = 1): string { return $v === null ? '–' : number_format((float)$v, $d, ',', '.'); }

/** Sama dengan "Layak beli" di website dan layak() di scripts/notify_telegram.py. */
function scr_layak(array $o, string $mid): bool {
    $st = $o['m'][$mid] ?? []; $s = $st['s'] ?? ''; $lv = $st['lv'] ?? []; $p = $o['price'] ?? null;
    if ($s === 'buy') return true;
    if ($s !== 'hold' || !$p) return false;
    if ($mid === 'canslim') { $piv = $st['bp'] ?? ($lv['buy'] ?? null); return $piv && $p <= $piv * 1.05; }
    if ($mid === 'momentum') return ($o['momRank'] ?? 0) >= 90;
    if ($mid === 'swing') return !empty($st['p']);
    return !empty($st['p']) && (!isset($lv['buy']) || $lv['buy'] === null || $p <= $lv['buy']);
}

function scr_rows(array $d, array $pf): array {
    return array_values(array_filter($d['stocks'], function ($o) use ($pf) {
        $l = $o['liq'] ?? 'T';
        if ($pf['liq'] === 'L' && $l !== 'L') return false;
        if ($pf['liq'] === 'LK' && $l === 'T') return false;
        if ($pf['syr'] && empty($o['syariah'])) return false;
        if ($pf['nohsc'] && !empty($o['hsc'])) return false;
        if ($pf['sec'] !== '' && ($o['sector'] ?? '') !== $pf['sec']) return false;
        return true;
    }));
}
function scr_hits(array $rows, string $mid): array {
    $x = array_values(array_filter($rows, function ($o) use ($mid) { return scr_layak($o, $mid); }));
    usort($x, function ($a, $b) use ($mid) {
        $sa = ($a['m'][$mid]['s'] ?? '') === 'buy'; $sb = ($b['m'][$mid]['s'] ?? '') === 'buy';
        if ($sa !== $sb) return $sa ? -1 : 1;
        $k = $mid === 'momentum' ? 'momRank' : 'rs';
        return ($b[$k] ?? 0) <=> ($a[$k] ?? 0);
    });
    return $x;
}

function scr_badges(array $o): string {
    return (!empty($o['hsc']) ? ' ⚠️HSC' : '') . (!empty($o['syariah']) ? ' ☪️' : '')
        . (($o['liq'] ?? 'L') === 'K' ? ' · kurang likuid' : (($o['liq'] ?? 'L') === 'T' ? ' · tidak likuid' : ''));
}
function scr_plan(string $mid, array $st): string {
    $lv = $st['lv'] ?? [];
    switch ($mid) {
        case 'canslim': return 'stop ' . scr_rp($lv['stop'] ?? null) . ' · target ' . scr_rp($lv['target'] ?? null);
        case 'swing': return 'keluar saat tutup > SMA5 (' . scr_rp($lv['exit'] ?? null) . ')';
        case 'momentum': return 'tanpa stop, dicek tiap awal bulan';
        case 'value': return 'target ' . scr_rp($lv['target'] ?? null) . ' atau 2 tahun';
        case 'growth': return 'jual ≥ ' . scr_rp($lv['target'] ?? null) . ' (PEG 2)';
        case 'quality': return 'tahan selama kualitas terjaga';
        case 'qvalue': return 'uji coba, tanpa stop/target';
        case 'dividend': return 'tahan selama dividen aman';
    }
    return '';
}
function scr_label(array $ctx): string { return $ctx['owner'] ? 'layak beli' : 'memenuhi syarat beli'; }
function scr_note(array $ctx, bool $hsc): string {
    return "\n" . ($hsc ? "<i>⚠️HSC = kepemilikan terkonsentrasi tinggi, dikeluarkan dari IHSG; harga bisa bergerak tidak wajar.</i>\n" : '')
        . '<i>' . ($ctx['owner'] ? 'Hitungan otomatis, bukan nasihat keuangan pribadi.' : 'Informasi edukasi dari aturan metode, bukan ajakan membeli atau menjual.') . '</i>';
}
function scr_head(array $d): string {
    $it = $d['intraday'] ?? null;
    $tgl = fmt_date((int)strtotime(($d['priceDate'] ?? 'now') . ' 12:00'));
    return $it ? "Harga sementara pukul " . h((string)($it['wib'] ?? '')) . " WIB · sinyal dari penutupan $tgl"
        : "Data: penutupan $tgl";
}
function scr_filter_text(array $pf): string {
    $a = [['L' => 'Likuid', 'LK' => 'Likuid + kurang likuid', 'ALL' => 'Semua saham'][$pf['liq']]];
    if ($pf['syr']) $a[] = 'hanya syariah';
    if ($pf['nohsc']) $a[] = 'tanpa HSC';
    $a[] = $pf['sec'] !== '' ? (SCR_SEC[$pf['sec']] ?? $pf['sec']) : 'semua sektor';
    return implode(' · ', $a);
}
function scr_btn(string $t, string $cb): array { return ['text' => $t, 'callback_data' => $cb]; }

// ---------- layar
function scr_menu(array $ctx, array $pf): array {
    $d = scr_data();
    if (!$d) return ['Data screener belum tersedia di server. Coba lagi setelah pembaruan data berikutnya.', [[scr_btn('🔄 Coba lagi', 's:menu')]]];
    $rows = scr_rows($d, $pf); $mk = $d['market'] ?? [];
    $cnt = []; foreach (SCR_ORDER as $mid) $cnt[$mid] = count(scr_hits($rows, $mid));
    $pas = scr_pas(); $np = 0;
    if ($pas) { $ok = array_flip(array_map(function ($o) { return $o['ticker']; }, $rows)); foreach ($pas['now'] as $x) if (isset($ok[$x['t'] ?? ''])) $np++; }
    $t = "🔎 <b>Screening BEI</b>\n" . scr_head($d) . "\nIHSG: <b>" . (!empty($mk['ok']) ? 'naik ✅' : 'tertekan ⚠️ (CAN SLIM tidak membeli)') . "</b>\n"
        . "\nSaringan: " . h(scr_filter_text($pf)) . "\n\nAngka di tombol = jumlah saham yang " . scr_label($ctx) . ". Pilih metode:";
    $b = function (string $mid) use ($cnt) { return scr_btn(SCR_ICON[$mid] . ' ' . SCR_NAME[$mid] . ' (' . $cnt[$mid] . ')', "s:m:$mid:0"); };
    $kb = [[scr_btn('🟢 Di area beli (' . $np . ')', 's:pas')]];
    for ($i = 0; $i < count(SCR_ORDER); $i += 2) $kb[] = [$b(SCR_ORDER[$i]), $b(SCR_ORDER[$i + 1])];
    $kb[] = [scr_btn('⭐ Watchlist', 's:w'), scr_btn('⚙️ Saringan', 's:f')];
    if (!empty($ctx['admin'])) $kb[] = [scr_btn('🛠️ Panel pengelola', 'a:home')];
    return [$t, $kb];
}

function scr_list(array $ctx, array $pf, string $mid, int $pg): array {
    $d = scr_data(); if (!$d || !isset(SCR_NAME[$mid])) return scr_menu($ctx, $pf);
    $hits = scr_hits(scr_rows($d, $pf), $mid);
    $n = count($hits); $pages = max(1, (int)ceil($n / SCR_PAGE)); $pg = max(0, min($pg, $pages - 1));
    $t = SCR_ICON[$mid] . ' <b>' . SCR_NAME[$mid] . "</b>: $n saham " . scr_label($ctx) . "\n<i>" . h(scr_filter_text($pf)) . "</i>\n";
    if (!$n) $t .= "\nBelum ada saham yang " . scr_label($ctx) . " dengan saringan ini. Coba longgarkan lewat ⚙️ Saringan.";
    $kb = []; $row = []; $hsc = false;
    foreach (array_slice($hits, $pg * SCR_PAGE, SCR_PAGE) as $i => $o) {
        $st = $o['m'][$mid]; $hsc = $hsc || !empty($o['hsc']);
        $bp = $st['bp'] ?? (($st['s'] ?? '') === 'buy' ? ($st['lv']['buy'] ?? null) : null) ?? $o['price'];
        $t .= "\n" . ($pg * SCR_PAGE + $i + 1) . '. <b>' . h($o['ticker']) . '</b>' . h(scr_badges($o))
            . "\n    beli ±" . scr_rp($bp) . ' · ' . h(scr_plan($mid, $st))
            . (!empty($st['rs']) ? "\n    <i>" . h((string)$st['rs']) . '</i>' : '');
        $row[] = scr_btn($o['ticker'], "s:d:{$o['ticker']}:$mid:$pg");
        if (count($row) === 4) { $kb[] = $row; $row = []; }
    }
    if ($row) $kb[] = $row;
    $nav = [scr_btn('◀️ Menu', 's:menu')];
    if ($pg > 0) $nav[] = scr_btn('⬅️', "s:m:$mid:" . ($pg - 1));
    if ($pg < $pages - 1) $nav[] = scr_btn('Berikutnya ➡️ (' . ($pg + 2) . "/$pages)", "s:m:$mid:" . ($pg + 1));
    $kb[] = $nav;
    return [$t . ($n ? "\n" . scr_note($ctx, $hsc) : ''), $kb];
}

function scr_pas_view(array $ctx, array $pf): array {
    $d = scr_data(); $p = scr_pas();
    if (!$d || !$p) return ['Daftar Di area beli belum tersedia.', [[scr_btn('◀️ Menu', 's:menu')]]];
    $by = []; foreach (scr_rows($d, $pf) as $o) $by[$o['ticker']] = $o;
    $list = array_values(array_filter($p['now'], function ($x) use ($by) { return isset($by[$x['t'] ?? '']); }));
    $t = '🟢 <b>Di area beli</b>: ' . count($list) . " saham\n<i>Lolos penilaian metode, harga dekat zona support, untung:rugi cukup, dan pasar tidak lesu. Penutupan "
        . h(fmt_date((int)strtotime(($p['date'] ?? 'now') . ' 12:00'))) . "</i>\n";
    if (!$list) $t .= "\nBelum ada saham di area beli" . (($p['regime'] ?? '') === 'tertekan' ? ' (pasar sedang lesu, sinyal ditunda)' : '') . '.';
    $kb = []; $row = []; $hsc = false;
    foreach (array_slice($list, 0, 12) as $i => $x) {
        $o = $by[$x['t']]; $hsc = $hsc || !empty($o['hsc']);
        $t .= "\n" . ($i + 1) . '. <b>' . h($x['t']) . '</b>' . h(scr_badges($o)) . "\n    masuk ±" . scr_rp($x['e'] ?? $x['p'] ?? null)
            . ' · batas rugi ' . scr_rp($x['s'] ?? null) . (!empty($x['g']) ? ' · target ' . scr_rp($x['g']) : '')
            . (!empty($x['m']) ? "\n    <i>" . h(implode(', ', array_slice($x['m'], 0, 2))) . '</i>' : '');
        $row[] = scr_btn($x['t'], "s:d:{$x['t']}:pas:0");
        if (count($row) === 4) { $kb[] = $row; $row = []; }
    }
    if ($row) $kb[] = $row;
    $kb[] = [scr_btn('◀️ Menu', 's:menu'), ['text' => '📊 Buka di ChartFlow', 'url' => SCR_SITE . '/app/id/#pas']];
    return [$t . ($list ? "\n" . scr_note($ctx, $hsc) : ''), $kb];
}

function scr_stars(array $ctx): array {
    if (!$ctx['code']) return [];
    $f = user_file($ctx['code']);
    $u = is_file($f) ? json_decode((string)file_get_contents($f), true) : [];
    $s = json_decode((string)($u['data']['si.star'] ?? '[]'), true);
    return is_array($s) ? array_values(array_filter($s, 'is_string')) : [];
}
function scr_star_toggle(array $ctx, string $tk): void {
    if (!$ctx['code']) return;
    $f = user_file($ctx['code']);
    if (!is_dir(dirname($f))) mkdir(dirname($f), 0750, true);
    $fh = fopen($f, 'c+'); flock($fh, LOCK_EX);
    $u = json_decode((string)stream_get_contents($fh), true) ?: [];
    $s = json_decode((string)($u['data']['si.star'] ?? '[]'), true); if (!is_array($s)) $s = [];
    $s = in_array($tk, $s, true) ? array_values(array_diff($s, [$tk])) : array_merge($s, [$tk]);
    $u['data']['si.star'] = json_encode($s); $u['t'] = now();
    ftruncate($fh, 0); rewind($fh); fwrite($fh, json_encode($u, JSON_UNESCAPED_UNICODE)); fflush($fh); flock($fh, LOCK_UN); fclose($fh);
}

function scr_watch(array $ctx): array {
    if (!$ctx['code']) return ["⭐ Watchlist tersimpan per kode akses. Hubungkan Telegram ini ke kode Anda dulu: buka " . SCR_SITE . ", masuk, lalu 🔔 Alarm → <b>Hubungkan Telegram</b>.", [[scr_btn('◀️ Menu', 's:menu')]]];
    $d = scr_data(); $by = []; foreach ($d['stocks'] ?? [] as $o) $by[$o['ticker']] = $o;
    $s = array_values(array_filter(scr_stars($ctx), function ($t) use ($by) { return isset($by[$t]); }));
    $t = '⭐ <b>Watchlist</b>: ' . count($s) . " saham\n";
    if (!$s) $t .= "\nBelum ada. Tandai saham dengan ⭐ di website atau di detail saham di sini.";
    $kb = []; $row = [];
    foreach (array_slice($s, 0, 20) as $tk) {
        $o = $by[$tk]; $ok = array_values(array_filter(SCR_ORDER, function ($m) use ($o) { return scr_layak($o, $m); }));
        $t .= "\n<b>" . h($tk) . '</b>' . h(scr_badges($o)) . ' ' . scr_rp($o['price'] ?? null)
            . (isset($o['chg1d']) ? ' (' . ($o['chg1d'] >= 0 ? '+' : '') . scr_num($o['chg1d']) . '%)' : '')
            . ($ok ? "\n    🟢 " . h(implode(', ', array_map(function ($m) { return SCR_NAME[$m]; }, $ok))) : '');
        $row[] = scr_btn($tk, "s:d:$tk:w:0");
        if (count($row) === 4) { $kb[] = $row; $row = []; }
    }
    if ($row) $kb[] = $row;
    $kb[] = [scr_btn('◀️ Menu', 's:menu')];
    return [$t, $kb];
}

function scr_detail(array $ctx, string $tk, string $back = 'menu', int $pg = 0): ?array {
    $d = scr_data(); if (!$d) return null;
    $o = null; foreach ($d['stocks'] as $x) if ($x['ticker'] === $tk) { $o = $x; break; }
    if (!$o) return null;
    $t = '<b>' . h($tk) . '</b> · ' . h((string)($o['company'] ?? '')) . h(scr_badges($o)) . "\n" . scr_rp($o['price'] ?? null)
        . (isset($o['chg1d']) ? ' (' . ($o['chg1d'] >= 0 ? '+' : '') . scr_num($o['chg1d']) . '%)' : '')
        . (!empty($o['sector']) ? ' · ' . h(SCR_SEC[$o['sector']] ?? $o['sector']) : '') . "\n\n<b>Status 8 metode</b>";
    foreach (SCR_ORDER as $mid) {
        $st = $o['m'][$mid] ?? []; $s = $st['s'] ?? 'na';
        if (scr_layak($o, $mid)) $ic = '🟢 ' . scr_label($ctx);
        elseif ($s === 'hold') $ic = '🔵 tahan bila sudah punya';
        elseif ($s === 'sell') $ic = '🔴 sinyal jual/hindari';
        elseif ($s === 'na') $ic = '⚫ data kurang';
        else $ic = '⚪ belum memenuhi';
        $t .= "\n" . SCR_ICON[$mid] . ' ' . SCR_NAME[$mid] . ': ' . $ic . (scr_layak($o, $mid) ? ' · ' . h(scr_plan($mid, $st)) : '');
    }
    $t .= "\n\n<b>Ringkas</b>\nP/E " . scr_num($o['pe'] ?? null) . ' · P/B ' . scr_num($o['pb'] ?? null) . ' · ROE ' . scr_num($o['roe'] ?? null) . '%'
        . ' · dividen ' . scr_num($o['div'] ?? null) . '%'
        . "\n" . (isset($o['sma200']) ? ($o['sma200'] >= 0 ? 'Di atas' : 'Di bawah') . ' SMA200 (' . scr_num($o['sma200']) . '%)' : 'SMA200 –')
        . ' · RSI(2) ' . scr_num($o['rsi2'] ?? null);
    if (!empty($o['hsc'])) $t .= "\n\n⚠️ Masuk daftar HSC BEI: dikeluarkan dari perhitungan IHSG, tetap bisa diperdagangkan; harga bisa bergerak tidak wajar.";
    $t .= "\n" . scr_note($ctx, false);
    $kb = [];
    $r = [['text' => '📊 Buka di ChartFlow', 'url' => SCR_SITE . '/app/id/']];
    if ($ctx['code']) $r[] = scr_btn(in_array($tk, scr_stars($ctx), true) ? '✩ Hapus dari watchlist' : '⭐ Watchlist', "s:st:$tk:$back:$pg");
    $kb[] = $r;
    $bk = $back === 'pas' ? ['◀️ Kembali ke Di area beli', 's:pas'] : ($back === 'w' ? ['◀️ Kembali ke Watchlist', 's:w']
        : (isset(SCR_NAME[$back]) ? ['◀️ Kembali ke ' . SCR_NAME[$back], "s:m:$back:$pg"] : ['◀️ Menu screening', 's:menu']));
    $kb[] = [scr_btn($bk[0], $bk[1])];
    return [$t, $kb];
}

function scr_filters(array $pf): array {
    $on = function (bool $b, string $t) { return ($b ? '✅ ' : '☐ ') . $t; };
    $t = "⚙️ <b>Saringan</b>\nBerlaku untuk semua daftar di bot ini dan diingat untuk berikutnya.\n\nSekarang: " . h(scr_filter_text($pf));
    $kb = [
        [scr_btn(($pf['liq'] === 'L' ? '● ' : '') . 'Likuid', 's:f:liq:L'), scr_btn(($pf['liq'] === 'LK' ? '● ' : '') . '+ Kurang likuid', 's:f:liq:LK'), scr_btn(($pf['liq'] === 'ALL' ? '● ' : '') . 'Semua', 's:f:liq:ALL')],
        [scr_btn($on($pf['syr'], 'Hanya syariah'), 's:f:syr'), scr_btn($on($pf['nohsc'], 'Tanpa HSC'), 's:f:hsc')],
        [scr_btn('🏷️ Sektor: ' . ($pf['sec'] !== '' ? (SCR_SEC[$pf['sec']] ?? $pf['sec']) : 'semua'), 's:f:sec'), scr_btn('✅ Selesai', 's:menu')],
    ];
    return [$t, $kb];
}
function scr_sectors(): array {
    $d = scr_data(); $s = [];
    foreach ($d['stocks'] ?? [] as $o) if (!empty($o['sector'])) $s[$o['sector']] = true;
    $s = array_keys($s); sort($s); return $s;
}
function scr_sector_menu(array $pf): array {
    $kb = [[scr_btn(($pf['sec'] === '' ? '● ' : '') . 'Semua sektor', 's:f:s:-')]]; $row = [];
    foreach (scr_sectors() as $i => $s) {
        $row[] = scr_btn(($pf['sec'] === $s ? '● ' : '') . (SCR_SEC[$s] ?? $s), "s:f:s:$i");
        if (count($row) === 2) { $kb[] = $row; $row = []; }
    }
    if ($row) $kb[] = $row;
    $kb[] = [scr_btn('◀️ Saringan', 's:f')];
    return ["🏷️ <b>Pilih sektor</b>", $kb];
}

// ---------- kirim
function scr_send($cid, array $v): void {
    tg('sendMessage', ['chat_id' => $cid, 'text' => $v[0], 'parse_mode' => 'HTML', 'disable_web_page_preview' => true,
        'reply_markup' => ['inline_keyboard' => $v[1]]]);
}
function scr_edit($cid, int $mid, array $v): void {
    $r = tg('editMessageText', ['chat_id' => $cid, 'message_id' => $mid, 'text' => $v[0], 'parse_mode' => 'HTML',
        'disable_web_page_preview' => true, 'reply_markup' => ['inline_keyboard' => $v[1]]]);
    // pesan lama (>48 jam) tidak bisa diedit: kirim baru
    if (is_array($r) && empty($r['ok']) && stripos((string)($r['description'] ?? ''), 'not modified') === false) scr_send($cid, $v);
}
function scr_denied($cid): void {
    tg('sendMessage', ['chat_id' => $cid, 'parse_mode' => 'HTML', 'disable_web_page_preview' => true,
        'text' => "Screening lewat bot hanya untuk pemilik kode akses ChartFlow yang aktif.\nHubungkan Telegram ini dulu: buka " . SCR_SITE . ", masuk, lalu 🔔 Alarm → <b>Hubungkan Telegram</b>. Setelah itu ketik /screen."]);
}

/** Pesan teks: /screen atau kode saham (mis. BBRI). Kembalikan true bila ditangani. */
function scr_handle_text(array $m): bool {
    $cid = $m['chat']['id'] ?? null; $txt = trim((string)($m['text'] ?? ''));
    if (!$cid || ($m['chat']['type'] ?? '') !== 'private') return false;
    $isScr = (bool)preg_match('#^/screen(@\w+)?$#i', $txt);
    // kode saham: huruf besar selalu dicari; huruf kecil hanya bila kodenya ada dan bukan kata sapaan biasa
    $isTk = (bool)preg_match('/^[A-Z]{4}$/', $txt);
    if (!$isTk && preg_match('/^[A-Za-z]{4}$/', $txt) && !in_array(strtolower($txt), ['halo', 'test', 'info', 'okey', 'siap', 'mana', 'help', 'menu', 'saya', 'kamu', 'bang', 'woke'], true)) {
        foreach ((scr_data() ?: ['stocks' => []])['stocks'] as $o) if ($o['ticker'] === strtoupper($txt)) { $isTk = true; break; }
    }
    if (!$isScr && !$isTk) return false;
    [$fh, $db] = db_open(); $ctx = scr_access($db, $cid); $pf = scr_prefs($db, $cid); db_close($fh);
    if (!$ctx) { scr_denied($cid); return true; }
    if ($isScr) { scr_send($cid, scr_menu($ctx, $pf)); return true; }
    $v = scr_detail($ctx, strtoupper($txt));
    scr_send($cid, $v ?: ['Kode <b>' . h(strtoupper($txt)) . '</b> tidak ada di data screener BEI.', [[scr_btn('🔎 Menu screening', 's:menu')]]]);
    return true;
}

/** Tombol dengan data "s:...". */
function scr_handle_callback(array $q): void {
    $cid = $q['message']['chat']['id'] ?? null; $msg = (int)($q['message']['message_id'] ?? 0);
    $p = explode(':', (string)($q['data'] ?? ''));
    $ans = function (string $t = '') use ($q) { tg('answerCallbackQuery', ['callback_query_id' => $q['id']] + ($t !== '' ? ['text' => $t] : [])); };
    [$fh, $db] = db_open(); $ctx = $cid ? scr_access($db, $cid) : null;
    if (!$ctx) { db_close($fh); $ans('Kode akses tidak aktif.'); if ($cid) scr_denied($cid); return; }
    $pf = scr_prefs($db, $cid); $a = $p[1] ?? 'menu';
    if ($a === 'f' && isset($p[2])) {   // ubah saringan
        if ($p[2] === 'liq' && in_array($p[3] ?? '', ['L', 'LK', 'ALL'], true)) $pf['liq'] = $p[3];
        elseif ($p[2] === 'syr') $pf['syr'] = !$pf['syr'];
        elseif ($p[2] === 'hsc') $pf['nohsc'] = !$pf['nohsc'];
        elseif ($p[2] === 's') { $all = scr_sectors(); $pf['sec'] = ($p[3] ?? '-') === '-' ? '' : (string)($all[(int)$p[3]] ?? ''); }
        $db['scr'][(string)$cid] = $pf; db_save($fh, $db);
    } else db_close($fh);
    if ($a === 'st' && isset($p[2])) { scr_star_toggle($ctx, $p[2]); $ans('Watchlist diperbarui'); }
    else $ans();
    switch ($a) {
        case 'm': $v = scr_list($ctx, $pf, (string)($p[2] ?? ''), (int)($p[3] ?? 0)); break;
        case 'pas': $v = scr_pas_view($ctx, $pf); break;
        case 'w': $v = scr_watch($ctx); break;
        case 'd': case 'st': $v = scr_detail($ctx, (string)($p[2] ?? ''), (string)($p[3] ?? 'menu'), (int)($p[4] ?? 0)) ?: scr_menu($ctx, $pf); break;
        case 'f': $v = (($p[2] ?? '') === 'sec') ? scr_sector_menu($pf) : scr_filters($pf); break;
        default: $v = scr_menu($ctx, $pf);
    }
    scr_edit($cid, $msg, $v);
}
