<?php
// Data widget layar utama aplikasi Android (APK 2.5+): kondisi pasar, jumlah Di area beli, dan watchlist akun.
// 'judul' + 'baris': teks siap tampil untuk APK 2.5. 'w': data terstruktur untuk widget berkotak APK 2.7+.
require __DIR__ . '/lib.php';
require __DIR__ . '/screen_bot.php';
header('Cache-Control: no-store');
$u = session_user();
$wib = (new DateTime('now', new DateTimeZone('Asia/Jakarta')))->format('H.i');
if (!$u) json_out(['ok' => true, 'judul' => 'ChartFlow', 'baris' => ['Masuk dulu di aplikasi ChartFlow untuk melihat watchlist Anda di sini.'],
    'w' => ['msg' => 'Masuk dulu di aplikasi ChartFlow untuk melihat data di sini.']]);
$W = ['pasar' => [], 'pas' => [], 'watch' => []];

$L = [];
$st = [];
// Status pasar = regime() aplikasi (naik/campuran/tertekan), dibaca dari file yang sama dengan angka "Di area beli",
// supaya ambang 40%/50% tidak disalin ke sini. Bila file itu belum punya 'regime', kembali ke kondisi indeks saja.
$REG = ['naik' => ['Naik', 'good', '✅'], 'campuran' => ['Campuran', 'warn', '🟡'], 'tertekan' => ['Lesu', 'bad', '🔴']];
foreach (['id' => 'IHSG', 'us' => 'S&P 500'] as $mk => $nm) {
    $rg = (scr_pas_live($mk) ?: [])['regime'] ?? null;
    if (!isset($REG[$rg])) { $d = scr_data($mk); if (!$d) continue; $rg = !empty($d['market']['ok']) ? 'naik' : 'campuran'; }
    [$lb, $cl, $ic] = $REG[$rg]; $st[] = "$nm $ic";
    $W['pasar'][] = ['n' => $nm, 's' => $lb, 'c' => $cl]; }
$k = scr_data('kr'); if ($k) { $g = !empty($k['lamp']['g50']); $st[] = 'BTC ' . ($g ? '🟢' : '🔴'); $W['pasar'][] = ['n' => 'BTC', 's' => $g ? 'Naik' : 'Turun', 'c' => $g ? 'good' : 'bad']; }
if ($st) $L[] = implode(' · ', $st);
$pa = [];
foreach (['id' => 'BEI', 'us' => 'AS', 'kr' => 'Kripto'] as $mk => $nm) { $p = scr_pas_live($mk); if ($p) { $pa[] = $nm . ' ' . count($p['now']); $W['pas'][] = ['n' => $nm, 'v' => count($p['now']), 'mk' => ['id' => 'id', 'us' => 'us', 'kr' => 'kripto'][$mk]]; } }
if ($pa) $L[] = '🟢 Di area beli: ' . implode(' · ', $pa);

$ctx = ['code' => $u['code']]; $rows = [];
foreach (['id', 'us', 'kr'] as $mk) {
    foreach (scr_stars($ctx, $mk) as $t) {
        $o = scr_find($mk, $t); if (!$o || !isset($o['price'])) continue;
        $ly = false; foreach (scr_methods($mk) as $m) if (scr_layak($o, $m)) { $ly = true; break; }
        $W['watch'][] = ['t' => $t, 'p' => scr_px($o['price'], $mk), 'c' => isset($o['chg1d']) ? ($o['chg1d'] >= 0 ? '+' : '−') . scr_num(abs((float)$o['chg1d'])) . '%' : '',
            'up' => isset($o['chg1d']) ? ($o['chg1d'] >= 0 ? 1 : 0) : -1, 'ly' => $ly ? 1 : 0, 'mk' => ['id' => 'id', 'us' => 'us', 'kr' => 'kripto'][$mk]];
        $rows[] = ($ly ? '🟢 ' : '• ') . $t . '  ' . scr_px($o['price'], $mk) . (isset($o['chg1d']) ? '  ' . ($o['chg1d'] >= 0 ? '+' : '') . scr_num($o['chg1d']) . '%' : '');
        if (count($rows) >= 6) break 2;
    }
}
if ($rows) { $L[] = '⭐ Watchlist'; $L = array_merge($L, $rows); }
else $L[] = '⭐ Tandai saham dengan bintang untuk melihatnya di sini.';
// APK 2.8: portofolio dengan status menurut aturan inti metode. BEI/AS memakai porto_rules() (lib.php), aturan yang sama
// dengan tab Portofolio di aplikasi dan notifikasi alarm_check.php, termasuk support jebol hari ini. Kripto tetap aturan ringkas.
$fh = fopen(CF_DB, 'r'); flock($fh, LOCK_SH); $dbx = json_decode((string)stream_get_contents($fh), true) ?: []; flock($fh, LOCK_UN); fclose($fh);
$own = is_owner($dbx['codes'][$u['code']] ?? []);
$LB = $own ? ['stop' => 'Stop', 'tgt' => 'Target', 'sell' => 'Jual', 'eval' => 'Evaluasi', 'cek' => 'Periksa', 'near' => 'Dekat stop', 'ok' => 'Tahan']
           : ['stop' => 'Batas rugi', 'tgt' => 'Target', 'sell' => 'Tanda jual', 'eval' => 'Evaluasi', 'cek' => 'Periksa', 'near' => 'Dekat stop', 'ok' => 'Aman'];
$nowTs = time();
$uf = json_decode((string)@file_get_contents(user_file($u['code'])), true) ?: [];
$po = [];
foreach (['id' => 'si.porto', 'us' => 'ss.porto', 'kr' => 'kr.porto'] as $mk => $key) {
    $P = json_decode((string)($uf['data'][$key] ?? ''), true);
    foreach ((is_array($P['open'] ?? null) ? $P['open'] : []) as $ps) {
        $tk = (string)($ps['code'] ?? ''); if ($tk === '') continue;
        $o = scr_find($mk, $tk); $p = isset($o['price']) ? (float)$o['price'] : null; $buy = (float)($ps['price'] ?? 0); $meth = (string)($ps['method'] ?? '');
        if ($mk !== 'kr' && $p !== null) {
            $base = (string)realpath(__DIR__ . '/../_appfiles/' . SCR_DIR[$mk] . '/data');
            $R = porto_rules($ps, $o, $mk, $base, porto_broken($base), (string)(scr_data($mk)['priceDate'] ?? ''), $nowTs);
            $ks = array_keys($R['ev']); $stop = $R['stop'];
            $has = function (array $want) use ($ks) { foreach ($ks as $x) if (in_array($x, $want, true) || (strpos($x, 'brk:') === 0 && in_array('brk', $want, true))) return true; return false; };
            $qvs = $meth === 'qvalue';                                        // urutan = tingkat di posEval(): stop, aturan jual, target,
            if ($has(['stop'])) $k = 'stop';                                  // support jebol, lalu peringatan Quality Value (uji coba)
            elseif ($has(['mom', 's5', 'q', 'pay', '2y']) || ($has(['sell']) && !$qvs)) $k = 'sell';
            elseif ($has(['tgt'])) $k = 'tgt';
            elseif ($has(['brk'])) $k = 'eval';
            elseif ($has(['qv']) || ($has(['sell']) && $qvs)) $k = 'cek';
            elseif ($stop && $p <= $stop * 1.03) $k = 'near';
            else $k = 'ok';
        } else {
            $stop = !empty($ps['stop']) ? (float)$ps['stop'] : null; $tgt = !empty($ps['target']) ? (float)$ps['target'] : null;
            $st = $o['m'][$meth] ?? null;
            if ($p !== null && $stop && $p <= $stop) $k = 'stop';
            elseif ($p !== null && $tgt && $p >= $tgt) $k = 'tgt';
            elseif ($st && ($st['s'] ?? '') === 'sell') $k = 'sell';
            elseif ($p !== null && $stop && $p <= $stop * 1.03) $k = 'near';
            else $k = $p === null ? 'eval' : 'ok';
        }
        $pl = ($p !== null && $buy > 0) ? ($p / $buy - 1) * 100 : null;
        $po[] = ['t' => $tk, 'p' => $p !== null ? scr_px($p, $mk) : '–', 'pl' => $pl === null ? '' : ($pl >= 0 ? '+' : '−') . scr_num(abs($pl)) . '%',
            'up' => $pl === null ? -1 : ($pl >= 0 ? 1 : 0), 's' => $LB[$k], 'c' => ['stop' => 'bad', 'sell' => 'bad', 'tgt' => 'good', 'eval' => 'bad', 'cek' => 'warn', 'near' => 'warn', 'ok' => 'good'][$k],
            'mk' => ['id' => 'id', 'us' => 'us', 'kr' => 'kripto'][$mk], 'r' => ['stop' => 0, 'sell' => 1, 'tgt' => 2, 'eval' => 3, 'cek' => 4, 'near' => 5, 'ok' => 6][$k]];
    }
}
usort($po, function ($a, $b) { return $a['r'] <=> $b['r']; });   // yang perlu perhatian paling atas
$W['porto'] = array_map(function ($x) { unset($x['r']); return $x; }, array_slice($po, 0, 8));
$d = scr_data('id');
$it = $d['intraday'] ?? null;
$W['jam'] = (is_array($it) && !empty($it['wib']) ? $it['wib'] : $wib) . ' WIB';
json_out(['ok' => true, 'judul' => 'ChartFlow · ' . (is_array($it) && !empty($it['wib']) ? 'harga ' . $it['wib'] . ' WIB' : 'diperbarui ' . $wib), 'baris' => $L, 'w' => $W]);
