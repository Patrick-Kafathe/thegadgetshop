<?php
// Copies product names, prices, stock and photos from your old Wix site.
if (PHP_SAPI !== 'cli' && !defined('DATA')) { http_response_code(403); exit; }
const ALLOWED = ['www.thegadgetshopkenya.com', 'thegadgetshopkenya.com', 'static.wixstatic.com'];

function get($url) {
  for ($i = 0; $i < 4; $i++) {
    $p = parse_url($url);
    if (($p['scheme'] ?? '') !== 'https' || !in_array($p['host'] ?? '', ALLOWED, true)) return null;
    $c = curl_init($url);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_TIMEOUT=>25, CURLOPT_USERAGENT=>'Mozilla/5.0 (TGSK importer)']);
    $body = curl_exec($c); $code = curl_getinfo($c, CURLINFO_HTTP_CODE); $next = curl_getinfo($c, CURLINFO_REDIRECT_URL); curl_close($c);
    if ($code >= 300 && $code < 400 && $next) { $url = $next; continue; }
    return $code === 200 ? $body : null;
  }
  return null;
}
function productUrls($base) {
  $xml = get(rtrim($base, '/').'/store-products-sitemap.xml');
  if (!$xml) return [];
  preg_match_all('~<loc>\s*([^<]*/product-page/[^<]*?)\s*</loc>~', $xml, $m);
  return array_values(array_unique(array_map('html_entity_decode', $m[1])));
}
function slug($s) { return trim(preg_replace('~[^a-z0-9]+~', '-', strtolower($s)), '-'); }
function category($n) {
  $rules = ['Smart Glasses'=>'glass|eyewear|sunglass', 'Power Banks'=>'power ?bank|powerbank|mah', 'Mounts & Holders'=>'mount|holder|stand|tripod|selfie',
    'Smart Watches'=>'watch', 'Audio'=>'earbud|earphone|headphone|speaker|headset|soundcore|audio|mic', 'Chargers & Cables'=>'charger|cable|adapter|hub|plug',
    'Self Care'=>'massage|trimmer|shaver|brush|dryer'];
  foreach ($rules as $c => $r) if (preg_match("~$r~i", $n)) return $c;
  return 'Accessories';
}
function low($a) { return is_array($a) ? array_change_key_case($a) : []; }
function parseProduct($html) {
  $doc = new DOMDocument(); @$doc->loadHTML('<?xml encoding="utf-8">'.$html);
  $meta = []; foreach ($doc->getElementsByTagName('meta') as $m) $meta[$m->getAttribute('property')] = $m->getAttribute('content');
  $ld = [];
  foreach ($doc->getElementsByTagName('script') as $s) if ($s->getAttribute('type') === 'application/ld+json') {
    $j = low(json_decode($s->textContent, true)); if (($j['@type'] ?? '') === 'Product') $ld = $j;
  }
  $offer = low($ld['offers'] ?? []); if (isset($offer[0])) $offer = low($offer[0]);
  $name = trim($ld['name'] ?? explode('|', $meta['og:title'] ?? '')[0]);
  $img = $ld['image'] ?? ($meta['og:image'] ?? ''); if (is_array($img)) { $first = $img[0] ?? $img; $img = is_array($first) ? ($first['contentUrl'] ?? $first['url'] ?? '') : $first; }
  if (!$img) $img = $meta['og:image'] ?? '';
  // Ask Wix for a sensible size instead of the thumbnail in the page.
  if (preg_match('~^(https://static\.wixstatic\.com/media/([^/?]+))~', $img, $m)) $img = $m[1].'/v1/fit/w_900,h_900,q_85/'.$m[2];
  return ['name'=>$name, 'price'=>(int)round((float)str_replace(',', '', (string)($offer['price'] ?? $meta['product:price:amount'] ?? 0))),
    'stock'=>stripos((string)($offer['availability'] ?? $meta['og:availability'] ?? 'InStock'), 'OutOfStock') === false,
    'desc'=>preg_match('~^.{0,600}~su', trim(strip_tags((string)($ld['description'] ?? ''))), $dm) ? $dm[0] : '', 'img'=>$img];
}
function importProduct($url) {
  $html = get($url); if (!$html) return null;
  $p = parseProduct($html);
  // Skip the sample items that come with a Wix template.
  if (!$p['name'] || in_array($p['name'], ['Everyday Leather Tote', 'Artisan Soap Set'], true)) return null;
  $id = slug($p['name']); if (!$id) return null;
  $path = '';
  $bytes = $p['img'] ? get($p['img']) : null;
  if ($bytes && ($info = @getimagesizefromstring($bytes))) {
    $ext = [IMAGETYPE_JPEG=>'jpg', IMAGETYPE_PNG=>'png', IMAGETYPE_WEBP=>'webp'][$info[2]] ?? null;
    if ($ext && file_put_contents(__DIR__."/../images/$id.$ext", $bytes)) $path = "images/$id.$ext";
  }
  return ['id'=>$id, 'name'=>$p['name'], 'price'=>$p['price'], 'cat'=>category($p['name']), 'stock'=>$p['stock'], 'isNew'=>false, 'image'=>$path, 'desc'=>$p['desc']];
}
// The old site is the source of truth; keep categories and photos already set for the same product.
function mergeProducts($d, $new) {
  $old = []; foreach ($d['products'] as $p) $old[$p['id']] = $p;
  foreach ($new as &$p) if (isset($old[$p['id']])) { $p['cat'] = $old[$p['id']]['cat']; if (!$p['image']) $p['image'] = $old[$p['id']]['image']; }
  unset($p);
  // A partial import only updates and adds; a full one replaces the starter list.
  if (count($new) < 0.8 * count($old)) { foreach ($new as $p) $old[$p['id']] = $p; $new = array_values($old); }
  $d['products'] = $new;
  foreach ($new as $p) if (!in_array($p['cat'], $d['categories'], true)) $d['categories'][] = $p['cat'];
  return $d;
}
