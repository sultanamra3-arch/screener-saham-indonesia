<?php
// Dipanggil workflow update-data sebelum mengambil data: kirim daftar HSC terbaru yang disimpan pengelola lewat bot
// (format data/hsc.txt). 204 bila belum pernah diperbarui lewat bot (repo tetap dipakai).
require __DIR__ . '/lib.php';
require __DIR__ . '/screen_bot.php';
if (!hash_equals(CF_HOOK_SECRET, (string)($_POST['k'] ?? ''))) { http_response_code(403); exit; }
$h = ext_hsc_current();
if ($h['src'] !== 'bot' || !$h['codes']) { http_response_code(204); exit; }
header('Content-Type: text/plain; charset=utf-8');
echo ext_hsc_txt($h);
