<?php
// Dipanggil skrip GitHub Actions (notify_telegram.py / notify_kripto.py) sebelum mengirim laporan screener ke chat pemilik:
// apakah jenis laporan ini dimatikan pemilik lewat 🔔 Notifikasi di bot? Peringatan gagal & kesehatan data selalu dikirim.
require __DIR__ . '/lib.php';
if (!hash_equals(CF_HOOK_SECRET, (string)($_POST['k'] ?? ''))) { http_response_code(403); exit; }
$j = (string)($_POST['j'] ?? '');
if (!in_array($j, CF_LAPOR, true)) json_out(['send' => true]);
$fh = fopen(CF_DB, 'r'); flock($fh, LOCK_SH); $db = json_decode((string)stream_get_contents($fh), true) ?: []; flock($fh, LOCK_UN); fclose($fh);
$off = false;
foreach ($db['codes'] ?? [] as $c) if ((string)($c['tg'] ?? '') === (string)CF_CHAT_ID && !empty($c['tgoff'][$j])) $off = true;
if (!empty($db['adm_off'][$j])) $off = true;
json_out(['send' => !$off]);
