<?php
// Sigara tablosu: ortak tabloyu sunucuda saklayan küçük API.
// GET  api.php?oda=KOD[&rev=N]  -> {"ok":true,"rev":N,"state":{...}}  (rev aynıysa "same":true)
// POST api.php?oda=KOD  gövde: {"A":[...],"D":[...],"names":[...],"nv":T}  -> birleştirilmiş durum
// Birleştirme kuralı: her oyuncu ve dakika için en yeni ekleme (A) ve silme (D) zamanı tutulur.
// Hiçbir istek veriyi silemez veya geri alamaz; sadece daha yeni zamanlar yazılır.

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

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

$rev = (int)$st['rev'];
if (!$post && isset($_GET['rev']) && (int)$_GET['rev'] === $rev) { echo json_encode(['ok' => true, 'rev' => $rev, 'same' => true]); exit; }
echo json_encode(['ok' => true, 'rev' => $rev, 'state' => ['A' => $st['A'], 'D' => $st['D'], 'names' => $st['names'], 'nv' => $st['nv']]]);
