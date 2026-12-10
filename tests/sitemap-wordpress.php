<?php
/** Actual core and Yoast providers, restricted to the disposable local fixture. */
global $wpdb;
if (!defined('WP_CLI') || !WP_CLI || $wpdb->prefix !== 'etc1209_' ||
    get_option('blogname') !== 'Canonical workflow fixture' ||
    !preg_match('/^(127\.0\.0\.1|localhost)(:\d+)?$/D', DB_HOST)) {
 throw new RuntimeException('Disposable local sitemap fixture required.');
}
if (!class_exists('WPSEO_Post_Type_Sitemap_Provider')) { throw new RuntimeException('Yoast must be active in fixture'); }

$previous = get_option('et_pll_language_rollout', null);
$ids = array();
$terms = array();
$check = static function ($name, $condition) {
 if (!$condition) { throw new RuntimeException($name); }
 echo 'PASS ' . $name . PHP_EOL;
};
foreach (array('en','hi','ta') as $language) {
 $ids[$language] = wp_insert_post(array('post_type'=>'page','post_status'=>'publish','post_title'=>'Sitemap fixture ' . $language));
 pll_set_post_language($ids[$language], $language);
}
pll_save_post_translations($ids);
foreach (array('en','hi','ta') as $language) {
 $term = wp_insert_term('Sitemap category ' . $language, 'category');
 if (is_wp_error($term)) { throw new RuntimeException($term->get_error_message()); }
 $terms[$language] = $term['term_id'];
 pll_set_term_language($terms[$language], $language);
}
pll_save_term_translations($terms);
register_post_type('product', array('public'=>true,'label'=>'Fixture products'));
$product = wp_insert_post(array('post_type'=>'product','post_status'=>'publish','post_title'=>'Canonical sitemap product'));
$polylang = PLL();
$polylang->curlang = $polylang->model->get_language('en');
$core = new PLL_Multilingual_Sitemaps_Provider(new WP_Sitemaps_Posts(), $polylang->links_model);
$yoast = new WPSEO_Post_Type_Sitemap_Provider();
$yoast_terms = new WPSEO_Taxonomy_Sitemap_Provider();
if (!class_exists('PLL_WPSEO')) { require_once dirname(__DIR__) . '/src/integrations/wpseo/wpseo.php'; }
$compat = new PLL_WPSEO();
// Reproduce Yoast's sitemap query context so Polylang doesn't restrict terms
// to the current page language before the provider can inspect them.
global $wp_query;
$old_query = $wp_query->query;
$wp_query->query['sitemap'] = 'category';
add_filter('get_terms_args', array($compat, 'wpseo_remove_terms_filter'));
add_filter('wpseo_sitemap_exclude_empty_terms_taxonomy', '__return_false');
add_filter('wpseo_sitemap_exclude_empty_terms', '__return_false');
$locations = static function () use ($yoast) { return array_column($yoast->get_sitemap_links('page', 1000, 1), 'loc'); };

try {
 update_option('et_pll_language_rollout', array('wordpress'=>array('enabled'=>true,'locales'=>array('en','ta'))));
 $names = array_column($core->get_sitemap_type_data(), 'name');
 $check('Core sitemap index omits hidden Hindi language pages', !in_array('page---pll-sep---hi', $names, true) && in_array('page---pll-sep---ta', $names, true));
 $list = $locations();
 $check('Yoast omits hidden linked Hindi page', !in_array(get_permalink($ids['hi']), $list, true));
 $check('Yoast retains visible English and Tamil pages', in_array(get_permalink($ids['en']), $list, true) && in_array(get_permalink($ids['ta']), $list, true));
 $check('Yoast transient sitemap caching disabled for policy changes', false === apply_filters('wpseo_enable_xml_sitemap_transient_caching', true));
 $term_links = array_column($yoast_terms->get_sitemap_links('category',1000,1), 'loc');
 $check('Yoast omits hidden Hindi category and retains Tamil category', !in_array(get_term_link($terms['hi']),$term_links,true) && in_array(get_term_link($terms['ta']),$term_links,true));

 update_option('et_pll_language_rollout', array('wordpress'=>array('enabled'=>false,'locales'=>array('en','hi','ta'))));
 $names = array_column($core->get_sitemap_type_data(), 'name');
 $check('Core sitemap index becomes English only on master disable', !in_array('page---pll-sep---hi', $names, true) && !in_array('page---pll-sep---ta', $names, true) && in_array('page---pll-sep---en', $names, true));
 $list = $locations();
 $check('Yoast removes Tamil immediately after master disable', !in_array(get_permalink($ids['ta']), $list, true));
 $products = array_column($yoast->get_sitemap_links('product',1000,1), 'loc');
 $check('Yoast preserves canonical single-ID product URL while multilingual views are disabled', in_array(get_permalink($product),$products,true));
 $check('Core retains the untranslated canonical product sitemap', in_array('product',$names,true));

 update_option('et_pll_language_rollout', array('wordpress'=>array('enabled'=>true,'locales'=>array('en','hi','ta'))));
 $names = array_column($core->get_sitemap_type_data(), 'name');
 $check('Core sitemap index restores Hindi after re-enable', in_array('page---pll-sep---hi', $names, true));
 $check('Yoast restores the same Hindi page URL after re-enable', in_array(get_permalink($ids['hi']), $locations(), true));
 $term_links = array_column($yoast_terms->get_sitemap_links('category',1000,1), 'loc');
 $check('Yoast restores the same Hindi category URL after re-enable', in_array(get_term_link($terms['hi']),$term_links,true));
} finally {
 foreach ($ids as $id) { wp_delete_post($id, true); }
 foreach ($terms as $id) { wp_delete_term($id, 'category'); }
 wp_delete_post($product, true);
 remove_filter('wpseo_sitemap_exclude_empty_terms_taxonomy', '__return_false');
 remove_filter('wpseo_sitemap_exclude_empty_terms', '__return_false');
 remove_filter('get_terms_args', array($compat, 'wpseo_remove_terms_filter'));
 $wp_query->query = $old_query;
 if (null === $previous) { delete_option('et_pll_language_rollout'); }
 else { update_option('et_pll_language_rollout', $previous); }
}
