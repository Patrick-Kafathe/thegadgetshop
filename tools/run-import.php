<?php
// Command line / GitHub Actions: php tools/run-import.php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require __DIR__.'/import.php';
$urls = productUrls($argv[1] ?? 'https://www.thegadgetshopkenya.com');
if (!$urls) { fwrite(STDERR, "No products found. Is the old site still online?\n"); exit(1); }
$got = [];
foreach ($urls as $i => $u) { $p = importProduct($u); if ($p) $got[$p['id']] = $p; echo ($i+1).'/'.count($urls).' '.($p['name'] ?? 'skipped')."\n"; usleep(300000); }
if (!$got) { fwrite(STDERR, "Nothing copied.\n"); exit(1); }
$f = __DIR__.'/../data/data.json';
$d = mergeProducts(json_decode(file_get_contents($f), true), array_values($got));
file_put_contents($f, json_encode($d, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
file_put_contents(__DIR__.'/../data/data.js', 'window.LOCALDATA='.file_get_contents($f).';');
echo count($got)." products imported\n";
