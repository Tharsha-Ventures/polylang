<?php
/** User-facing language availability. GPL-3.0-or-later. */
namespace EldersTalent\Polylang;

defined('ABSPATH') || exit;

final class Rollout {
 public static function boot() {
  add_action('admin_menu', array(__CLASS__, 'menu'), 31);
  add_action('admin_post_et_pll_rollout', array(__CLASS__, 'save'));
  add_filter('pll_get_current_language', array(__CLASS__, 'current_language'));
  add_filter('et_pll_switcher_locale_visible', array(__CLASS__, 'switcher_visible'), 10, 2);
 }

 public static function visible_locales() {
  $policy = self::policy('wordpress');
  if (empty($policy['enabled'])) { return array('en'); }
  $locales = is_array($policy['locales'] ?? null) ? array_filter($policy['locales'], 'is_string') : array();
  return array_values(array_unique(array_merge(array('en'), array_intersect(array_keys(Translations::locales()), $locales))));
 }

 public static function locale($locale) {
  return in_array($locale, self::visible_locales(), true) ? $locale : 'en';
 }

 public static function current_language($language) {
  if (is_admin() || !$language || self::locale($language->slug) === $language->slug) { return $language; }
  return PLL()->model->get_language('en') ?: $language;
 }

 public static function switcher_visible($visible, $locale) {
  return $visible && (is_admin() || in_array($locale, self::visible_locales(), true));
 }

 public static function menu() {
  add_submenu_page('mlang', 'Language availability', 'Language availability', 'manage_options', 'et-pll-rollout', array(__CLASS__, 'page'));
 }

 public static function policy($scope) {
  $all = get_option('et_pll_language_rollout', array());
  $policy = is_array($all) ? ($all[$scope] ?? array()) : array();
  return is_array($policy) ? $policy : array();
 }

 public static function page() {
  if (!current_user_can('manage_options')) { return; }
  echo '<div class="wrap"><h1>Language availability</h1><p>Choose the languages users can view. Translation generation and editing remain available for every supported language.</p>';
  echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
  wp_nonce_field('et_pll_rollout');
  echo '<input type="hidden" name="action" value="et_pll_rollout">';
  foreach (array('app'=>'Expo and Laravel', 'wordpress'=>'WordPress') as $scope=>$label) {
   $policy = self::policy($scope);
   echo '<fieldset><h2>'.esc_html($label).'</h2><p><label><input type="checkbox" name="policies['.$scope.'][enabled]" value="1" '.checked(!empty($policy['enabled']), true, false).'> Enable multilingual user views</label></p>';
   foreach (Translations::locales() as $locale=>$language) {
    $selected = 'en' === $locale || in_array($locale, (array)($policy['locales'] ?? array()), true);
    echo '<p><label><input type="checkbox" name="policies['.$scope.'][locales][]" value="'.esc_attr($locale).'" '.checked($selected, true, false).('en' === $locale ? ' disabled' : '').'> '.esc_html($language[0]).'</label></p>';
   }
   echo '</fieldset>';
  }
  submit_button('Save language availability');
  echo '</form></div>';
 }

 public static function save() {
  if (!current_user_can('manage_options')) { wp_die('You cannot change language availability.', '', array('response'=>403)); }
  check_admin_referer('et_pll_rollout');
  $submitted = wp_unslash($_POST['policies'] ?? array());
  $result = array();
  foreach (array('app', 'wordpress') as $scope) {
   $input = is_array($submitted) && is_array($submitted[$scope] ?? null) ? $submitted[$scope] : array();
   $locales = is_array($input['locales'] ?? null) ? array_filter($input['locales'], 'is_string') : array();
   $result[$scope] = array('enabled'=>($input['enabled'] ?? '') === '1', 'locales'=>array_values(array_unique(array_merge(array('en'), array_intersect(array_keys(Translations::locales()), $locales)))));
  }
  update_option('et_pll_language_rollout', $result, false);
  wp_safe_redirect(admin_url('admin.php?page=et-pll-rollout&saved=1'));
  exit;
 }
}
