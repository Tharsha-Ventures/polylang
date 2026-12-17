<?php
/** EldersTalent translation storage. Copyright 2026 Tharsha Ventures. GPL-3.0-or-later. */
namespace EldersTalent\Polylang;
defined( 'ABSPATH' ) || exit;

final class Translations {
 public static function locales() {
  return array( 'en' => array('English','en_US'), 'hi' => array('हिन्दी','hi_IN'), 'ta' => array('தமிழ்','ta_IN'), 'te' => array('తెలుగు','te_IN'), 'kn' => array('ಕನ್ನಡ','kn_IN'), 'mr' => array('मराठी','mr'), 'bn' => array('বাংলা','bn_IN'), 'ml' => array('മലയാളം','ml_IN'), 'gu' => array('ગુજરાતી','gu_IN') );
 }
 public static function types() {
  return (array) apply_filters('et_pll_single_id_types', array('event_organizer','event_venue','company','courses','course-bundle','offline_courses','lesson','topics','tutor_quiz','tutor_assignments','job_listing','event_listing','product','tip','thought','challenge','humour_zone','spiritual_zone'));
 }
 public static function optional_types() {
  return (array) apply_filters('et_pll_optional_single_id_types', array('forum','topic','reply'));
 }
 public static function all_single_id_types() {
  return array_values(array_unique(array_merge(self::types(), self::optional_types())));
 }
 public static function taxonomies() {
  $taxonomies=array('course-category','course-tag','product_cat','product_tag','product_brand','job_listing_category','job_listing_type','job_listing_region','job_listing_salary','job_listing_career_level','job_listing_experience','job_listing_gender','job_listing_industry','job_listing_qualification','job_listing_tag','resume_region','resume_category','resume_skill','resume_experience','resume_age','resume_current_salary','resume_expected_salary','resume_gender','resume_education_level','resume_language','event_listing_category','event_listing_type','report-type','topic-tag','bp_member_type','bp_group_type');
  // WooCommerce attributes are configurable; preserve their existing option IDs too.
  if (function_exists('get_taxonomies')) {
   foreach (get_taxonomies(array('show_ui'=>true),'objects') as $taxonomy) {
    if (0 === strpos($taxonomy->name,'pa_') && in_array('product',(array)$taxonomy->object_type,true)) { $taxonomies[]=$taxonomy->name; }
   }
  }
  return array_values(array_unique((array)apply_filters('et_pll_single_id_taxonomies',$taxonomies)));
 }
 public static function boot() {
  add_filter('pll_get_post_types', array(__CLASS__,'post_types'), 100);
  add_filter('pll_get_taxonomies', array(__CLASS__,'term_types'), 100);
  add_filter('the_title', array(__CLASS__,'title'), 20, 2);
  add_filter('the_content', array(__CLASS__,'content'), 8);
  add_filter('get_the_excerpt', array(__CLASS__,'excerpt'), 20, 2);
  add_filter('get_term', array(__CLASS__,'term'), 20, 2);
  add_filter('woocommerce_product_get_name', array(__CLASS__,'product_name'), 20, 2);
  add_filter('woocommerce_product_get_description', array(__CLASS__,'product_description'), 20, 2);
  add_filter('woocommerce_product_get_short_description', array(__CLASS__,'product_short_description'), 20, 2);
  add_action('admin_init', array(__CLASS__,'seed'));
 }
 public static function post_types($types) {
  foreach (self::all_single_id_types() as $type) { unset($types[$type]); $types = array_diff($types, array($type)); }
  $types['post']='post'; $types['page']='page'; return $types;
 }
 public static function term_types($types) {
  foreach (self::taxonomies() as $type) { unset($types[$type]); $types = array_diff($types, array($type)); }
  return $types;
 }
 public static function seed() {
  if (!current_user_can('manage_options') || !function_exists('PLL') || get_option('et_pll_locales_seeded') === md5(wp_json_encode(self::locales()))) { return; }
  foreach (self::locales() as $slug => $data) {
   if (!PLL()->model->get_language($slug)) {
    $result=PLL()->model->languages->add(array('slug'=>$slug,'name'=>$data[0],'locale'=>$data[1],'rtl'=>false,'flag'=>'in'));
    if (is_wp_error($result)) { return; }
   }
  }
  update_option('et_pll_locales_seeded', md5(wp_json_encode(self::locales())), false);
 }
 public static function locale($value) {
  return is_string($value) && isset(self::locales()[$value]) ? $value : '';
 }
 public static function active() {
  $locale = function_exists('pll_current_language') ? (self::locale(pll_current_language('slug')) ?: 'en') : 'en';
  return !is_admin() && class_exists(Rollout::class) ? Rollout::locale($locale) : $locale;
 }
 public static function read($kind,$id,$locale) {
  $out=array();
  foreach (array('title','excerpt','content','meta') as $field) {
   $out[$field]=get_metadata($kind,$id,'_et_i18n_'.$locale.'_'.$field,true);
  }
  return $out;
 }
 /** All writes are explicit editor saves; AI previews never call this method. */
 public static function save($kind,$id,$translations) {
  if (!is_array($translations)) { return; }
  foreach ($translations as $locale => $fields) {
   if (!self::locale($locale) || 'en' === $locale || !is_array($fields)) { continue; }
   foreach (array('title','excerpt','content') as $field) {
    if (isset($fields[$field]) && is_string($fields[$field])) {
     $clean='title' === $field ? sanitize_text_field($fields[$field]) : wp_kses_post($fields[$field]);
     update_metadata($kind,$id,'_et_i18n_'.$locale.'_'.$field,wp_slash($clean));
    }
   }
   $meta=isset($fields['meta']) && is_array($fields['meta']) ? $fields['meta'] : array();
   update_metadata($kind,$id,'_et_i18n_'.$locale.'_meta',array('verified'=>!empty($meta['verified']),'provider'=>is_string($meta['provider'] ?? null) ? sanitize_key($meta['provider']) : '','updated_by'=>get_current_user_id(),'updated_at'=>gmdate('c')));
  }
 }
 public static function field($value,$field,$id,$locale='') {
  if (!in_array(get_post_type($id), self::all_single_id_types(), true)) { return $value; }
  $locale=$locale ?: self::active();
  if ('en' === $locale) { return $value; }
  $translated=get_post_meta($id,'_et_i18n_'.$locale.'_'.$field,true);
  return is_string($translated) && '' !== $translated ? $translated : $value;
 }
 private static function frontend() { return !is_admin() && !(defined('REST_REQUEST') && REST_REQUEST); }
 public static function title($value,$id) { return self::frontend() ? self::field($value,'title',$id) : $value; }
 public static function product_name($value, $product) {
  return self::product_field($value, $product, 'title');
 }
 public static function product_description($value, $product) {
  return self::product_field($value, $product, 'content');
 }
 public static function product_short_description($value, $product) {
  return self::product_field($value, $product, 'excerpt');
 }
 private static function product_field($value, $product, $field) {
  if (!self::frontend()) { return $value; }
  $locale = self::active();
  if ('en' === $locale) { return $value; }
  $id = $product->get_id();
  $post = get_post($id);
  if (!$post || 'product' !== $post->post_type || post_password_required($post)) { return $value; }
  return self::field($value, $field, $id, $locale);
 }
 public static function content($value) { return self::frontend() ? self::field($value,'content',get_the_ID()) : $value; }
 public static function excerpt($value,$post) { return self::frontend() ? self::field($value,'excerpt',$post->ID) : $value; }
 public static function term($term,$taxonomy) {
  if (!self::frontend() || !in_array($taxonomy,self::taxonomies(),true) || 'en' === self::active()) { return $term; }
  $term=clone $term; $data=self::read('term',$term->term_id,self::active());
  if (!empty($data['title'])) { $term->name=$data['title']; }
  if (!empty($data['content'])) { $term->description=$data['content']; }
  return $term;
 }
 public static function env($key,$default='') {
  if (defined($key)) { return constant($key); }
  return $_ENV[$key] ?? $_SERVER[$key] ?? (getenv($key) !== false ? getenv($key) : $default);
 }
}
