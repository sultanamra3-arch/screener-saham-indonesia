<?php
// ChartFlow: pustaka bersama (kode akses, sesi, Telegram). PHP 7.4+.
declare(strict_types=1);
require __DIR__ . '/../_data/config.php'; // dibuat otomatis saat deploy: CF_BOT_TOKEN, CF_CHAT_ID, CF_HOOK_SECRET, CF_SALT

const CF_DB = __DIR__ . '/../_data/db.json';
const CF_DAYS = 30;          // masa berlaku kode bawaan
const CF_DEVICES = 2;        // perangkat per kode
const CF_DEVICES_OWNER = 3;  // akun pemilik (admin)

// akun pemilik: ditandai /pemilik atau terhubung ke chat Telegram admin
function is_owner(array $c): bool {
    return !empty($c['owner']) || (!empty($c['tg']) && (string)$c['tg'] === (string)CF_CHAT_ID);
}
function max_devices(array $c): int {
    $n = (int)($c['devices'] ?? CF_DEVICES);
    return is_owner($c) ? max($n, CF_DEVICES_OWNER) : $n;
}
const CF_COOKIE = 'cf_sess';

function db_open(): array {
    $fh = fopen(CF_DB, 'c+');
    flock($fh, LOCK_EX);
    $raw = stream_get_contents($fh);
    $db = $raw ? json_decode($raw, true) : null;
    if (!is_array($db)) $db = ['codes' => [], 'sessions' => [], 'reqs' => [], 'rate' => []];
    return [$fh, $db];
}
function db_save($fh, array $db): void {
    ftruncate($fh, 0); rewind($fh);
    fwrite($fh, json_encode($db, JSON_UNESCAPED_UNICODE));
    fflush($fh); flock($fh, LOCK_UN); fclose($fh);
    if (!empty($GLOBALS['CF_PUSH'])) { $q = $GLOBALS['CF_PUSH']; $GLOBALS['CF_PUSH'] = []; require_once __DIR__ . '/fcm.php'; fcm_send_queue($db, $q); }
}
function db_close($fh): void { flock($fh, LOCK_UN); fclose($fh); }

function now(): int { return time(); }
function user_file(string $code): string { return __DIR__ . '/../_data/users/' . substr(hash('sha256', $code . CF_SALT), 0, 32) . '.json'; }
function ip_key(): string { return substr(hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . CF_SALT), 0, 16); }
function rnd(int $n): string { return bin2hex(random_bytes($n)); }
function new_code(): string {
    $a = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ'; $s = '';
    for ($i = 0; $i < 8; $i++) $s .= $a[random_int(0, strlen($a) - 1)];
    return 'CF-' . substr($s, 0, 4) . '-' . substr($s, 4);
}
function norm_code(string $c): string {
    $c = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $c));
    if (strpos($c, 'CF') === 0) $c = substr($c, 2);
    return strlen($c) === 8 ? 'CF-' . substr($c, 0, 4) . '-' . substr($c, 4) : '';
}
function fmt_date(int $t): string {
    $b = ['Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agu','Sep','Okt','Nov','Des'];
    $d = new DateTime('@' . $t); $d->setTimezone(new DateTimeZone('Asia/Jakarta'));
    return $d->format('j') . ' ' . $b[(int)$d->format('n') - 1] . ' ' . $d->format('Y');
}

/** Batasi percobaan: $max kali per $win detik per IP untuk aksi $k. */
function rate_ok(array &$db, string $k, int $max, int $win): bool {
    $key = $k . ':' . ip_key(); $t = now();
    $hits = array_values(array_filter($db['rate'][$key] ?? [], function ($x) use ($t, $win) { return $x > $t - $win; }));
    if (count($hits) >= $max) { $db['rate'][$key] = $hits; return false; }
    $hits[] = $t; $db['rate'][$key] = $hits;
    return true;
}
// cek batas tanpa menambah hitungan; kembalikan detik tunggu (0 = boleh)
function rate_wait(array &$db, string $k, int $max, int $win): int {
    $key = $k . ':' . ip_key(); $t = now();
    $hits = array_values(array_filter($db['rate'][$key] ?? [], function ($x) use ($t, $win) { return $x > $t - $win; }));
    $db['rate'][$key] = $hits;
    return count($hits) >= $max ? max(1, min($hits) + $win - $t) : 0;
}
function rate_hit(array &$db, string $k): void { $db['rate'][$k . ':' . ip_key()][] = now(); }
function prune(array &$db): void {
    $t = now();
    foreach ($db['rate'] as $k => $v) { $v = array_filter($v, function ($x) use ($t) { return $x > $t - 86400; }); if (!$v) unset($db['rate'][$k]); else $db['rate'][$k] = array_values($v); }
    foreach ($db['sessions'] as $tok => $s) { $c = $db['codes'][$s['code']] ?? null; if (!$c || $c['status'] !== 'active' || $c['exp'] < $t) unset($db['sessions'][$tok]); }
    foreach ($db['reqs'] as $id => $r) { if ($r['t'] < $t - 30 * 86400) unset($db['reqs'][$id]); }
    // kode dicabut/habis lebih dari 90 hari: hapus beserta data akunnya
    foreach ($db['codes'] as $c => $v) {
        $end = $v['status'] === 'revoked' ? ($v['revoked'] ?? $v['exp']) : $v['exp'];
        if ($end < $t - 90 * 86400) { @unlink(user_file($c)); unset($db['codes'][$c], $db['inbox'][$c], $db['inboxSeq'][$c]); }
    }
}

/** Sesi yang sah dari cookie, atau null. */
function session_user(): ?array {
    $tok = $_COOKIE[CF_COOKIE] ?? '';
    if (!preg_match('/^[a-f0-9]{64}$/', $tok)) return null;
    $fh = fopen(CF_DB, 'r'); if (!$fh) return null;
    flock($fh, LOCK_SH); $db = json_decode((string)stream_get_contents($fh), true); flock($fh, LOCK_UN); fclose($fh);
    $s = $db['sessions'][hash('sha256', $tok)] ?? null; if (!$s) return null;
    $c = $db['codes'][$s['code']] ?? null;
    if (!$c || $c['status'] !== 'active' || $c['exp'] < now()) return null;
    return ['code' => $s['code'], 'name' => $c['name'] ?? '', 'exp' => $c['exp'], 'sid' => hash('sha256', $tok)];
}

function json_out(array $a, int $code = 200): void {
    http_response_code($code); header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
    echo json_encode($a, JSON_UNESCAPED_UNICODE); exit;
}
function same_origin(): bool {
    $o = $_SERVER['HTTP_ORIGIN'] ?? ''; $h = $_SERVER['HTTP_HOST'] ?? '';
    if ($o === '') return true;
    $u = parse_url($o);
    $oh = ($u['host'] ?? '') . (isset($u['port']) ? ':' . $u['port'] : '');
    return strcasecmp($oh, $h) === 0;
}
function body(): array { $j = json_decode((string)file_get_contents('php://input'), true); return is_array($j) ? $j : $_POST; }

function tg(string $method, array $params): ?array {
    static $ch = null;   // satu koneksi dipakai ulang dalam satu permintaan (lebih cepat dari membuka TLS baru tiap panggilan)
    if ($ch === null) $ch = curl_init();
    curl_setopt_array($ch, [CURLOPT_URL => 'https://api.telegram.org/bot' . CF_BOT_TOKEN . '/' . $method, CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_POSTFIELDS => json_encode($params)]);
    $r = curl_exec($ch);
    return $r ? json_decode($r, true) : null;
}
const CF_MNAME = ['value' => 'Value', 'growth' => 'Growth', 'quality' => 'Quality', 'qvalue' => 'Quality Value', 'dividend' => 'Dividen',
    'canslim' => 'CAN SLIM', 'momentum' => 'Momentum', 'swing' => 'Swing'];
/** Metode yang dipilih pengguna untuk notifikasi Di area beli & ringkasan (bot 🔔 Notifikasi). $names: nama atau id metode. */
function method_on(array $c, array $names): bool {
    if (empty($c['tgm'])) return true;
    $byName = array_flip(CF_MNAME);
    foreach ($names as $n) { $id = isset(CF_MNAME[$n]) ? $n : ($byName[preg_replace('/\s*\(.*$/', '', (string)$n)] ?? null); if ($id === null || empty($c['tgm'][$id])) return true; }
    return false;
}
/** Jenis peringatan Telegram yang dimatikan pengguna lewat bot (🔔 Notifikasi): alarm, porto, pas, akun. */
/** Laporan screener dari GitHub Actions ke chat pemilik yang bisa dimatikan (api/lapor.php, 🔔 Notifikasi di bot). */
const CF_LAPOR = ['lap_id', 'lap_us', 'lap_kr', 'lapw', 'lapr'];
function tg_on(array $c, string $kind): bool { return !empty($c['tg']) && empty($c['tgoff'][$kind]); }
function link_tok(string $code): string { return substr(hash_hmac('sha256', $code, CF_SALT . ':tglink'), 0, 24); }
function money_fmt(float $v, string $m): string {
    if ($m === 'kripto' || $m === 'kr') { $d = $v >= 1000 ? 0 : ($v >= 10 ? 2 : ($v >= 1 ? 3 : 6)); $x = number_format($v, $d, ',', '.'); return 'Rp' . ($d ? rtrim(rtrim($x, '0'), ',') : $x); }
    return $m === 'id' ? 'Rp' . number_format($v, 0, ',', '.') : '$' . number_format($v, 2, ',', '.');
}
const CF_MK_NAME = ['id' => 'BEI', 'us' => 'AS', 'kripto' => 'Kripto'];
/** Alarm indikator (bot): jenis → [teks, fungsi uji atas data saham] */
function ialarm_kinds(): array {
    return [
        's50u' => ['tutup di atas SMA50', function ($o) { return isset($o['sma50']) && $o['sma50'] >= 0; }],
        's50d' => ['tutup di bawah SMA50', function ($o) { return isset($o['sma50']) && $o['sma50'] < 0; }],
        's200u' => ['tutup di atas SMA200', function ($o) { return isset($o['sma200']) && $o['sma200'] >= 0; }],
        's200d' => ['tutup di bawah SMA200', function ($o) { return isset($o['sma200']) && $o['sma200'] < 0; }],
        'r2lo' => ['RSI(2) di bawah 10', function ($o) { return isset($o['rsi2']) && $o['rsi2'] < 10; }],
        'r14lo' => ['RSI(14) di bawah 30', function ($o) { return isset($o['rsi14']) && $o['rsi14'] < 30; }],
        'r14hi' => ['RSI(14) di atas 70', function ($o) { return isset($o['rsi14']) && $o['rsi14'] > 70; }],
    ];
}
const CF_ALARM_MAX = 30;

// ---- notifikasi APK (APK 2.4+): kotak masuk per akun, diambil aplikasi tiap ±15 menit lewat inbox.php
const CF_APP_ACTIVE = 3 * 86400;   // aplikasi dianggap aktif bila memeriksa kotak masuk dalam 3 hari terakhir
const CF_INBOX_MAX = 30;
const CF_INBOX_DAYS = 7;
function app_active(array $c): bool { return !empty($c['app']) && $c['app'] > now() - CF_APP_ACTIVE; }
/** Taruh satu notifikasi di kotak masuk akun. $k: alarm|porto. $url: halaman yang dibuka saat notifikasi diketuk. */
function inbox_add(array &$db, string $code, string $k, string $title, string $text, string $url): void {
    $n = (int)($db['inboxSeq'][$code] ?? 0) + 1;
    $db['inboxSeq'][$code] = $n;
    $t = now();
    $list = array_values(array_filter($db['inbox'][$code] ?? [], function ($x) use ($t) { return $x['at'] > $t - CF_INBOX_DAYS * 86400; }));
    $list[] = ['n' => $n, 'at' => $t, 'k' => $k, 'title' => $title, 'text' => $text, 'url' => $url];
    $db['inbox'][$code] = array_slice($list, -CF_INBOX_MAX);
    if (!empty($db['codes'][$code]['fcm'])) $GLOBALS['CF_PUSH'][] = [$code, end($list)];   // APK 2.6: push instan (dikirim setelah db_save)
}
function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }

/** Aturan inti posisi saham BEI/AS, sama dengan posEval() di tab Portofolio. Dipakai alarm_check.php (notifikasi)
 *  dan widget.php (status portofolio di widget). Kunci $ev dipakai untuk mencegah notifikasi ganda: jangan diganti.
 *  $o = baris saham dari stocks.json (butuh price, m, momRank, payout, roe, de); $base = folder data pasar. */
function porto_rules(array $ps, array $o, string $m, string $base, array $broken, string $day, int $now): array {
    static $NAMES = ['canslim' => 'CAN SLIM', 'value' => 'Value', 'growth' => 'Growth', 'quality' => 'Quality', 'qvalue' => 'Quality Value', 'dividend' => 'Dividen', 'momentum' => 'Momentum', 'swing' => 'Swing'];
    $closes = function (string $t, string $since) use ($base) {
        $f = $base . '/ohlc/' . $t . '.json';
        if (!preg_match('/^[A-Z0-9.\-]{1,12}$/', $t) || !is_file($f)) return [];
        $j = json_decode((string)file_get_contents($f), true); $out = [];
        foreach ($j['b'] ?? [] as $b) if ($b[0] >= $since) $out[] = (float)$b[4];
        return $out;
    };
    $t = (string)($ps['code'] ?? '');
    $p = (float)$o['price']; $buy = (float)($ps['price'] ?? 0); $meth = (string)($ps['method'] ?? 'lain');
    $st = $o['m'][$meth] ?? null;
    $stop = !empty($ps['stop']) ? (float)$ps['stop'] : null; $target = !empty($ps['target']) ? (float)$ps['target'] : null;
    $ev = [];
    $days = !empty($ps['date']) ? (int)floor(($now - strtotime($ps['date'])) / 86400) : null;
    if ($meth === 'canslim') {
        $stop = $stop ?: $buy * 0.93; $target = $target ?: $buy * 1.20;
        $cl = !empty($ps['date']) ? $closes($t, $ps['date']) : [];
        if ($cl && max(array_merge($cl, [$p])) >= $buy * 1.10 && $stop < $buy) $stop = $buy;
    } elseif ($meth === 'value') {
        $target = $target ?: $buy * 1.5;
        if ($days !== null && $days >= 730) $ev['2y'] = '⏰ sudah 2 tahun: batas waktu aturan Graham terpenuhi';
    } elseif ($meth === 'growth') {
        if (!$target && !empty($st['lv']['target'])) $target = (float)$st['lv']['target'];
    } elseif ($meth === 'quality') {
        if (!empty($st['lv']['sell']) && $p >= $st['lv']['sell']) $ev['q'] = '🔴 harga sudah sangat mahal (FCF yield < 1,5%): aturan jual Terry Smith terpenuhi';
    } elseif ($meth === 'qvalue') {
        if ((isset($o['roe']) && $o['roe'] < 12) || (isset($o['de']) && ($o['de'] > 1 || $o['de'] < 0))) $ev['qv'] = '⚠️ peringatan evaluasi Quality Value (uji coba): periksa ulang ROE dan utang';
    } elseif ($meth === 'dividend') {
        if (isset($o['payout']) && $o['payout'] > 100) $ev['pay'] = '🔴 payout di atas 100%: dividen berisiko dipotong';
    } elseif ($meth === 'momentum') {
        if (isset($o['momRank']) && $o['momRank'] < 80) $ev['mom'] = '🔴 peringkat momentum ' . round($o['momRank']) . ' (< 80): aturan jual Momentum terpenuhi';
    } elseif ($meth === 'swing') {
        $cl = $closes($t, '0000'); $a5 = array_slice($cl, -5);
        if (count($a5) === 5 && $p > array_sum($a5) / 5) $ev['s5'] = '🔴 harga sudah di atas rata-rata 5 hari: aturan jual Connors terpenuhi';
    }
    if ($st && ($st['s'] ?? '') === 'sell') $ev['sell'] = ($meth === 'qvalue' ? '⚠️ evaluasi metode ' : '🔴 tanda jual metode ') . ($NAMES[$meth] ?? $meth) . (!empty($st['rs']) ? ': ' . $st['rs'] : '');
    if ($stop && $p <= $stop) $ev['stop'] = '🛑 harga menyentuh batas rugi ' . money_fmt($stop, $m) . ' (aturan stop)';
    if ($target && $p >= $target) $ev['tgt'] = '🎯 target ' . money_fmt($target, $m) . ' tercapai (aturan target' . ($meth === 'canslim' ? " O'Neil" : '') . ')';
    if (isset($broken[$t])) $ev['brk:' . $day] = '⚠️ harga ditutup di bawah lantai harga (support) hari ini';
    return ['ev' => $ev, 'stop' => $stop, 'target' => $target, 'meth' => $meth];
}
/** Daftar saham yang support-nya jebol hari ini (cycles.json → watch.broken), sebagai [ticker => true]. */
function porto_broken(string $base): array {
    static $c = [];
    if (!isset($c[$base])) { $cyc = json_decode((string)@file_get_contents($base . '/cycles.json'), true) ?: [];
        $c[$base] = []; foreach ($cyc['watch']['broken'] ?? [] as $b) if (isset($b['t'])) $c[$base][$b['t']] = true; }
    return $c[$base];
}

/** Permintaan dari aplikasi Android ChartFlow (WebView menambahkan "ChartFlowApp/<versi>" ke User-Agent). */
function is_app(): bool { return strpos((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 'ChartFlowApp') !== false; }
