<?php
// Sigara tablosu: ortak tabloyu sunucuda saklayan küçük API.
// GET  api.php?oda=KOD[&rev=N]  -> {"ok":true,"rev":N,"state":{...}}  (rev aynıysa "same":true)
// POST api.php?oda=KOD  gövde: {"A":[...],"D":[...],"names":[...],"nv":T}  -> birleştirilmiş durum
// Birleştirme kuralı: her oyuncu ve dakika için en yeni ekleme (A) ve silme (D) zamanı tutulur.
// Hiçbir istek veriyi silemez veya geri alamaz; sadece daha yeni zamanlar yazılır.

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

// Sitenin GitHub Pages kopyası da bu tabloyu kullanabilsin (eski girdiler oradan aktarılır). Sadece bu iki adrese izin var.
$allowed = ['https://melihx1.github.io', 'https://liste.website', 'https://www.liste.website'];
$origin = isset($_SERVER['HTTP_ORIGIN']) ? $_SERVER['HTTP_ORIGIN'] : '';
if (in_array($origin, $allowed, true)) {
  header('Access-Control-Allow-Origin: ' . $origin);
  header('Vary: Origin');
  header('Access-Control-Allow-Methods: GET, POST');
  header('Access-Control-Allow-Headers: Content-Type');
  header('Access-Control-Max-Age: 86400');
}
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }

function fail($code, $msg) { http_response_code($code); echo json_encode(['ok' => false, 'error' => $msg]); exit; }

$code = isset($_GET['oda']) ? $_GET['oda'] : '';
if (!is_string($code) || !preg_match('/^[A-Za-z0-9]{8,64}$/', $code)) fail(400, 'oda');

$dir = __DIR__ . '/veri';
if (!is_dir($dir) && !@mkdir($dir, 0755, true)) fail(500, 'klasor');
if (!file_exists($dir . '/.htaccess')) @file_put_contents($dir . '/.htaccess', "Require all denied\nDeny from all\n");
if (!file_exists($dir . '/index.html')) @file_put_contents($dir . '/index.html', '');

$file = $dir . '/' . hash('sha256', 'sigara-tablosu:' . $code) . '.json';
$post = $_SERVER['REQUEST_METHOD'] === 'POST';

$fp = @fopen($file, 'c+');
if (!$fp) fail(500, 'dosya');
flock($fp, $post ? LOCK_EX : LOCK_SH);
$raw = stream_get_contents($fp);
$st = $raw ? json_decode($raw, true) : null;
if (!is_array($st) || !isset($st['A'], $st['D'])) {
  $st = ['rev' => 0, 'A' => [[], [], []], 'D' => [[], [], []], 'names' => null, 'nv' => 0];
}
// E: her oyuncunun sigara kayıtları (ms), X: geri alınan kayıtlar. Sadece eklenir, hiçbir istek silemez.
foreach (['E', 'X'] as $k) if (!isset($st[$k]) || !is_array($st[$k]) || count($st[$k]) !== 3) $st[$k] = [[], [], []];
if (!isset($st['price'])) { $st['price'] = 150; $st['pv'] = 0; }

if ($post) {
  $body = file_get_contents('php://input', false, null, 0, 600000);
  $in = json_decode($body, true);
  if (!is_array($in)) { flock($fp, LOCK_UN); fclose($fp); fail(400, 'govde'); }
  $changed = false;
  foreach (['A', 'D'] as $k) {
    if (!isset($in[$k]) || !is_array($in[$k])) continue;
    for ($p = 0; $p < 3; $p++) {
      if (!isset($in[$k][$p]) || !is_array($in[$k][$p])) continue;
      if (!is_array($st[$k][$p])) $st[$k][$p] = [];
      foreach ($in[$k][$p] as $m => $t) {
        if (!is_numeric($m) || !is_numeric($t)) continue;
        $m = (int)$m; $t = (int)$t;
        if ($m < 0 || $m >= 1440 || $t <= 0) continue;
        $old = isset($st[$k][$p][$m]) ? (int)$st[$k][$p][$m] : 0;
        if ($t > $old) { $st[$k][$p][$m] = $t; $changed = true; }
      }
    }
  }
  $max = (int)round(microtime(true) * 1000) + 86400000;
  foreach (['E', 'X'] as $k) {
    if (!isset($in[$k]) || !is_array($in[$k])) continue;
    for ($p = 0; $p < 3; $p++) {
      if (!isset($in[$k][$p]) || !is_array($in[$k][$p])) continue;
      $have = array_flip($st[$k][$p]);
      foreach (array_slice($in[$k][$p], 0, 20000) as $t) {
        if (!is_numeric($t)) continue; $t = (int)$t;
        if ($t < 1500000000000 || $t > $max || isset($have[$t])) continue;
        $st[$k][$p][] = $t; $have[$t] = 1; $changed = true;
      }
    }
  }
  if (isset($in['pv'], $in['price']) && is_numeric($in['pv']) && is_numeric($in['price'])
      && (int)$in['pv'] > (int)$st['pv'] && $in['price'] > 0 && $in['price'] < 100000) {
    $st['price'] = round((float)$in['price'], 2); $st['pv'] = (int)$in['pv']; $changed = true;
  }
  if (isset($in['nv'], $in['names']) && is_numeric($in['nv']) && (int)$in['nv'] > (int)$st['nv']
      && is_array($in['names']) && count($in['names']) === 3) {
    $names = [];
    foreach (array_values($in['names']) as $n) $names[] = mb_substr((string)$n, 0, 20);
    $st['names'] = $names; $st['nv'] = (int)$in['nv']; $changed = true;
  }
  if ($changed) {
    $st['rev'] = (int)$st['rev'] + 1;
    ftruncate($fp, 0); rewind($fp);
    fwrite($fp, json_encode($st));
    fflush($fp);
  }
}
flock($fp, LOCK_UN);
fclose($fp);

// Son görülme: istek "ben=0|1|2" taşıyorsa o oyuncunun zamanı sunucu saatiyle güncellenir (ayrı dosyada, tabloya dokunmaz).
$now = (int)round(microtime(true) * 1000);
// "undo=p&prev=X": p yanlışlıkla seçildi; p çevrimdışı sayılır ve son görülmesi X'e geri döner (arada gerçekten girmediyse).
$seen = [0, 0, 0]; $off = [0, 0, 0];
$sf = @fopen(substr($file, 0, -5) . '-seen.json', 'c+');
if ($sf) {
  $ben = isset($_GET['ben']) && is_numeric($_GET['ben']) ? (int)$_GET['ben'] : -1;
  $undo = isset($_GET['undo']) && is_numeric($_GET['undo']) ? (int)$_GET['undo'] : -1;
  $write = ($ben >= 0 && $ben < 3) || ($undo >= 0 && $undo < 3);
  flock($sf, $write ? LOCK_EX : LOCK_SH);
  $r = json_decode(stream_get_contents($sf), true);
  if (is_array($r) && isset($r['seen'], $r['off'])) { $seen = array_map('intval', $r['seen']); $off = array_map('intval', $r['off']); }
  elseif (is_array($r) && count($r) === 3) $seen = array_map('intval', array_values($r));
  if ($undo >= 0 && $undo < 3) {
    $off[$undo] = $now;
    $prev = isset($_GET['prev']) && is_numeric($_GET['prev']) ? max(0, min((int)$_GET['prev'], $now)) : 0;
    if ($seen[$undo] <= $now) $seen[$undo] = $prev;
  }
  if ($ben >= 0 && $ben < 3 && $ben !== $undo) $seen[$ben] = $now;
  if ($write) { ftruncate($sf, 0); rewind($sf); fwrite($sf, json_encode(['seen' => $seen, 'off' => $off])); fflush($sf); }
  flock($sf, LOCK_UN); fclose($sf);
}

$rev = (int)$st['rev'];
if (!$post && isset($_GET['rev']) && (int)$_GET['rev'] === $rev) { echo json_encode(['ok' => true, 'rev' => $rev, 'same' => true, 'seen' => $seen, 'off' => $off, 'now' => $now]); exit; }
echo json_encode(['ok' => true, 'rev' => $rev, 'seen' => $seen, 'off' => $off, 'now' => $now, 'state' => ['A' => $st['A'], 'D' => $st['D'], 'E' => $st['E'], 'X' => $st['X'], 'names' => $st['names'], 'nv' => $st['nv'], 'price' => $st['price'], 'pv' => $st['pv']]]);
