<?php
/** HTTP acceptance checks against the disposable loopback fixture only. */
$manifest = json_decode(file_get_contents($argv[1] ?? ''), true);
$phase = $argv[2] ?? 'visible';
if (!in_array($phase,array('visible','disabled','restored','core','core-restored','urls'),true)) { throw new RuntimeException('Unknown HTTP test phase'); }
$base = 'http://127.0.0.1:8085';
if (!is_array($manifest) || !isset($manifest['urls']['en'], $manifest['urls']['hi'], $manifest['urls']['ta'], $manifest['product_url'])) { throw new RuntimeException('Fixture manifest required'); }
foreach (array_merge(array_values($manifest['urls']), array($manifest['product_url'])) as $url) {
 if (strpos($url, $base . '/') !== 0) { throw new RuntimeException('Loopback fixture URLs required'); }
}
$checks = 0;
$check = static function ($name, $condition) use (&$checks, $phase) {
 if (!$condition) { throw new RuntimeException($phase . ': ' . $name); }
 ++$checks; echo 'PASS ' . $phase . ': ' . $name . PHP_EOL;
};
$fetch = static function ($url) use ($base) {
 if (strpos($url, $base . '/') !== 0) { throw new RuntimeException('Only loopback fixture HTTP requests are allowed'); }
 $context = stream_context_create(array('http'=>array('follow_location'=>0,'ignore_errors'=>true,'timeout'=>20)));
 $body = file_get_contents($url, false, $context);
 $headers = $http_response_header ?? array();
 preg_match('/\s(\d{3})\s/', $headers[0] ?? '', $status);
 $location = ''; $content_type = '';
 foreach ($headers as $header) {
  if (stripos($header, 'Location:') === 0) { $location = trim(substr($header,9)); }
  if (stripos($header, 'Content-Type:') === 0) { $content_type = trim(substr($header,13)); }
 }
 return array('status'=>(int)($status[1] ?? 0),'body'=>$body,'location'=>$location,'type'=>$content_type);
};
$xml = static function ($url) use ($fetch, $check) {
 $response = $fetch($url);
 $check('XML endpoint returns HTTP 200: ' . $url, $response['status'] === 200);
 $check('XML content type: ' . $url, stripos($response['type'],'xml') !== false);
 $document = new DOMDocument();
 $check('XML parses without HTML/errors: ' . $url, $document->loadXML($response['body'], LIBXML_NONET));
 $urls = array(); foreach ($document->getElementsByTagName('loc') as $node) { $urls[] = $node->textContent; }
 return $urls;
};

if ($phase === 'urls') {
 $english = $manifest['product_url'];
 $tamil = str_replace($base . '/en/', $base . '/ta/', $english);
 $legacy = str_replace($base . '/en/', $base . '/', $english);
 $en = $fetch($english); $ta = $fetch($tamil);
 $check('English home uses /en/ and returns 200', $fetch($base.'/en/')['status'] === 200);
 $check('English and Tamil product prefixes both return 200', $en['status'] === 200 && $ta['status'] === 200);
 $check('Both language URLs preserve the original product ID', strpos($en['body'],'postid-'.$manifest['product']) !== false && strpos($ta['body'],'postid-'.$manifest['product']) !== false);
 $check('Tamil product body uses the saved Tamil translation', strpos($ta['body'],'தமிழ் தயாரிப்பு') !== false);
 $check('English product body retains its original title', strpos($en['body'],'Canonical HTTP product') !== false);
 $check('Tamil document language is ta-IN', strpos($ta['body'],'<html lang="ta-IN"') !== false);
 $check('Tamil SEO title uses the translated title', strpos($ta['body'],'<title>தமிழ் தயாரிப்பு') !== false);
 $check('English product self-canonical uses /en/', strpos($en['body'],'rel="canonical" href="'.$english.'"') !== false);
 $check('Tamil product self-canonical uses /ta/', strpos($ta['body'],'rel="canonical" href="'.$tamil.'"') !== false);
 $check('Product alternate links retain the same entity in English and Tamil', strpos($ta['body'],'href="'.$english.'" hreflang="en"') !== false && strpos($ta['body'],'href="'.$tamil.'" hreflang="ta"') !== false);
 $old = $fetch($legacy);
 $check('Legacy unprefixed URL redirects to English version', $old['status'] === 302 && $old['location'] === $english);
 $query = $fetch($legacy.'?lang=ta');
 $check('Legacy lang query redirects to translated Tamil version', $query['status'] === 302 && $query['location'] === $tamil);
 $conflict = $fetch($english.'?lang=ta');
 $check('Explicit path prefix wins over conflicting query language', $conflict['status'] === 302 && $conflict['location'] === $english);
 $unknown = $fetch($legacy.'?lang=xx');
 $check('Unsupported language query falls back to English URL', $unknown['status'] === 302 && $unknown['location'] === $english);
 $hidden = $fetch(str_replace('/en/','/hi/',$english));
 $check('Hidden product language falls back to same English entity', $hidden['status'] === 302 && $hidden['location'] === $english);
 $action = $fetch($legacy.'?add-to-cart='.$manifest['product']);
 $check('Legacy product action URL is not replayed through a redirect', $action['status'] === 200);
} elseif ($phase === 'core' || $phase === 'core-restored') {
 $restored = $phase === 'core-restored';
 $index = $xml($base . '/wp-sitemap.xml');
 $regional = preg_grep('~/(?:hi|ta)/|[?&]lang=(?:hi|ta)~', $index);
 $check('Core regional sitemap visibility matches policy', $restored ? count($regional) >= 2 : empty($regional));
 $pages = array_values(array_filter($index, static fn($url)=>strpos($url,'posts-page') !== false));
 $check('Core index provides an English page sitemap', !empty($pages));
 $locations = $xml($pages[0]);
 $check('Core XML retains the English page and excludes hidden pages', in_array($manifest['urls']['en'],$locations,true) && !in_array($manifest['urls']['hi'],$locations,true) && !in_array($manifest['urls']['ta'],$locations,true));
 $products = array_values(array_filter($index, static fn($url)=>strpos($url,'posts-product') !== false));
 $check('Core index retains a canonical product sitemap', !empty($products));
 $product_locations = $xml($products[0]);
 $check('Core product XML preserves canonical URL', in_array($manifest['product_url'],$product_locations,true));
 if ($restored) {
  $hindi = array_values(array_filter($pages, static fn($url)=>strpos($url,'/hi/') !== false || strpos($url,'lang=hi') !== false));
  $check('Core index restores Hindi page sitemap', !empty($hindi));
  $hindi_locations = $xml($hindi[0]);
  $check('Core Hindi XML restores its original linked page URL', in_array($manifest['urls']['hi'],$hindi_locations,true));
 }
} else {
 $index = $xml($base . '/sitemap_index.xml');
 $check('Yoast index links the page sitemap', in_array($base . '/page-sitemap.xml',$index,true));
 $locations = $xml($base . '/page-sitemap.xml');
 $check('English page retained in sitemap XML', in_array($manifest['urls']['en'],$locations,true));
 $check('Hindi sitemap visibility matches policy', in_array($manifest['urls']['hi'],$locations,true) === ($phase === 'restored'));
 $check('Tamil sitemap visibility matches policy', in_array($manifest['urls']['ta'],$locations,true) === ($phase !== 'disabled'));
 $products = $xml($base . '/product-sitemap.xml');
 $check('Canonical product URL retained in sitemap XML', in_array($manifest['product_url'],$products,true));
 $english = $fetch($manifest['urls']['en']);
 $check('English page has its own canonical URL', $english['status'] === 200 && strpos($english['body'],'rel="canonical" href="'.$manifest['urls']['en'].'"') !== false);
 $product = $fetch($manifest['product_url'].'?lang=ta');
 $check('Explicit English product prefix wins over language query', $product['status'] === 302 && $product['location'] === $manifest['product_url']);
 $hindi = $fetch($manifest['urls']['hi']);
 $check('Hindi direct URL matches policy', $phase === 'restored' ? $hindi['status'] === 200 : ($hindi['status'] === 302 && $hindi['location'] === $manifest['urls']['en']));
 $tamil = $fetch($manifest['urls']['ta']);
 $check('Tamil direct URL matches policy', $phase === 'disabled' ? ($tamil['status'] === 302 && $tamil['location'] === $manifest['urls']['en']) : $tamil['status'] === 200);
 $check('English metadata Hindi alternate matches policy', (strpos($english['body'],'hreflang="hi"') !== false) === ($phase === 'restored'));
}
echo 'Completed ' . $checks . ' HTTP checks for ' . $phase . '.' . PHP_EOL;
