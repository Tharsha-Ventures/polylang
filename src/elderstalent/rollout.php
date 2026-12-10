<?php
/** User-facing language availability. GPL-3.0-or-later. */
namespace EldersTalent\Polylang;

defined('ABSPATH') || exit;

final class Rollout {
 private static $hidden_language = null;
 public static function boot() {
  add_action('admin_menu', array(__CLASS__, 'menu'), 31);
  add_action('admin_post_et_pll_rollout', array(__CLASS__, 'save'));
  add_filter('pll_get_current_language', array(__CLASS__, 'current_language'));
  add_action('template_redirect', array(__CLASS__, 'redirect_hidden_language'), 0);
  add_filter('et_pll_switcher_locale_visible', array(__CLASS__, 'switcher_visible'), 10, 2);
  add_filter('pll_rel_hreflang_attributes', array(__CLASS__, 'visible_hreflangs'), 99);
  add_filter('et_pll_sitemap_languages', array(__CLASS__, 'sitemap_languages'), 99);
  add_filter('wpseo_sitemap_entry', array(__CLASS__, 'sitemap_entry'), 99, 3);
  add_filter('wpseo_enable_xml_sitemap_transient_caching', '__return_false', 99);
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
  self::$hidden_language = $language->slug;
  return PLL()->model->get_language('en') ?: $language;
 }

 public static function switcher_visible($visible, $locale) {
  return $visible && (is_admin() || in_array($locale, self::visible_locales(), true));
 }

 public static function visible_hreflangs($links) {
  $visible = self::visible_locales();
  foreach ($links as $code => $url) {
   if ('x-default' === strtolower($code)) { continue; }
   // Polylang emits either a base language or a regional BCP 47 tag.
   $language = strtolower(explode('-', str_replace('_', '-', $code))[0]);
   if (!in_array($language, $visible, true)) { unset($links[$code]); }
  }
  return $links;
 }

 public static function sitemap_languages($languages) {
  $visible = self::visible_locales();
  return array_values(array_filter($languages, static function ($language) use ($visible) {
   $slug = is_object($language) ? $language->slug : $language;
   return in_array($slug, $visible, true);
  }));
 }

 public static function sitemap_entry($entry, $type, $object) {
  if (!$entry) { return $entry; }
  $language = false;
  if ('post' === $type && isset($object->ID)) {
   $language = pll_get_post_language($object->ID, 'slug');
  } elseif ('term' === $type && isset($object->term_id)) {
   $language = pll_get_term_language($object->term_id, 'slug');
  }
  // Unassigned and canonical single-ID entities retain their original entries.
  return $language && self::locale($language) !== $language ? false : $entry;
 }

 public static function redirect_hidden_language() {
  if (is_admin() || wp_doing_ajax() || (defined('REST_REQUEST') && REST_REQUEST) ||
      !in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', array('GET', 'HEAD'), true) ||
      (is_preview() && current_user_can('edit_posts'))) { return; }
  $language = self::$hidden_language ?: pll_current_language('slug');
  if (is_singular()) {
   $language = pll_get_post_language(get_queried_object_id(), 'slug') ?: $language;
  } elseif (is_category() || is_tag() || is_tax()) {
   $language = pll_get_term_language(get_queried_object_id(), 'slug') ?: $language;
  }
  if (!$language || self::locale($language) === $language) { return; }

  $url = pll_home_url('en');
  if (is_singular()) {
   $id = pll_get_post(get_queried_object_id(), 'en');
   if (class_exists(Urls::class) && in_array(get_post_type(get_queried_object_id()), Translations::types(), true)) { $id = get_queried_object_id(); }
   if ($id) { $url = get_permalink($id); }
  } elseif (is_category() || is_tag() || is_tax()) {
   $id = pll_get_term(get_queried_object_id(), 'en');
   if (class_exists(Urls::class) && in_array(get_queried_object()->taxonomy, Translations::taxonomies(), true)) { $id = get_queried_object_id(); }
   if ($id) {
    $term_url = get_term_link($id);
    if (!is_wp_error($term_url)) { $url = $term_url; }
   }
  } elseif (class_exists(Urls::class) && is_post_type_archive(Translations::types())) {
   $type = get_query_var('post_type');
   $type = is_array($type) ? reset($type) : $type;
   $url = Urls::with_language(get_post_type_archive_link($type), 'en');
  }
  if ($url) {
   nocache_headers();
   wp_safe_redirect($url, 302, 'EldersTalent language availability');
   exit;
  }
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
