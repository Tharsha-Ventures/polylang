<?php
/** Routing safety checks restricted to the disposable local fixture. */
use EldersTalent\Polylang\Urls;
global $wpdb;
if (!defined('WP_CLI') || !WP_CLI || $wpdb->prefix !== 'etc1209_' ||
    get_option('blogname') !== 'Canonical workflow fixture' ||
    !preg_match('/^(127\.0\.0\.1|localhost)(:\d+)?$/D', DB_HOST)) {
 throw new RuntimeException('Disposable local URL fixture required.');
}
$check = static function ($name, $condition) {
 if (!$condition) { throw new RuntimeException($name); }
 echo 'PASS ' . $name . PHP_EOL;
};
$options = PLL()->options;
update_option('et_pll_language_urls_flush','1');
Urls::maybe_flush();
$polylang = PLL();
$polylang->curlang = $polylang->model->get_language('en');
$polylang->links = new PLL_Frontend_Links($polylang);
$original_hide = $options['hide_default'];
$original_structure = get_option('permalink_structure');
$url = 'http://127.0.0.1:8085/product/original/';
$post = (object)array('ID'=>7,'post_type'=>'product');
$rules = array('product/([^/]+)/([0-9]+)/?$'=>'index.php?product=$matches[1]&page=$matches[2]');
try {
 $check('English language home includes explicit prefix', pll_home_url('en') === 'http://127.0.0.1:8085/en/');
 $check('Canonical type remains outside linked-post translation model', !pll_is_translated_post_type('product'));
 $check('Canonical permalink includes explicit English prefix', Urls::post_link($url,$post) === 'http://127.0.0.1:8085/en/product/original/');
 $localized = Urls::rewrite_rules($rules);
 $prefixed = array_filter($localized, static function ($pattern) { return strpos($pattern,'(en|') === 0; }, ARRAY_FILTER_USE_KEY);
 $check('Language rewrite shifts captures without changing content identity', count($prefixed) === 1 && reset($prefixed) === 'index.php?lang=$matches[1]&product=$matches[2]&page=$matches[3]' && $localized['product/([^/]+)/([0-9]+)/?$'] === $rules['product/([^/]+)/([0-9]+)/?$']);
 $options->set('hide_default',true);
 $check('Unmigrated URL settings keep original links and rules', Urls::post_link($url,$post) === $url && Urls::rewrite_rules($rules) === $rules);
 $options->set('hide_default',false);
 update_option('permalink_structure','');
 $check('Plain permalinks keep original links and rules without redirect loop', Urls::post_link($url,$post) === $url && Urls::rewrite_rules($rules) === $rules);
} finally {
 $options->set('hide_default',$original_hide);
 update_option('permalink_structure',$original_structure);
}
