<?php
// Admin and order API for PHP hosting (Truehost cPanel).
const DATA = __DIR__.'/data/data.json';
const ORDERS = __DIR__.'/data/orders.php';
const QUEUE = __DIR__.'/data/import.php';
const PASS = __DIR__.'/data/pass.php';
ini_set('display_errors', '0');
header('Content-Type: application/json');
session_set_cookie_params(['httponly'=>true,'samesite'=>'Strict','secure'=>!empty($_SERVER['HTTPS'])]);
session_start();

function out($d, $code = 200) { http_response_code($code); echo json_encode($d); exit; }
function fail($m, $code = 400) { out(['error'=>$m], $code); }
function body() { return json_decode(file_get_contents('php://input'), true) ?: []; }
function readGuarded($f) { if (!is_file($f)) return []; $s = file_get_contents($f); return json_decode(substr($s, strpos($s, "\n") + 1), true) ?: []; }
function writeGuarded($f, $d) { if (file_put_contents($f, "<?php exit; ?>\n".json_encode($d, JSON_INVALID_UTF8_SUBSTITUTE), LOCK_EX) === false) fail('Cannot write to the data folder', 500); }
function writeData($d) {
  if (is_file(DATA)) @copy(DATA, __DIR__.'/data/data.backup.json');
  if (file_put_contents(DATA, json_encode($d, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES), LOCK_EX) === false) fail('Cannot write to the data folder. Set it to 755.', 500);
  // Copy used when the folder is opened offline.
  file_put_contents(__DIR__.'/data/data.js', 'window.LOCALDATA='.file_get_contents(DATA).';', LOCK_EX);
}

$a = $_GET['a'] ?? '';
$in = !empty($_SESSION['admin']);
if ($a === 'status') out(['in'=>$in]);
if (($_SERVER['HTTP_X_TGS'] ?? '') !== '1') fail('Not allowed', 403);

if ($a === 'order') {
  if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 5000) fail('Too large');
  $b = body(); $list = readGuarded(ORDERS);
  array_unshift($list, ['type'=>substr((string)($b['type'] ?? ''),0,40), 'text'=>substr((string)($b['text'] ?? ''),0,2000), 'total'=>(int)($b['total'] ?? 0), 'date'=>date('c')]);
  writeGuarded(ORDERS, array_slice($list, 0, 500)); out(['ok'=>true]);
}
if ($a === 'login') {
  // Slow down password guessing: 8 tries per 15 minutes per address.
  $f = __DIR__.'/data/tries.php'; $t = readGuarded($f); $k = md5($_SERVER['REMOTE_ADDR'] ?? '');
  $recent = array_values(array_filter($t[$k] ?? [], fn($x) => $x > time() - 900));
  if (count($recent) >= 8) fail('Too many tries. Wait 15 minutes.', 429);
  $hash = is_file(PASS) ? (readGuarded(PASS)['hash'] ?? '') : (require __DIR__.'/config.php')['hash'];
  if (!password_verify((string)(body()['password'] ?? ''), $hash)) { $recent[] = time(); $t[$k] = $recent; writeGuarded($f, $t); fail('Wrong password', 401); }
  session_regenerate_id(true); $_SESSION['admin'] = true; out(['ok'=>true]);
}
if (!$in) fail('Please sign in again', 401);
if ($a === 'logout') { $_SESSION = []; session_destroy(); out(['ok'=>true]); }
if ($a === 'orders') out(readGuarded(ORDERS));
if ($a === 'password') {
  $p = (string)(body()['password'] ?? ''); if (strlen($p) < 10) fail('Use at least 10 characters');
  writeGuarded(PASS, ['hash'=>password_hash($p, PASSWORD_DEFAULT)]); out(['ok'=>true]);
}
if ($a === 'save') {
  $d = body(); foreach (['shop','categories','banners','branches','products'] as $k) if (!isset($d[$k]) || !is_array($d[$k])) fail('Incomplete data');
  writeData($d); out(['ok'=>true]);
}
if ($a === 'upload') {
  $f = $_FILES['file'] ?? null;
  if (!$f || $f['error'] || $f['size'] > 6000000) fail('Upload failed. Use a picture under 6 MB.');
  $info = @getimagesize($f['tmp_name']); $ext = [IMAGETYPE_JPEG=>'jpg', IMAGETYPE_PNG=>'png', IMAGETYPE_WEBP=>'webp'][$info[2] ?? 0] ?? null;
  if (!$ext) fail('Only JPG, PNG or WEBP pictures');
  $name = 'images/up-'.bin2hex(random_bytes(6)).'.'.$ext;
  if (!move_uploaded_file($f['tmp_name'], __DIR__.'/'.$name)) fail('Cannot write to the images folder', 500);
  out(['path'=>$name]);
}
require __DIR__.'/tools/import.php';
if ($a === 'list') {
  $urls = productUrls((string)(body()['base'] ?? ''));
  if (!$urls) fail('No products found. Check the old site address, and that it is still online.');
  writeGuarded(QUEUE, []); out(['urls'=>$urls]);
}
if ($a === 'import') {
  set_time_limit(120); $q = readGuarded(QUEUE); $ok = 0;
  foreach (array_slice(body()['urls'] ?? [], 0, 4) as $u) { $p = importProduct((string)$u); if ($p) { $q[$p['id']] = $p; $ok++; } }
  writeGuarded(QUEUE, $q); out(['ok'=>$ok]);
}
if ($a === 'finish') {
  $q = readGuarded(QUEUE); if (!$q) fail('Nothing could be copied. Your products were not changed.');
  $d = json_decode(file_get_contents(DATA), true); $d = mergeProducts($d, array_values($q)); writeData($d); out(['count'=>count($q)]);
}
fail('Unknown request', 404);
