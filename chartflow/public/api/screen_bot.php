<?php
// Screening lewat bot Telegram dengan tombol (dipanggil dari tg.php): BEI, AS, dan Kripto.
// Hanya untuk chat pengelola dan pengguna yang sudah menghubungkan Telegram ke kode akses aktif
// (website → 🔔 Alarm → Hubungkan Telegram). Data dibaca dari salinan aplikasi: _appfiles/<id|us|kripto>/data.
// Data tombol (callback_data, maks 64 byte) selalu diawali "s:". Pasar aktif disimpan di saringan per chat.

const SCR_PAGE = 8;
const SCR_SITE = 'https://chartflow.my.id';
const SCR_MK = ['id' => '🇮🇩 BEI', 'us' => '🇺🇸 AS', 'kr' => '₿ Kripto'];
const SCR_DIR = ['id' => 'id', 'us' => 'us', 'kr' => 'kripto'];
const SCR_STAR = ['id' => 'si.star', 'us' => 'ss.star', 'kr' => 'kr.star'];
const SCR_ORDER = ['value', 'growth', 'quality', 'qvalue', 'dividend', 'canslim', 'momentum', 'swing'];
const SCR_NAME = ['value' => 'Value', 'growth' => 'Growth', 'quality' => 'Quality', 'qvalue' => 'Quality Value',
    'dividend' => 'Dividen', 'canslim' => 'CAN SLIM', 'momentum' => 'Momentum', 'swing' => 'Swing', 'mom90' => 'Momentum 90 hari'];
const SCR_ICON = ['value' => '💎', 'growth' => '🚀', 'quality' => '🏆', 'qvalue' => '🧪', 'dividend' => '💰',
    'canslim' => '📈', 'momentum' => '⚡', 'swing' => '🔁', 'mom90' => '⚡'];
const SCR_SEC = ['Industrials' => 'Industri', 'Consumer Cyclical' => 'Konsumen siklikal', 'Consumer Defensive' => 'Konsumen primer',
    'Financial Services' => 'Keuangan', 'Basic Materials' => 'Bahan baku', 'Real Estate' => 'Properti', 'Energy' => 'Energi',
    'Communication Services' => 'Komunikasi', 'Healthcare' => 'Kesehatan', 'Technology' => 'Teknologi', 'Utilities' => 'Utilitas',
    'Information Technology' => 'Teknologi', 'Financials' => 'Keuangan', 'Health Care' => 'Kesehatan',
    'Consumer Discretionary' => 'Konsumen siklikal', 'Consumer Staples' => 'Konsumen primer', 'Materials' => 'Bahan baku'];

// ---------- balasan cepat: satu panggilan Bot API dikirim sebagai jawaban webhook (tanpa koneksi keluar),
// sisanya (mis. answerCallbackQuery) dikirim setelah Telegram menerima jawaban.
$GLOBALS['TG_HOOK'] = null; $GLOBALS['TG_LATER'] = []; $GLOBALS['CB_OLD'] = false;
function tg_reply(string $method, array $p): void {
    if ($GLOBALS['TG_HOOK'] === null && defined('TG_WEBHOOK')) $GLOBALS['TG_HOOK'] = ['method' => $method] + $p;
    else tg($method, $p);
}
function tg_later(string $method, array $p): void {
    if (defined('TG_WEBHOOK') && $GLOBALS['TG_HOOK'] !== false) $GLOBALS['TG_LATER'][] = [$method, $p]; else tg($method, $p);
}
/** Kirim jawaban webhook sekarang dan lepaskan Telegram; panggilan berikutnya langsung ke Bot API. */
function tg_flush(): void {
    if ($GLOBALS['TG_HOOK'] === false) return;
    $r = $GLOBALS['TG_HOOK']; $GLOBALS['TG_HOOK'] = false;
    if (!headers_sent()) {
        if ($r) { header('Content-Type: application/json; charset=utf-8'); $out = json_encode($r, JSON_UNESCAPED_UNICODE); header('Content-Length: ' . strlen($out)); echo $out; }
        else header('Content-Length: 0');
        header('Connection: close');
    }
    ignore_user_abort(true); @ob_end_flush(); @flush();
    if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
    elseif (function_exists('litespeed_finish_request')) litespeed_finish_request();
    $later = $GLOBALS['TG_LATER']; $GLOBALS['TG_LATER'] = [];
    foreach ($later as $x) tg($x[0], $x[1]);
}

function scr_mk(string $m): string { return isset(SCR_MK[$m]) ? $m : 'id'; }
function scr_methods(string $mk): array { return $mk === 'kr' ? ['mom90'] : SCR_ORDER; }

/** Siapa yang boleh memakai: ['owner'=>bool, 'code'=>?string, 'admin'=>bool], atau null. */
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

/** Data pasar versi ringkas, disimpan sebagai file PHP (dibaca dari OPcache, jauh lebih cepat dari json_decode 2 MB). */
function scr_data(string $mk = 'id'): ?array {
    static $cache = [];
    $mk = scr_mk($mk);
    if (array_key_exists($mk, $cache)) return $cache[$mk];
    $src = __DIR__ . '/../_appfiles/' . SCR_DIR[$mk] . '/data/stocks.json';
    $dir = __DIR__ . '/../_data/scrc'; $cf = "$dir/$mk.php";
    $mt = is_file($src) ? (int)filemtime($src) : 0;
    if ($mt && is_file($cf)) { $c = @include $cf; if (is_array($c) && ($c['_mt'] ?? 0) === $mt && ($c['_v'] ?? 0) === 2) return $cache[$mk] = $c; }
    $d = $mt ? json_decode((string)file_get_contents($src), true) : null;
    if (!is_array($d) || empty($d['stocks'])) return $cache[$mk] = null;
    $keepO = ['ticker', 'company', 'sector', 'price', 'chg1d', 'liq', 'syariah', 'hsc', 'momRank', 'rs', 'rk90', 'perf90', 'perf1m', 'sma50', 'sma200',
        'rsi2', 'rsi14', 'pe', 'pb', 'roe', 'de', 'payout', 'div', 'idx', 'usd', 'dv', 'ff', 'ffRisk'];
    $keepM = ['s', 'lv', 'bp', 'p', 'rs', 'r'];
    $rows = [];
    foreach ($d['stocks'] as $o) {
        if (empty($o['ticker'])) continue;
        $x = array_intersect_key($o, array_flip($keepO));
        foreach (($o['m'] ?? []) as $k => $st) if (is_array($st)) $x['m'][$k] = array_intersect_key($st, array_flip($keepM));
        $rows[] = $x;
    }
    $c = ['_mt' => $mt, '_v' => 2, 'priceDate' => $d['priceDate'] ?? null, 'intraday' => $d['intraday'] ?? null, 'market' => $d['market'] ?? null,
        'lamp' => $d['lamp'] ?? null, 'mom' => array_intersect_key($d['mom'] ?? [], array_flip(['next', 'n', 'win', 'avg', 'med', 'cagr', 'dd', 'from', 'yearly'])), 'stocks' => $rows];
    if (!is_dir($dir)) @mkdir($dir, 0750, true);
    $tmp = "$cf." . getmypid();
    if (@file_put_contents($tmp, '<?php return ' . var_export($c, true) . ';') !== false) {
        @rename($tmp, $cf);
        if (function_exists('opcache_invalidate')) @opcache_invalidate($cf, true);
    }
    return $cache[$mk] = $c;
}
function scr_pas(string $mk = 'id'): ?array {
    $f = __DIR__ . '/../_appfiles/' . SCR_DIR[scr_mk($mk)] . '/data/pas.json';
    $p = is_file($f) ? json_decode((string)file_get_contents($f), true) : null;
    return is_array($p) && isset($p['now']) ? $p : null;
}
/** Daftar Di area beli terbaru untuk ditampilkan (widget, layar bot): pas_live.json dari harga jam bursa bila lebih baru
 *  dari pas.json (penutupan), supaya sama dengan aplikasi. Notifikasi & ringkasan harian tetap memakai scr_pas(). */
function scr_pas_live(string $mk = 'id'): ?array {
    $p = scr_pas($mk);
    $f = __DIR__ . '/../_appfiles/' . SCR_DIR[scr_mk($mk)] . '/data/pas_live.json';
    $l = is_file($f) ? json_decode((string)file_get_contents($f), true) : null;
    if (!is_array($l) || !isset($l['now']) || empty($l['at'])) return $p;
    return (!$p || strcmp((string)$l['at'], (string)($p['at'] ?? '')) > 0) ? $l : $p;
}
function scr_find(string $mk, string $tk): ?array {
    foreach ((scr_data($mk) ?: ['stocks' => []])['stocks'] as $o) if (($o['ticker'] ?? '') === $tk) return $o;
    return null;
}

function scr_prefs(array $db, $cid): array {
    $p = $db['scr'][(string)$cid] ?? [];
    return ['mk' => scr_mk((string)($p['mk'] ?? 'id')),
        'liq' => in_array($p['liq'] ?? '', ['L', 'LK', 'ALL'], true) ? $p['liq'] : 'L',
        'syr' => !empty($p['syr']), 'nohsc' => !empty($p['nohsc']), 'sec' => (string)($p['sec'] ?? '')];
}

function scr_px($v, string $mk = 'id'): string {
    if ($v === null || $v === '') return '–';
    $v = (float)$v;
    if ($mk === 'us') return '$' . number_format($v, 2, ',', '.');
    if ($mk === 'kr') { $d = $v >= 1000 ? 0 : ($v >= 10 ? 2 : ($v >= 1 ? 3 : 6)); $x = number_format($v, $d, ',', '.'); return 'Rp' . ($d ? rtrim(rtrim($x, '0'), ',') : $x); }
    return 'Rp' . number_format($v, 0, ',', '.');
}
function scr_rp($v): string { return scr_px($v, 'id'); }
function scr_num($v, int $d = 1): string { return $v === null ? '–' : number_format((float)$v, $d, ',', '.'); }
function scr_chg(array $o): string { return isset($o['chg1d']) ? ' (' . ($o['chg1d'] >= 0 ? '+' : '') . scr_num($o['chg1d']) . '%)' : ''; }

/** Sama dengan "Layak beli" di website dan layak() di scripts/notify_telegram.py; kripto: status beli Momentum 90 hari. */
function scr_layak(array $o, string $mid): bool {
    $st = $o['m'][$mid] ?? []; $s = $st['s'] ?? ''; $lv = $st['lv'] ?? []; $p = $o['price'] ?? null;
    if ($s === 'buy') return true;
    if ($mid === 'mom90' || $s !== 'hold' || !$p) return false;
    if ($mid === 'canslim') { $piv = $st['bp'] ?? ($lv['buy'] ?? null); return $piv && $p <= $piv * 1.05; }
    if ($mid === 'momentum') return ($o['momRank'] ?? 0) >= 90;
    if ($mid === 'swing') return !empty($st['p']);
    return !empty($st['p']) && (!isset($lv['buy']) || $lv['buy'] === null || $p <= $lv['buy']);
}

function scr_rows(array $d, array $pf): array {
    $mk = $pf['mk'];
    return array_values(array_filter($d['stocks'], function ($o) use ($pf, $mk) {
        if ($mk === 'id') {
            $l = $o['liq'] ?? 'T';
            if ($pf['liq'] === 'L' && $l !== 'L') return false;
            if ($pf['liq'] === 'LK' && $l === 'T') return false;
            if ($pf['syr'] && empty($o['syariah'])) return false;
            if ($pf['nohsc'] && !empty($o['hsc'])) return false;
        }
        if ($pf['sec'] !== '' && ($o['sector'] ?? '') !== $pf['sec']) return false;
        return true;
    }));
}
function scr_hits(array $rows, string $mid): array {
    $x = array_values(array_filter($rows, function ($o) use ($mid) { return scr_layak($o, $mid); }));
    usort($x, function ($a, $b) use ($mid) {
        if ($mid === 'mom90') return ($a['rk90'] ?? 999) <=> ($b['rk90'] ?? 999);
        $sa = ($a['m'][$mid]['s'] ?? '') === 'buy'; $sb = ($b['m'][$mid]['s'] ?? '') === 'buy';
        if ($sa !== $sb) return $sa ? -1 : 1;
        $k = $mid === 'momentum' ? 'momRank' : 'rs';
        return ($b[$k] ?? 0) <=> ($a[$k] ?? 0);
    });
    return $x;
}

function scr_badges(array $o): string {
    return (!empty($o['hsc']) ? ' ⚠️HSC' : (!empty($o['ffRisk']) ? ' ⚠️FF ' . (int)round((float)($o['ff'] ?? 0)) . '%' : '')) . (!empty($o['syariah']) ? ' ☪️' : '')
        . (($o['liq'] ?? 'L') === 'K' ? ' · kurang likuid' : (($o['liq'] ?? 'L') === 'T' ? ' · tidak likuid' : ''));
}
function scr_plan(string $mid, array $st, string $mk = 'id'): string {
    $lv = $st['lv'] ?? [];
    $px = function ($v) use ($mk) { return scr_px($v, $mk); };
    switch ($mid) {
        case 'canslim': return 'stop ' . $px($lv['stop'] ?? null) . ' · target ' . $px($lv['target'] ?? null);
        case 'swing': return 'keluar saat tutup > SMA5 (' . $px($lv['exit'] ?? null) . ')';
        case 'momentum': return 'tanpa stop, dicek tiap awal bulan';
        case 'value': return 'target ' . $px($lv['target'] ?? null) . ' atau 2 tahun';
        case 'growth': return 'jual ≥ ' . $px($lv['target'] ?? null) . ' (PEG 2)';
        case 'quality': return 'tahan selama kualitas terjaga';
        case 'qvalue': return 'uji coba, tanpa stop/target';
        case 'dividend': return 'tahan selama dividen aman';
        case 'mom90': return 'rotasi mingguan' . (!empty($lv['exit']) ? ', batas jual ' . $px($lv['exit']) : '');
    }
    return '';
}
function scr_label(array $ctx): string { return $ctx['owner'] ? 'layak beli' : 'memenuhi syarat beli'; }
function scr_note(array $ctx, bool $hsc, string $mk = 'id'): string {
    return "\n" . ($hsc ? "<i>⚠️HSC = kepemilikan terkonsentrasi tinggi, dikeluarkan dari IHSG; harga bisa bergerak tidak wajar.</i>\n" : '')
        . '<i>' . ($ctx['owner'] ? 'Hitungan otomatis, bukan nasihat keuangan pribadi.' : 'Informasi edukasi dari aturan metode, bukan ajakan membeli atau menjual.')
        . ($mk === 'kr' ? ' Kripto berisiko sangat tinggi.' : '') . '</i>';
}
function scr_date(?string $ymd): string { return fmt_date((int)strtotime(($ymd ?: 'now') . ' 12:00')); }
function scr_head(array $d, string $mk): string {
    $it = $d['intraday'] ?? null;
    if ($mk === 'kr') return 'Data: candle harian ' . scr_date($d['priceDate'] ?? null) . (is_array($it) && !empty($it['wib']) ? ' · harga pukul ' . h((string)$it['wib']) . ' WIB' : '');
    $tgl = scr_date($d['priceDate'] ?? null);
    return is_array($it) && !empty($it['wib']) ? "Harga sementara pukul " . h((string)$it['wib']) . " WIB · sinyal dari penutupan $tgl" : "Data: penutupan $tgl";
}
function scr_sec_name(string $s): string { return SCR_SEC[$s] ?? $s; }
function scr_filter_text(array $pf): string {
    $a = [];
    if ($pf['mk'] === 'id') {
        $a[] = ['L' => 'Likuid', 'LK' => 'Likuid + kurang likuid', 'ALL' => 'Semua saham'][$pf['liq']];
        if ($pf['syr']) $a[] = 'hanya syariah';
        if ($pf['nohsc']) $a[] = 'tanpa HSC';
    }
    $a[] = $pf['sec'] !== '' ? scr_sec_name($pf['sec']) : ($pf['mk'] === 'kr' ? 'semua kategori' : 'semua sektor');
    return implode(' · ', $a);
}
function scr_btn(string $t, string $cb): array { return ['text' => $t, 'callback_data' => $cb]; }
function scr_mk_row(string $cur): array {
    $r = []; foreach (SCR_MK as $m => $n) $r[] = scr_btn(($m === $cur ? '● ' : '') . $n, "s:mk:$m"); return $r;
}
function scr_unit(string $mk): string { return $mk === 'kr' ? 'koin' : 'saham'; }

// ---------- layar
function scr_menu(array $ctx, array $pf): array {
    $mk = $pf['mk']; $d = scr_data($mk);
    if (!$d) return ['Data screener ' . SCR_MK[$mk] . ' belum tersedia di server. Coba lagi setelah pembaruan data berikutnya.',
        [scr_mk_row($mk), [scr_btn('🔄 Coba lagi', 's:menu')]]];
    $rows = scr_rows($d, $pf);
    $cnt = []; foreach (scr_methods($mk) as $mid) $cnt[$mid] = count(scr_hits($rows, $mid));
    $pas = scr_pas_live($mk); $np = 0;
    if ($pas) { $ok = array_flip(array_map(function ($o) { return $o['ticker']; }, $rows)); foreach ($pas['now'] as $x) if (isset($ok[$x['t'] ?? ''])) $np++; }
    if ($mk === 'kr') {
        $L = $d['lamp'] ?? [];
        $mkt = 'Lampu BTC: <b>' . (!empty($L['g50']) ? '🟢 hijau' : '🔴 merah (Momentum 90 hari tidak membeli)') . '</b>'
            . (isset($L['d50']) ? "\nBTC " . ($L['d50'] >= 0 ? '+' : '') . scr_num($L['d50']) . '% dari rata-rata 50 hari' : '')
            . (!empty($d['mom']['next']) ? "\nRotasi berikutnya: " . scr_date($d['mom']['next']) : '');
    } else {
        $mkd = $d['market'] ?? [];
        $mkt = ($mk === 'us' ? 'S&amp;P 500' : 'IHSG') . ': <b>' . (!empty($mkd['ok']) ? 'naik ✅' : 'tertekan ⚠️ (CAN SLIM tidak membeli)') . '</b>';
    }
    $t = '🔎 <b>Screening ' . SCR_MK[$mk] . "</b>\n" . scr_head($d, $mk) . "\n$mkt\n\nSaringan: " . h(scr_filter_text($pf))
        . "\n\nAngka di tombol = jumlah " . scr_unit($mk) . ' yang ' . scr_label($ctx) . '. Pilih:';
    $kb = [scr_mk_row($mk), [scr_btn('🟢 Di area beli (' . $np . ')', 's:pas')]];
    if ($mk === 'kr') {
        $kb[] = [scr_btn('⚡ Momentum 90 hari (' . $cnt['mom90'] . ')', 's:m:mom90:0'), scr_btn('🏅 Peringkat 90 hari', 's:rk:0')];
    } else {
        $b = function (string $mid) use ($cnt) { return scr_btn(SCR_ICON[$mid] . ' ' . SCR_NAME[$mid] . ' (' . $cnt[$mid] . ')', "s:m:$mid:0"); };
        for ($i = 0; $i < count(SCR_ORDER); $i += 2) $kb[] = [$b(SCR_ORDER[$i]), $b(SCR_ORDER[$i + 1])];
    }
    $kb[] = [scr_btn('⭐ Watchlist', 's:w'), scr_btn('💼 Portofolio', 's:pf')];
    $kb[] = [scr_btn('🔔 Alarm saya', 's:al'), scr_btn('📉 Rekam jejak', 's:rj')];
    if ($mk === 'kr') $kb[] = [scr_btn('🫧 Tanya Flo', 's:fl'), scr_btn('⚙️ Saringan', 's:f')];
    else $kb[] = [scr_btn('📅 Dividen', 's:dv')];
    if ($mk !== 'kr') $kb[count($kb) - 1] = [scr_btn('📅 Dividen', 's:dv'), scr_btn('🫧 Tanya Flo', 's:fl')];
    if ($mk !== 'kr') $kb[] = [scr_btn('⚙️ Saringan', 's:f')];
    if ($ctx['code']) $kb[] = [scr_btn('🔔 Notifikasi', 's:nt')];
    if (!empty($ctx['admin'])) $kb[] = [scr_btn('🛠️ Panel pengelola', 'a:home')];
    return [$t, $kb];
}

/** Tombol kode (4 per baris) yang membuka detail. */
function scr_page_kb(array $tickers, string $mk, string $back, int $pg): array {
    $kb = []; $row = [];
    foreach ($tickers as $tk) {
        $row[] = scr_btn($tk, "s:d:$mk:$tk:$back:$pg");
        if (count($row) === 4) { $kb[] = $row; $row = []; }
    }
    if ($row) $kb[] = $row;
    return $kb;
}
function scr_nav(string $cb, int $pg, int $pages): array {
    $nav = [scr_btn('◀️ Menu', 's:menu')];
    if ($pg > 0) $nav[] = scr_btn('⬅️', $cb . ($pg - 1));
    if ($pg < $pages - 1) $nav[] = scr_btn('Berikutnya ➡️ (' . ($pg + 2) . "/$pages)", $cb . ($pg + 1));
    return $nav;
}

function scr_list(array $ctx, array $pf, string $mid, int $pg): array {
    $mk = $pf['mk']; $d = scr_data($mk);
    if (!$d || !in_array($mid, scr_methods($mk), true)) return scr_menu($ctx, $pf);
    $hits = scr_hits(scr_rows($d, $pf), $mid);
    $n = count($hits); $pages = max(1, (int)ceil($n / SCR_PAGE)); $pg = max(0, min($pg, $pages - 1));
    $u = scr_unit($mk);
    $t = SCR_ICON[$mid] . ' <b>' . SCR_NAME[$mid] . '</b> · ' . SCR_MK[$mk] . ": $n $u " . scr_label($ctx) . "\n<i>" . h(scr_filter_text($pf)) . "</i>\n";
    if (!$n) $t .= "\nBelum ada $u yang " . scr_label($ctx) . ($mk === 'kr' && empty(($d['lamp'] ?? [])['g50']) ? ' (Lampu BTC merah)' : ' dengan saringan ini. Coba longgarkan lewat ⚙️ Saringan') . '.';
    $hsc = false; $tks = [];
    foreach (array_slice($hits, $pg * SCR_PAGE, SCR_PAGE) as $i => $o) {
        $st = $o['m'][$mid]; $hsc = $hsc || !empty($o['hsc']); $tks[] = $o['ticker'];
        $bp = $st['bp'] ?? (($st['s'] ?? '') === 'buy' ? ($st['lv']['buy'] ?? null) : null) ?? $o['price'];
        $t .= "\n" . ($pg * SCR_PAGE + $i + 1) . '. <b>' . h($o['ticker']) . '</b>' . h(scr_badges($o))
            . ($mk === 'kr' && isset($o['rk90']) ? ' · #' . (int)$o['rk90'] . ' 90 hari' : '')
            . "\n    beli ±" . scr_px($bp, $mk) . ' · ' . h(scr_plan($mid, $st, $mk))
            . (!empty($st['rs']) ? "\n    <i>" . h((string)$st['rs']) . '</i>' : '');
    }
    $kb = scr_page_kb($tks, $mk, $mid, $pg);
    $kb[] = scr_nav("s:m:$mid:", $pg, $pages);
    return [$t . ($n ? "\n" . scr_note($ctx, $hsc, $mk) : ''), $kb];
}

/** Kripto: semua koin menurut peringkat kenaikan 90 hari. */
function scr_rank(array $ctx, array $pf, int $pg): array {
    $d = scr_data('kr'); if (!$d) return scr_menu($ctx, $pf);
    $rows = scr_rows($d, $pf);
    usort($rows, function ($a, $b) { return ($a['rk90'] ?? 999) <=> ($b['rk90'] ?? 999); });
    $n = count($rows); $pages = max(1, (int)ceil($n / SCR_PAGE)); $pg = max(0, min($pg, $pages - 1));
    $t = "🏅 <b>Peringkat kenaikan 90 hari</b> · ₿ Kripto ($n koin)\n<i>" . h(scr_filter_text($pf)) . "</i>\n"; $tks = [];
    foreach (array_slice($rows, $pg * SCR_PAGE, SCR_PAGE) as $o) {
        $tks[] = $o['ticker']; $s = $o['m']['mom90']['s'] ?? '';
        $t .= "\n#" . (int)($o['rk90'] ?? 0) . ' <b>' . h($o['ticker']) . '</b> ' . scr_px($o['price'] ?? null, 'kr') . scr_chg($o)
            . "\n    90 hari " . (isset($o['perf90']) ? ($o['perf90'] >= 0 ? '+' : '') . scr_num($o['perf90']) . '%' : '–')
            . ($s === 'buy' ? ' · 🟢 ' . scr_label($ctx) : ($s === 'hold' ? ' · 🔵 dipegang' : ''));
    }
    $kb = scr_page_kb($tks, 'kr', 'rk', $pg);
    $kb[] = scr_nav('s:rk:', $pg, $pages);
    return [$t . "\n" . scr_note($ctx, false, 'kr'), $kb];
}

function scr_pas_view(array $ctx, array $pf): array {
    $mk = $pf['mk']; $d = scr_data($mk); $p = scr_pas_live($mk);
    if (!$d || !$p) return ['Daftar Di area beli ' . SCR_MK[$mk] . ' belum tersedia.', [[scr_btn('◀️ Menu', 's:menu')]]];
    $by = []; foreach (scr_rows($d, $pf) as $o) $by[$o['ticker']] = $o;
    $list = array_values(array_filter($p['now'], function ($x) use ($by) { return isset($by[$x['t'] ?? '']); }));
    $u = scr_unit($mk);
    $why = $mk === 'kr' ? 'Memenuhi syarat Momentum 90 hari saat Lampu BTC hijau' : 'Lolos penilaian metode, harga dekat zona support, untung:rugi cukup, dan pasar tidak lesu';
    $t = '🟢 <b>Di area beli</b> · ' . SCR_MK[$mk] . ': ' . count($list) . " $u\n<i>$why. Data " . h(scr_date($p['date'] ?? null)) . (!empty($p['intraday']) ? ' + harga jam bursa (sementara)' : '') . "</i>\n";
    if (!$list) $t .= "\nBelum ada $u di area beli" . (($p['regime'] ?? '') === 'tertekan' ? ' (pasar sedang lesu, sinyal ditunda)' : ($mk === 'kr' && empty(($p['lamp'] ?? [])['g50']) ? ' (Lampu BTC merah)' : '')) . '.';
    $hsc = false; $tks = [];
    foreach (array_slice($list, 0, 12) as $i => $x) {
        $o = $by[$x['t']]; $hsc = $hsc || !empty($o['hsc']); $tks[] = $x['t'];
        if ($mk === 'kr') {
            $t .= "\n" . ($i + 1) . '. <b>' . h($x['t']) . '</b> ' . scr_px($x['p'] ?? null, 'kr')
                . (isset($x['r']) ? ' · #' . (int)$x['r'] : '') . (isset($x['x']) ? ' · batas jual ' . scr_px($x['x'], 'kr') : '');
        } else {
            $t .= "\n" . ($i + 1) . '. <b>' . h($x['t']) . '</b>' . h(scr_badges($o)) . "\n    masuk ±" . scr_px($x['e'] ?? $x['p'] ?? null, $mk)
                . ' · batas rugi ' . scr_px($x['s'] ?? null, $mk) . (!empty($x['g']) ? ' · target ' . scr_px($x['g'], $mk) : '')
                . (!empty($x['m']) ? "\n    <i>" . h(implode(', ', array_slice($x['m'], 0, 2))) . '</i>' : '');
        }
    }
    $kb = scr_page_kb($tks, $mk, 'pas', 0);
    $kb[] = [scr_btn('◀️ Menu', 's:menu'), ['text' => '📊 Buka di ChartFlow', 'url' => SCR_SITE . '/app/' . SCR_DIR[$mk] . '/#pas']];
    return [$t . ($list ? "\n" . scr_note($ctx, $hsc, $mk) : ''), $kb];
}

function scr_stars(array $ctx, string $mk): array {
    if (!$ctx['code']) return [];
    $f = user_file($ctx['code']);
    $u = is_file($f) ? json_decode((string)file_get_contents($f), true) : [];
    $s = json_decode((string)($u['data'][SCR_STAR[$mk]] ?? '[]'), true);
    return is_array($s) ? array_values(array_filter($s, 'is_string')) : [];
}
function scr_star_toggle(array $ctx, string $mk, string $tk): void {
    if (!$ctx['code']) return;
    $f = user_file($ctx['code']); $key = SCR_STAR[$mk];
    if (!is_dir(dirname($f))) mkdir(dirname($f), 0750, true);
    $fh = fopen($f, 'c+'); flock($fh, LOCK_EX);
    $u = json_decode((string)stream_get_contents($fh), true) ?: [];
    $s = json_decode((string)($u['data'][$key] ?? '[]'), true); if (!is_array($s)) $s = [];
    $on = !in_array($tk, $s, true);
    $s = $on ? array_merge($s, [$tk]) : array_values(array_diff($s, [$tk]));
    $u['data'][$key] = json_encode($s); $u['t'] = now();
    if (function_exists('more_bot_log')) more_bot_log($u, ['k' => $key, 'kind' => 'star', 'tk' => $tk, 'on' => $on]);
    ftruncate($fh, 0); rewind($fh); fwrite($fh, json_encode($u, JSON_UNESCAPED_UNICODE)); fflush($fh); flock($fh, LOCK_UN); fclose($fh);
}

function scr_watch(array $ctx, array $pf): array {
    $mk = $pf['mk'];
    if (!$ctx['code']) return ["⭐ Watchlist tersimpan per kode akses. Hubungkan Telegram ini ke kode Anda dulu: buka " . SCR_SITE . ", masuk, lalu 🔔 Alarm → <b>Hubungkan Telegram</b>.", [[scr_btn('◀️ Menu', 's:menu')]]];
    $by = []; foreach ((scr_data($mk) ?: ['stocks' => []])['stocks'] as $o) $by[$o['ticker']] = $o;
    $s = array_values(array_filter(scr_stars($ctx, $mk), function ($t) use ($by) { return isset($by[$t]); }));
    $t = '⭐ <b>Watchlist</b> · ' . SCR_MK[$mk] . ': ' . count($s) . ' ' . scr_unit($mk) . "\n";
    if (!$s) $t .= "\nBelum ada. Tandai dengan ⭐ di website atau di detail " . scr_unit($mk) . ' di sini.';
    foreach (array_slice($s, 0, 20) as $tk) {
        $o = $by[$tk]; $ok = array_values(array_filter(scr_methods($mk), function ($m) use ($o) { return scr_layak($o, $m); }));
        $t .= "\n<b>" . h($tk) . '</b>' . h(scr_badges($o)) . ' ' . scr_px($o['price'] ?? null, $mk) . scr_chg($o)
            . ($ok ? "\n    🟢 " . h(implode(', ', array_map(function ($m) { return SCR_NAME[$m]; }, $ok))) : '');
    }
    $kb = scr_page_kb(array_slice($s, 0, 20), $mk, 'w', 0);
    $kb[] = [scr_btn('◀️ Menu', 's:menu')];
    return [$t, $kb];
}

function scr_detail(array $ctx, string $mk, string $tk, string $back = 'menu', int $pg = 0): ?array {
    $mk = scr_mk($mk); $o = scr_find($mk, $tk);
    if (!$o) return null;
    $t = '<b>' . h($tk) . '</b> · ' . h((string)($o['company'] ?? '')) . h(scr_badges($o)) . ' · ' . SCR_MK[$mk] . "\n"
        . scr_px($o['price'] ?? null, $mk) . scr_chg($o) . (!empty($o['sector']) ? ' · ' . h(scr_sec_name((string)$o['sector'])) : '');
    if ($mk === 'kr') {
        $st = $o['m']['mom90'] ?? []; $s = $st['s'] ?? 'na';
        $t .= "\n\n<b>Momentum 90 hari</b>: " . (scr_layak($o, 'mom90') ? '🟢 ' . scr_label($ctx) : ($s === 'hold' ? '🔵 dipegang' : ($s === 'sell' ? '🔴 sinyal jual' : ($s === 'na' ? '⚫ tidak dihitung' : '⚪ belum memenuhi'))))
            . (!empty($st['r']) ? "\n<i>" . h((string)$st['r']) . '</i>' : '')
            . "\n\n<b>Ringkas</b>\nPeringkat 90 hari #" . (int)($o['rk90'] ?? 0) . ' · 90 hari ' . scr_num($o['perf90'] ?? null) . '% · 1 bulan ' . scr_num($o['perf1m'] ?? null) . '%'
            . "\n" . (isset($o['sma50']) ? ($o['sma50'] >= 0 ? 'Di atas' : 'Di bawah') . ' rata-rata 50 hari (' . scr_num($o['sma50']) . '%) · ' : '')
            . 'RSI14 ' . scr_num($o['rsi14'] ?? null)
            . (isset($o['usd']) ? "\nHarga dunia ±$" . number_format((float)$o['usd'], $o['usd'] >= 1 ? 2 : 6, ',', '.') : '');
    } else {
        $t .= "\n\n<b>Status 8 metode</b>";
        foreach (SCR_ORDER as $mid) {
            $st = $o['m'][$mid] ?? []; $s = $st['s'] ?? 'na'; $ly = scr_layak($o, $mid);
            $ic = $ly ? '🟢 ' . scr_label($ctx) : ($s === 'hold' ? '🔵 tahan bila sudah punya' : ($s === 'sell' ? '🔴 sinyal jual/hindari' : ($s === 'na' ? '⚫ data kurang' : '⚪ belum memenuhi')));
            $t .= "\n" . SCR_ICON[$mid] . ' ' . SCR_NAME[$mid] . ': ' . $ic . ($ly ? ' · ' . h(scr_plan($mid, $st, $mk)) : '');
        }
        $t .= "\n\n<b>Ringkas</b>\nP/E " . scr_num($o['pe'] ?? null) . ' · P/B ' . scr_num($o['pb'] ?? null) . ' · ROE ' . scr_num($o['roe'] ?? null) . '%'
            . ' · dividen ' . scr_num($o['div'] ?? null) . '%'
            . "\n" . (isset($o['sma200']) ? ($o['sma200'] >= 0 ? 'Di atas' : 'Di bawah') . ' SMA200 (' . scr_num($o['sma200']) . '%)' : 'SMA200 –')
            . ' · RSI(2) ' . scr_num($o['rsi2'] ?? null);
        if ($mk === 'us' && !empty($o['idx'])) $t .= "\nIndeks: " . h(implode(', ', array_map(function ($x) { return $x === 'SP500' ? 'S&P 500' : ($x === 'NDX' ? 'Nasdaq-100' : $x); }, $o['idx'])));
        if (!empty($o['hsc'])) $t .= "\n\n⚠️ Masuk daftar HSC BEI: dikeluarkan dari perhitungan IHSG, tetap bisa diperdagangkan; harga bisa bergerak tidak wajar.";
        elseif (!empty($o['ffRisk'])) $t .= "\n\n⚠️ Free float hanya ±" . scr_num($o['ff'] ?? null) . '% (perkiraan data Yahoo): kepemilikan sangat terpusat, berisiko masuk daftar HSC dan dikeluarkan dari IHSG.';
    }
    $t .= "\n" . scr_note($ctx, false, $mk);
    $r = [['text' => '📊 Buka di ChartFlow', 'url' => SCR_SITE . '/app/' . SCR_DIR[$mk] . '/#t=' . rawurlencode($tk)]];
    if ($ctx['code']) $r[] = scr_btn(in_array($tk, scr_stars($ctx, $mk), true) ? '✩ Hapus dari watchlist' : '⭐ Watchlist', "s:st:$mk:$tk:$back:$pg");
    $r2 = [];
    if ($ctx['code']) $r2[] = scr_btn('✅ Sudah beli', "s:b:$mk:$tk:$back:$pg");
    if ($ctx['code']) $r2[] = scr_btn('🔔 Alarm', "s:al:$mk:$tk:$back:$pg");
    $r2[] = scr_btn('📈 Grafik', "s:g:$mk:$tk");
    $r2[] = scr_btn('🫧 Tanya Flo', 's:fl');
    $bk = $back === 'pf' ? ['◀️ Kembali ke Portofolio', 's:pf'] : ($back === 'dv' ? ['◀️ Kembali ke Dividen', 's:dv'] : null);
    if ($bk) return [$t, [$r, $r2, [scr_btn($bk[0], $bk[1])]]];
    $bk = $back === 'pas' ? ['◀️ Kembali ke Di area beli', 's:pas'] : ($back === 'w' ? ['◀️ Kembali ke Watchlist', 's:w']
        : ($back === 'rk' ? ['◀️ Kembali ke peringkat', "s:rk:$pg"]
        : (isset(SCR_NAME[$back]) ? ['◀️ Kembali ke ' . SCR_NAME[$back], "s:m:$back:$pg"] : ['◀️ Menu screening', 's:menu'])));
    return [$t, [$r, $r2, [scr_btn($bk[0], $bk[1])]]];
}

function scr_filters(array $pf, ?array $db = null, ?array $ctx = null): array {
    $on = function (bool $b, string $t) { return ($b ? '✅ ' : '☐ ') . $t; };
    $t = '⚙️ <b>Saringan</b> · ' . SCR_MK[$pf['mk']] . "\nBerlaku untuk semua daftar di bot ini dan diingat untuk berikutnya.\n\nSekarang: " . h(scr_filter_text($pf));
    $kb = [];
    if ($pf['mk'] === 'id') {
        $kb[] = [scr_btn(($pf['liq'] === 'L' ? '● ' : '') . 'Likuid', 's:f:liq:L'), scr_btn(($pf['liq'] === 'LK' ? '● ' : '') . '+ Kurang likuid', 's:f:liq:LK'), scr_btn(($pf['liq'] === 'ALL' ? '● ' : '') . 'Semua', 's:f:liq:ALL')];
        $kb[] = [scr_btn($on($pf['syr'], 'Hanya syariah'), 's:f:syr'), scr_btn($on($pf['nohsc'], 'Tanpa HSC'), 's:f:hsc')];
    }
    $kb[] = [scr_btn('🏷️ ' . ($pf['mk'] === 'kr' ? 'Kategori' : 'Sektor') . ': ' . ($pf['sec'] !== '' ? scr_sec_name($pf['sec']) : 'semua'), 's:f:sec'), scr_btn('✅ Selesai', 's:menu')];
    return [$t, $kb];
}
function scr_sectors(string $mk): array {
    $s = [];
    foreach ((scr_data($mk) ?: ['stocks' => []])['stocks'] as $o) if (!empty($o['sector'])) $s[$o['sector']] = true;
    $s = array_keys($s); sort($s); return $s;
}
function scr_sector_menu(array $pf): array {
    $kb = [[scr_btn(($pf['sec'] === '' ? '● ' : '') . 'Semua', 's:f:s:-')]]; $row = [];
    foreach (scr_sectors($pf['mk']) as $i => $s) {
        $row[] = scr_btn(($pf['sec'] === $s ? '● ' : '') . scr_sec_name($s), "s:f:s:$i");
        if (count($row) === 2) { $kb[] = $row; $row = []; }
    }
    if ($row) $kb[] = $row;
    $kb[] = [scr_btn('◀️ Saringan', 's:f')];
    return ['🏷️ <b>Pilih ' . ($pf['mk'] === 'kr' ? 'kategori' : 'sektor') . '</b> · ' . SCR_MK[$pf['mk']], $kb];
}

// ---------- kirim
function scr_send($cid, array $v): void {
    tg_reply('sendMessage', ['chat_id' => $cid, 'text' => $v[0], 'parse_mode' => 'HTML', 'disable_web_page_preview' => true,
        'reply_markup' => ['inline_keyboard' => $v[1]]]);
}
function scr_edit($cid, int $mid, array $v): void {
    // pesan lebih dari ±48 jam tidak bisa diedit Telegram: kirim pesan baru
    if (!$mid || !empty($GLOBALS['CB_OLD'])) { scr_send($cid, $v); return; }
    tg_reply('editMessageText', ['chat_id' => $cid, 'message_id' => $mid, 'text' => $v[0], 'parse_mode' => 'HTML',
        'disable_web_page_preview' => true, 'reply_markup' => ['inline_keyboard' => $v[1]]]);
}
function scr_denied($cid): void {
    tg('sendMessage', ['chat_id' => $cid, 'parse_mode' => 'HTML', 'disable_web_page_preview' => true,
        'text' => "Screening lewat bot hanya untuk pemilik kode akses ChartFlow yang aktif.\nHubungkan Telegram ini dulu: buka " . SCR_SITE . ", masuk, lalu 🔔 Alarm → <b>Hubungkan Telegram</b>. Setelah itu ketik /screen."]);
}

/** Cari kode yang diketik: pasar aktif dulu, lalu pasar lain. Kembalikan [pasar, kode] atau null. */
function scr_lookup(string $txt, string $first): ?array {
    $tk = strtoupper($txt);
    foreach (array_unique(array_merge([$first], array_keys(SCR_MK))) as $mk) if (scr_find($mk, $tk)) return [$mk, $tk];
    return null;
}

/** Pesan teks: /screen atau kode saham/koin (mis. BBRI, AAPL, BTC). Kembalikan true bila ditangani. */
function scr_handle_text(array $m): bool {
    $cid = $m['chat']['id'] ?? null; $txt = trim((string)($m['text'] ?? ''));
    if (!$cid || ($m['chat']['type'] ?? '') !== 'private') return false;
    if (more_handle_wait($m)) return true;   // balasan harga alarm / pertanyaan Flo / /tanya
    $isScr = (bool)preg_match('#^/screen(@\w+)?$#i', $txt);
    if (!$isScr && !preg_match('/^[A-Za-z0-9][A-Za-z0-9.\-]{0,9}$/', $txt)) return false;
    // huruf kecil: abaikan kata sapaan umum supaya "halo" tidak dibaca sebagai kode saham
    if (!$isScr && $txt !== strtoupper($txt) && in_array(strtolower($txt), ['halo', 'hai', 'hi', 'hello', 'test', 'tes', 'info', 'ok', 'oke', 'okey', 'siap', 'mana', 'help', 'menu', 'saya', 'kamu', 'bang', 'ya', 'tidak', 'makasih', 'thanks', 'p', 'pagi', 'siang', 'sore', 'malam'], true)) return false;
    [$fh, $db] = db_open(); $ctx = scr_access($db, $cid); $pf = scr_prefs($db, $cid); db_close($fh);
    if ($isScr) { if (!$ctx) scr_denied($cid); else scr_send($cid, scr_menu($ctx, $pf)); return true; }
    $hit = scr_lookup($txt, $pf['mk']);
    if (!$hit) return false;   // bukan kode saham/koin: biarkan tg.php
    if (!$ctx) { scr_denied($cid); return true; }
    scr_send($cid, scr_detail($ctx, $hit[0], $hit[1]));
    return true;
}

/** Tombol dengan data "s:...". */
function scr_handle_callback(array $q): void {
    $cid = $q['message']['chat']['id'] ?? null; $msg = (int)($q['message']['message_id'] ?? 0);
    $p = explode(':', (string)($q['data'] ?? ''));
    $ans = function (string $t = '') use ($q) { tg_later('answerCallbackQuery', ['callback_query_id' => $q['id']] + ($t !== '' ? ['text' => $t] : [])); };
    [$fh, $db] = db_open(); $ctx = $cid ? scr_access($db, $cid) : null;
    if (!$ctx) { db_close($fh); $ans('Kode akses tidak aktif.'); if ($cid) scr_denied($cid); return; }
    $pf = scr_prefs($db, $cid); $a = $p[1] ?? 'menu'; $save = false;
    if (now() - (int)($db['scrseen'][(string)$cid] ?? 0) > 21600) { $db['scrseen'][(string)$cid] = now(); db_save($fh, $db); [$fh, $db] = db_open(); }   // untuk 📈 Statistik
    if (in_array($a, ['pf', 'dv', 'al', 'aa', 'ax', 'ah', 'fl', 'rq', 'b', 'bm', 'sj', 'nt', 'g', 'ai', 'ia', 'ix', 'rj'], true)) {   // bot_more.php
        db_close($fh);
        $v = more_callback($q, $p, $ctx, $pf, $cid, $ans);
        if ($v) scr_edit($cid, $msg, $v);
        return;
    }
    if ($a === 'mk') { $new = scr_mk((string)($p[2] ?? 'id')); if ($new !== $pf['mk']) { $pf['mk'] = $new; $pf['sec'] = ''; } $save = true; }
    if ($a === 'f' && isset($p[2])) {   // ubah saringan
        if ($p[2] === 'liq' && in_array($p[3] ?? '', ['L', 'LK', 'ALL'], true)) $pf['liq'] = $p[3];
        elseif ($p[2] === 'syr') $pf['syr'] = !$pf['syr'];
        elseif ($p[2] === 'hsc') $pf['nohsc'] = !$pf['nohsc'];
        elseif ($p[2] === 's') { $all = scr_sectors($pf['mk']); $pf['sec'] = ($p[3] ?? '-') === '-' ? '' : (string)($all[(int)$p[3]] ?? ''); }
        $save = true;
    }
    if ($save) { $db['scr'][(string)$cid] = $pf; db_save($fh, $db); } else db_close($fh);
    if ($a === 'st' && isset($p[3])) { scr_star_toggle($ctx, scr_mk((string)$p[2]), (string)$p[3]); $ans('Watchlist diperbarui'); }
    else $ans();
    switch ($a) {
        case 'm': $v = scr_list($ctx, $pf, (string)($p[2] ?? ''), (int)($p[3] ?? 0)); break;
        case 'rk': $pf['mk'] = 'kr'; $v = scr_rank($ctx, $pf, (int)($p[2] ?? 0)); break;
        case 'pas': $v = scr_pas_view($ctx, $pf); break;
        case 'w': if (isset($p[2])) $pf['mk'] = scr_mk((string)$p[2]); $v = scr_watch($ctx, $pf); break;
        case 'd': case 'st': $v = scr_detail($ctx, (string)($p[2] ?? 'id'), (string)($p[3] ?? ''), (string)($p[4] ?? 'menu'), (int)($p[5] ?? 0)) ?: scr_menu($ctx, $pf); break;
        case 'f': $v = (($p[2] ?? '') === 'sec') ? scr_sector_menu($pf) : scr_filters($pf, $db, $ctx); break;
        default: $v = scr_menu($ctx, $pf);
    }
    scr_edit($cid, $msg, $v);
}

require_once __DIR__ . '/bot_more.php';
require_once __DIR__ . '/bot_extra.php';
