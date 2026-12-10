<?php
/** Run with wp eval-file only inside the disposable local rollout fixture. */
use EldersTalent\Polylang\Rollout;

global $wpdb;
if (!defined('WP_CLI') || !WP_CLI || $wpdb->prefix !== 'etc1209_' ||
    get_option('blogname') !== 'Canonical workflow fixture' ||
    !preg_match('/^(127\.0\.0\.1|localhost)(:\d+)?$/D', DB_HOST)) {
 throw new RuntimeException('Disposable local rollout fixture required.');
}

$previous = get_option('et_pll_language_rollout', null);
$polylang = PLL();
$polylang->curlang = $polylang->model->get_language('en');
$polylang->links = new PLL_Frontend_Links($polylang);
$filters = new PLL_Frontend_Filters_Links($polylang);
$urls = static function ($url, $slug) {
 return in_array($slug, array('en','hi','ta'), true) ? 'http://127.0.0.1:8085/?lang=' . $slug : '';
};
add_filter('pll_translation_url', $urls, 99, 2);

$verify_head = static function ($label, $expected) use ($filters) {
 ob_start(); $filters->wp_head(); $html = ob_get_clean();
 preg_match_all('/hreflang="([^"]+)"/', $html, $matches);
 $actual = $matches[1]; sort($actual); sort($expected);
 if ($actual !== $expected) { throw new RuntimeException($label . ': ' . $html); }
 echo 'PASS ' . $label . PHP_EOL;
};

try {
 update_option('et_pll_language_rollout', array('wordpress'=>array('enabled'=>true,'locales'=>array('en','ta'))));
 $verify_head('Rendered head excludes hidden Hindi alternate', array('en','ta'));
 update_option('et_pll_language_rollout', array('wordpress'=>array('enabled'=>false,'locales'=>array('en','ta'))));
 $verify_head('Rendered head exposes only English after disable', array('en'));
 update_option('et_pll_language_rollout', array('wordpress'=>array('enabled'=>true,'locales'=>array('en','hi','ta'))));
 $verify_head('Rendered head restores Hindi after re-enable', array('en','hi','ta'));
} finally {
 remove_filter('pll_translation_url', $urls, 99);
 if (null === $previous) { delete_option('et_pll_language_rollout'); }
 else { update_option('et_pll_language_rollout', $previous); }
}
