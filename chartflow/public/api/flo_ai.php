<?php
// Pemanggil AI untuk Flo (Gemini, cadangan Groq). Dipakai flo.php (website) dan bot_more.php (Telegram).
if (!isset($GLOBALS['WHY'])) $GLOBALS['WHY'] = [];

function post_json(string $url, array $hdr, array $body): array {
    global $WHY;
    if (!function_exists('curl_init')) { $WHY[] = 'server: curl tidak tersedia'; return [0, null]; }
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25, CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_HTTPHEADER => array_merge(['Content-Type: application/json'], $hdr), CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_UNICODE)]);
    $r = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $err = curl_error($ch); curl_close($ch);
    $j = $r ? json_decode((string)$r, true) : null;
    if ($code !== 200) {
        $m = is_array($j) ? ($j['error']['message'] ?? $j['error']['status'] ?? '') : '';
        if (is_array($m)) $m = json_encode($m);
        $WHY[] = parse_url($url, PHP_URL_HOST) . ' ' . ($code ?: 'koneksi') . ': ' . substr(preg_replace('/key=[^&\s]+|AIza[0-9A-Za-z_-]+|gsk_[0-9A-Za-z]+/', '***', (string)($m ?: $err)), 0, 120);
    }
    return [$code, $j];
}
function gemini(string $key, string $sys, array $hist, string $user): string {
    $contents = [];
    foreach ($hist as $h) {
        $contents[] = ['role' => 'user', 'parts' => [['text' => mb_substr((string)($h['q'] ?? ''), 0, 400)]]];
        $contents[] = ['role' => 'model', 'parts' => [['text' => mb_substr((string)($h['a'] ?? ''), 0, 800)]]];
    }
    $contents[] = ['role' => 'user', 'parts' => [['text' => $user]]];
    $models = defined('CF_GEMINI_MODEL') && CF_GEMINI_MODEL ? [CF_GEMINI_MODEL] : ['gemini-flash-latest', 'gemini-2.5-flash', 'gemini-2.0-flash'];
    foreach ($models as $m) {
        [$code, $j] = post_json('https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($m) . ':generateContent', ['x-goog-api-key: ' . $key], [
            'systemInstruction' => ['parts' => [['text' => $sys]]], 'contents' => $contents,
            'generationConfig' => ['temperature' => 0.3, 'maxOutputTokens' => 2048]]);
        if ($code === 404) continue; // nama model sudah berganti: coba berikutnya
        $t = '';
        foreach ($j['candidates'][0]['content']['parts'] ?? [] as $p) { if (empty($p['thought'])) $t .= $p['text'] ?? ''; }
        if (trim($t) === '' && $code === 200) { global $WHY; $WHY[] = 'gemini ' . $m . ': jawaban kosong (' . ($j['candidates'][0]['finishReason'] ?? ($j['promptFeedback']['blockReason'] ?? '?')) . ')'; }
        return trim($t);
    }
    return '';
}
// Groq gratis membatasi token per menit (sekitar 6-12 ribu), jadi DATA dipotong agar muat; pertanyaan selalu utuh.
function fit_user(string $user, int $lim): string {
    if (mb_strlen($user) <= $lim) return $user;
    $p = mb_strrpos($user, "\n\nPERTANYAAN: ");
    $tail = $p === false ? '' : mb_substr($user, $p);
    $head = $p === false ? $user : mb_substr($user, 0, $p);
    return mb_substr($head, 0, max(1000, $lim - mb_strlen($tail))) . "\n…(data dipotong)" . $tail;
}
function groq(string $key, string $sys, array $hist, string $user): string {
    $base = [['role' => 'system', 'content' => $sys]];
    foreach ($hist as $h) { $base[] = ['role' => 'user', 'content' => mb_substr((string)($h['q'] ?? ''), 0, 400)]; $base[] = ['role' => 'assistant', 'content' => mb_substr((string)($h['a'] ?? ''), 0, 800)]; }
    $lim = 16000; $shrink = 0;
    // nama model di Groq sering berganti: coba beberapa, lalu ambil dari daftar model yang tersedia
    $models = defined('CF_GROQ_MODEL') && CF_GROQ_MODEL ? [CF_GROQ_MODEL] : ['openai/gpt-oss-120b', 'llama-3.3-70b-versatile', 'meta-llama/llama-4-maverick-17b-128e-instruct', 'qwen/qwen3-32b', 'openai/gpt-oss-20b'];
    $tried = 0; $code = 0; $j = null;
    for ($n = 0; $n < count($models) && $n < 8; $n++) {
        $m = $models[$n];
        $msg = array_merge($base, [['role' => 'user', 'content' => fit_user($user, $lim)]]);
        [$code, $j] = post_json('https://api.groq.com/openai/v1/chat/completions', ['Authorization: Bearer ' . $key],
            ['model' => $m, 'messages' => $msg, 'temperature' => 0.3, 'max_tokens' => 900]);
        // 413 = permintaan terlalu besar untuk kuota model ini: perkecil DATA lalu coba lagi
        if ($code === 413 && $shrink < 3) { $lim = (int)($lim * 0.55); $shrink++; $n--; continue; }
        if ($code !== 404 && $code !== 400 && $code !== 413) break;
        if (++$tried === count($models)) { // semua gagal: lihat daftar model yang ada
            $ch = curl_init('https://api.groq.com/openai/v1/models');
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $key]]);
            $l = json_decode((string)curl_exec($ch), true); curl_close($ch);
            foreach ($l['data'] ?? [] as $x) { $id = (string)($x['id'] ?? '');
                if ($id && !in_array($id, $models, true) && !preg_match('/whisper|tts|guard|embed|vision|playai|compound|orpheus|prompt/i', $id)) $models[] = $id; }
        }
    }
    $t = trim(preg_replace('/<think>.*?<\/think>/s', '', (string)($j['choices'][0]['message']['content'] ?? '')));
    if ($t === '' && $code === 200) { global $WHY; $WHY[] = 'groq: jawaban kosong'; }
    return $t;
}
