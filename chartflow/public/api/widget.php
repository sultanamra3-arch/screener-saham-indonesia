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
foreach (['id' => 'IHSG', 'us' => 'S&P 500'] as $mk => $nm) { $d = scr_data($mk); if ($d) { $ok = !empty($d['market']['ok']); $st[] = $nm . ' ' . ($ok ? '✅' : '⚠️');
    $W['pasar'][] = ['n' => $nm, 's' => $ok ? 'Naik' : 'Waspada', 'c' => $ok ? 'good' : 'warn']; } }
$k = scr_data('kr'); if ($k) { $g = !empty($k['lamp']['g50']); $st[] = 'BTC ' . ($g ? '🟢' : '🔴'); $W['pasar'][] = ['n' => 'BTC', 's' => $g ? 'Naik' : 'Turun', 'c' => $g ? 'good' : 'bad']; }
if ($st) $L[] = implode(' · ', $st);
$pa = [];
foreach (['id' => 'BEI', 'us' => 'AS', 'kr' => 'Kripto'] as $mk => $nm) { $p = scr_pas($mk); if ($p) { $pa[] = $nm . ' ' . count($p['now']); $W['pas'][] = ['n' => $nm, 'v' => count($p['now']), 'mk' => ['id' => 'id', 'us' => 'us', 'kr' => 'kripto'][$mk]]; } }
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
$d = scr_data('id');
$it = $d['intraday'] ?? null;
$W['jam'] = (is_array($it) && !empty($it['wib']) ? $it['wib'] : $wib) . ' WIB';
json_out(['ok' => true, 'judul' => 'ChartFlow · ' . (is_array($it) && !empty($it['wib']) ? 'harga ' . $it['wib'] . ' WIB' : 'diperbarui ' . $wib), 'baris' => $L, 'w' => $W]);
