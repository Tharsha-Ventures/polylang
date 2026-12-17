<?php
/** Language directories for canonical single-ID content. GPL-3.0-or-later. */
namespace EldersTalent\Polylang;
defined('ABSPATH') || exit;

final class Urls {
 public static function boot() {
  add_action('admin_init', array(__CLASS__, 'configure'), 20);
  add_action('init', array(__CLASS__, 'rewrite_hooks'), 99);
  add_action('wp_loaded', array(__CLASS__, 'maybe_flush'), 99);
  add_filter('post_type_link', array(__CLASS__, 'post_link'), 30, 2);
  add_filter('post_type_archive_link', array(__CLASS__, 'archive_link'), 30, 2);
  add_filter('term_link', array(__CLASS__, 'term_link'), 30, 3);
  add_filter('pll_pre_translation_url', array(__CLASS__, 'translation_url'), 20, 3);
  add_filter('wpseo_canonical', array(__CLASS__, 'canonical'), 30);
  add_filter('wpseo_title', array(__CLASS__, 'seo_title'), 30);
  add_filter('get_canonical_url', array(__CLASS__, 'post_link'), 30, 2);
  add_action('template_redirect', array(__CLASS__, 'legacy_redirect'), 1);
 }

 public static function configure() {
  if (!current_user_can('manage_options') || !get_option('permalink_structure') ||
      get_option('et_pll_language_urls_version') === '1' || !PLL()->model->get_language('en')) { return; }
  $options = PLL()->options;
  foreach (array('force_lang'=>1, 'hide_default'=>false, 'rewrite'=>true) as $key=>$value) {
   if ($options->set($key, $value)->has_errors()) { return; }
  }
  if (!$options->save()) { return; }
  update_option('et_pll_language_urls_version', '1', false);
  update_option('et_pll_language_urls_flush', '1', false);
  // Rebuild on the next request with the new links model, never on every page.
  delete_option('rewrite_rules');
 }

 public static function maybe_flush() {
  if (get_option('et_pll_language_urls_flush') === '1' && PLL()->links_model instanceof \PLL_Links_Directory) {
   PLL()->model->languages->clean_cache();
   flush_rewrite_rules(false);
   delete_option('et_pll_language_urls_flush');
  }
 }

 public static function rewrite_hooks() {
  foreach (array_merge(Translations::all_single_id_types(), Translations::taxonomies()) as $type) {
   add_filter($type . '_rewrite_rules', array(__CLASS__, 'rewrite_rules'), 30);
  }
 }

 public static function rewrite_rules($rules) {
  if (!self::enabled()) { return $rules; }
  global $wp_rewrite;
  $languages = PLL()->model->get_languages_list(array('fields'=>'slug'));
  if (!$languages) { return $rules; }
  $prefix = $wp_rewrite->root . '(' . implode('|', array_map(static function ($language) { return preg_quote($language, '#'); }, $languages)) . ')/';
  $localized = array();
  foreach ($rules as $pattern=>$query) {
   $shifted = preg_replace_callback('/\$matches\[(\d+)\]/', static function ($match) { return '$matches[' . ((int)$match[1] + 1) . ']'; }, $query);
   $localized[$prefix . preg_replace('#^' . preg_quote($wp_rewrite->root, '#') . '#', '', ltrim($pattern, '^'))] = str_replace('?', '?lang=$matches[1]&', $shifted);
  }
  return $localized + $rules;
 }

 public static function with_language($url, $language) {
  return PLL()->links_model->switch_language_in_link(remove_query_arg('lang', $url), $language);
 }

 private static function enabled() {
  return (int) PLL()->options['force_lang'] === 1 && !PLL()->options['hide_default'] &&
   PLL()->options['rewrite'] && get_option('permalink_structure') && PLL()->links_model instanceof \PLL_Links_Directory;
 }

 private static function link_language() {
  if (is_admin() || (defined('WP_CLI') && WP_CLI) || get_query_var('sitemap')) { return 'en'; }
  return Translations::active();
 }

 public static function post_link($url, $post) {
  return self::enabled() && $url && $post && in_array($post->post_type, Translations::all_single_id_types(), true)
   ? self::with_language($url, self::link_language()) : $url;
 }

 public static function term_link($url, $term, $taxonomy) {
  return self::enabled() && in_array($taxonomy, Translations::taxonomies(), true) ? self::with_language($url, self::link_language()) : $url;
 }

 public static function archive_link($url, $type) {
  return self::enabled() && in_array($type, Translations::all_single_id_types(), true) ? self::with_language($url, self::link_language()) : $url;
 }

 public static function translation_url($url, $language, $id) {
  if (!self::enabled()) { return $url; }
  if (is_post_type_archive(Translations::all_single_id_types())) {
   $type = get_query_var('post_type');
   $type = is_array($type) ? reset($type) : $type;
   return self::with_language(get_post_type_archive_link($type), $language);
  }
  if (is_singular(Translations::all_single_id_types()) && $id) { return self::with_language(get_permalink($id), $language); }
  if (is_tax(Translations::taxonomies()) && $id) {
   $link = get_term_link($id);
   if (!is_wp_error($link)) { return self::with_language($link, $language); }
  }
  return $url;
 }

 public static function canonical($url) {
  return self::enabled() && $url && (is_singular(Translations::all_single_id_types()) || is_tax(Translations::taxonomies()) || is_post_type_archive(Translations::all_single_id_types())) ? self::with_language($url, self::link_language()) : $url;
 }

 public static function seo_title($title) {
  if (!is_singular(Translations::all_single_id_types())) { return $title; }
  $post = get_post(get_queried_object_id());
  if (!$post || post_password_required($post) || '' === $post->post_title) { return $title; }
  $translated = Translations::field($post->post_title, 'title', $post->ID);
  return preg_replace_callback('/' . preg_quote($post->post_title, '/') . '/', static function () use ($translated) { return $translated; }, $title, 1);
 }

 public static function legacy_redirect() {
  if (!self::enabled() || is_admin() || wp_doing_ajax() || (defined('REST_REQUEST') && REST_REQUEST) || is_preview() ||
      !in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', array('GET','HEAD'), true) ||
      array_intersect(array_keys($_GET), array('add-to-cart','wc-ajax','download_file','key','action','_wpnonce')) ||
      !(is_singular(Translations::all_single_id_types()) || is_tax(Translations::taxonomies()) || is_post_type_archive(Translations::all_single_id_types()))) { return; }
  $query = isset($_GET['lang']) && is_string($_GET['lang']) ? Translations::locale($_GET['lang']) : '';
  $prefix = PLL()->links_model->get_language_from_url();
  $language = Rollout::locale($prefix ?: ($query ?: 'en'));
  if (!$prefix || isset($_GET['lang'])) {
   $url = self::with_language(pll_get_requested_url(), $language);
   if ($url === pll_get_requested_url()) { return; }
   nocache_headers(); wp_safe_redirect($url, 302, 'EldersTalent language URL'); exit;
  }
 }
}
