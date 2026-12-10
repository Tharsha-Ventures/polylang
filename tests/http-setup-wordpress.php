<?php
/** Seed HTTP SEO checks only inside the disposable local fixture. */
global $wpdb;
if (!defined('WP_CLI') || !WP_CLI || $wpdb->prefix !== 'etc1209_' ||
    get_option('blogname') !== 'Canonical workflow fixture' ||
    !preg_match('/^(127\.0\.0\.1|localhost)(:\d+)?$/D', DB_HOST)) {
 throw new RuntimeException('Disposable local HTTP fixture required.');
}
if (($args[0] ?? '') === 'manifest') {
 $data = json_decode(file_get_contents($args[1] ?? ''), true);
 if (!is_array($data) || !isset($data['pages'], $data['product'])) { throw new RuntimeException('Seed manifest required'); }
 $data['urls'] = array_map('get_permalink', $data['pages']);
 $data['product_url'] = get_permalink($data['product']);
 echo wp_json_encode($data, JSON_PRETTY_PRINT) . PHP_EOL;
 return;
}
if (isset($args[0]) && in_array($args[0], array('visible','disabled','restored'), true)) {
 update_option('et_pll_language_rollout', array('wordpress'=>array('enabled'=>$args[0] !== 'disabled','locales'=>$args[0] === 'visible' ? array('en','ta') : array('en','hi','ta'))));
 echo 'Fixture policy: ' . $args[0] . PHP_EOL;
 return;
}
wp_set_current_user(get_user_by('login','canonical_fixture_admin')->ID);
EldersTalent\Polylang\Translations::seed();
global $wp_rewrite;
$wp_rewrite->set_permalink_structure('/%postname%/');
// Changing permalink structure reinitializes rewrite state in this CLI request.
register_post_type('product', array('public'=>true,'label'=>'Fixture products','rewrite'=>array('slug'=>'product')));
EldersTalent\Polylang\Urls::configure();
update_option('et_pll_language_rollout', array('wordpress'=>array('enabled'=>true,'locales'=>array('en','ta'))));
$ids = array();
foreach (array('en','hi','ta') as $language) {
 $ids[$language] = wp_insert_post(array('post_type'=>'page','post_status'=>'publish','post_title'=>'HTTP fixture ' . $language,'post_content'=>'HTTP fixture ' . $language));
 pll_set_post_language($ids[$language], $language);
}
pll_save_post_translations($ids);
$product = wp_insert_post(array('post_type'=>'product','post_status'=>'publish','post_title'=>'Canonical HTTP product','post_content'=>'Canonical HTTP product'));
update_post_meta($product,'_et_i18n_ta_title','தமிழ் தயாரிப்பு');
flush_rewrite_rules(false);
echo wp_json_encode(array('pages'=>$ids,'product'=>$product,'urls'=>array_map('get_permalink',$ids),'product_url'=>get_permalink($product)), JSON_PRETTY_PRINT) . PHP_EOL;
