<?php
// Data akun (portofolio, saham ditandai, pengaturan kalkulator) per kode akses.
require __DIR__ . '/lib.php';
const CF_USER_MAX = 500000; // byte per akun
$u = session_user();
if (!$u) json_out(['ok' => false, 'msg' => 'login'], 401);
$file = user_file($u['code']);
$KEY = '/^((si|ss)\.(porto|star|calc|flt|cmp)|kr\.(porto|star|calc|fee))$/';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $d = is_file($file) ? (json_decode((string)file_get_contents($file), true) ?: []) : [];
    [$fh, $db] = db_open();
    $c = $db['codes'][$u['code']] ?? [];
    $used = count(array_filter($db['sessions'], function ($s) use ($u) { return $s['code'] === $u['code']; }));
    $db['codes'][$u['code']]['seen'] = now(); if (isset($db['sessions'][$u['sid']])) $db['sessions'][$u['sid']]['u'] = now();
    db_save($fh, $db);
    json_out(['ok' => true, 'now' => now(), 'data' => $d['data'] ?? (object)[], 'user' => [
        'name' => $c['name'] ?? '', 'code' => $u['code'], 'exp' => $c['exp'] ?? 0, 'expText' => fmt_date((int)($c['exp'] ?? 0)),
        'days' => (int)floor((($c['exp'] ?? 0) - now()) / 86400), 'devices' => $used, 'maxDevices' => max_devices($c),
        'owner' => is_owner($c)]]);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !same_origin()) json_out(['ok' => false], 400);
$set = body()['set'] ?? null;
if (!is_array($set)) json_out(['ok' => false, 'msg' => 'format'], 422);
if (!is_dir(dirname($file))) mkdir(dirname($file), 0750, true);
$fh = fopen($file, 'c+'); flock($fh, LOCK_EX);
$d = json_decode((string)stream_get_contents($fh), true) ?: [];
$data = $d['data'] ?? [];
// Perubahan dari bot Telegram (catat beli/jual, watchlist) yang terjadi setelah halaman ini memuat data
// belum ada di halaman: gabungkan, jangan ditimpa (bot_more.php mencatatnya di $d['bot']).
$since = (int)(body()['since'] ?? 0);
$botEv = $since > 0 ? array_values(array_filter($d['bot'] ?? [], function ($e) use ($since) { return ($e['at'] ?? 0) >= $since; })) : [];
foreach ($set as $k => $v) {
    if (!preg_match($KEY, (string)$k)) continue;
    if ($v === null) { unset($data[$k]); continue; }
    if (!is_string($v)) continue;
    $ev = array_values(array_filter($botEv, function ($e) use ($k) { return ($e['k'] ?? '') === $k; }));
    if ($ev && isset($data[$k])) $v = bot_merge($k, $v, (string)$data[$k], $ev);
    $data[$k] = $v;
}
$out = json_encode(['data' => $data, 't' => now()] + (isset($d['bot']) ? ['bot' => $d['bot']] : []), JSON_UNESCAPED_UNICODE);
if (strlen($out) > CF_USER_MAX) { flock($fh, LOCK_UN); fclose($fh); json_out(['ok' => false, 'msg' => 'Data akun melebihi batas 500 KB.'], 413); }
ftruncate($fh, 0); rewind($fh); fwrite($fh, $out); fflush($fh); flock($fh, LOCK_UN); fclose($fh);
// ringkasan untuk /daftar pengelola (jumlah posisi, tanpa isi)
$npos = 0;
foreach (['si.porto', 'ss.porto', 'kr.porto'] as $k) { $p = json_decode($data[$k] ?? '{}', true); $npos += count($p['open'] ?? []); }
[$fh, $db] = db_open();
if (isset($db['codes'][$u['code']])) { $db['codes'][$u['code']]['seen'] = now(); $db['codes'][$u['code']]['npos'] = $npos; }
db_save($fh, $db);
json_out(['ok' => true]);

/** Gabungkan perubahan bot ke data kiriman halaman. $in = kiriman halaman, $st = data server sekarang. */
function bot_merge(string $k, string $in, string $st, array $ev): string {
    if (preg_match('/\.star$/', $k)) {
        $L = json_decode($in, true); if (!is_array($L)) return $in;
        foreach ($ev as $e) { $t = (string)($e['tk'] ?? ''); if ($t === '') continue;
            if (!empty($e['on'])) { if (!in_array($t, $L, true)) $L[] = $t; } else $L = array_values(array_diff($L, [$t])); }
        return json_encode(array_values($L));
    }
    $I = json_decode($in, true); $S = json_decode($st, true);
    if (!is_array($I) || !is_array($S)) return $in;
    $I += ['open' => [], 'closed' => []]; $S += ['open' => [], 'closed' => []];
    $find = function (array $list, string $key, $val) { foreach ($list as $i => $x) if ((string)($x[$key] ?? '') === (string)$val) return $i; return null; };
    foreach ($ev as $e) {
        if (($e['kind'] ?? '') === 'open') {
            if ($find($I['open'], 'id', $e['id']) !== null) continue;
            $j = $find($S['open'], 'id', $e['id']); if ($j !== null) $I['open'][] = $S['open'][$j];
        } elseif (($e['kind'] ?? '') === 'close') {
            if ($find($I['closed'], 'bid', $e['bid']) === null) { $j = $find($S['closed'], 'bid', $e['bid']); if ($j !== null) $I['closed'][] = $S['closed'][$j]; }
            $io = $find($I['open'], 'id', $e['id']); $so = $find($S['open'], 'id', $e['id']);
            if ($so !== null) { if ($io !== null) $I['open'][$io] = $S['open'][$so]; else $I['open'][] = $S['open'][$so]; }
            elseif ($io !== null) array_splice($I['open'], $io, 1);
        }
    }
    return json_encode($I, JSON_UNESCAPED_UNICODE);
}

