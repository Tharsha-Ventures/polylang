<?php
/** Run only against the disposable local canonical fixture with WooCommerce active. */
use EldersTalent\Polylang\Translations;
global $wpdb;
if (!defined('WP_CLI') || !WP_CLI || $wpdb->prefix !== 'etc1209_' ||
    get_option('blogname') !== 'Canonical workflow fixture' ||
    !preg_match('/^(127\.0\.0\.1|localhost)(:\d+)?$/D', DB_HOST) ||
    !class_exists('WC_Product_Simple') || function_exists('pll_current_language')) {
 throw new RuntimeException('Isolated WooCommerce fixture without active Polylang required.');
}
if (!function_exists('pll_current_language')) {
 function pll_current_language($field = 'slug') { return $GLOBALS['description_language'] ?? 'en'; }
}
require_once __DIR__ . '/../src/elderstalent/translations.php';
Translations::boot();
$checks = 0;
$verify = static function ($label, $condition) use (&$checks) {
 if (!$condition) { throw new RuntimeException($label); }
 $checks++; echo 'PASS ' . $label . PHP_EOL;
};
$product = new WC_Product_Simple();
$product->set_name('Source product');
$product->set_description('<p>Source description</p>');
$product->set_short_description('Source summary');
$product->set_regular_price('19.50');
$product->set_manage_stock(true);
$product->set_stock_quantity(7);
$id = $product->save();
try {
 foreach (array_keys(Translations::locales()) as $language) {
  if ($language === 'en') { continue; }
  Translations::save('post', $id, array($language=>array('content'=>'<p>'.$language.' description</p>', 'excerpt'=>$language.' summary')));
  $GLOBALS['description_language'] = $language;
  $current = wc_get_product($id);
  $verify($language . ' actual Woo getters localize both descriptions',
    $current->get_description() === '<p>'.$language.' description</p>' && $current->get_short_description() === $language.' summary');
  $verify($language . ' edit context and transactional values retain source',
    $current->get_description('edit') === '<p>Source description</p>' && $current->get_short_description('edit') === 'Source summary' &&
    $current->get_id() === $id && (float)$current->get_price() === 19.5 && $current->get_stock_quantity() === 7);
 }
 $GLOBALS['description_language'] = 'en';
 $verify('English getter and persisted post remain unchanged',
   wc_get_product($id)->get_description() === '<p>Source description</p>' &&
   get_post($id)->post_content === '<p>Source description</p>' && get_post($id)->post_excerpt === 'Source summary');
 $GLOBALS['description_language'] = 'ta';
 delete_post_meta($id, '_et_i18n_ta_content');
 $verify('Missing description falls back independently of translated summary',
   wc_get_product($id)->get_description() === '<p>Source description</p>' && wc_get_product($id)->get_short_description() === 'ta summary');
 wp_update_post(array('ID'=>$id,'post_password'=>'fixture-only'));
 $verify('Password protection blocks both translated getters',
   wc_get_product($id)->get_description() === '<p>Source description</p>' && wc_get_product($id)->get_short_description() === 'Source summary');
} finally {
 wp_delete_post($id, true);
}
echo 'Completed ' . $checks . ' real WooCommerce description checks.' . PHP_EOL;
