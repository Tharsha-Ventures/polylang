<?php
/** Translation completeness checks for publishing shared-ID content. GPL-3.0-or-later. */
namespace EldersTalent\Polylang;
defined('ABSPATH') || exit;

final class Publication {
 private static $rest_payload = array();

 public static function boot() {
  add_action('rest_api_init',array(__CLASS__,'register'));
  add_filter('wp_insert_post_data',array(__CLASS__,'classic'),99,4);
  add_action('publish_future_post',array(__CLASS__,'scheduled'),1);
 }
 public static function enabled() {
  $policies=get_option('et_pll_language_rollout',array());
  return is_array($policies) && (filter_var($policies['app']['enabled'] ?? false,FILTER_VALIDATE_BOOLEAN) || filter_var($policies['wordpress']['enabled'] ?? false,FILTER_VALIDATE_BOOLEAN));
 }
 public static function valid($data) {
  if (!is_array($data) || strlen(wp_json_encode($data))>1000000) { return false; }
  foreach ($data as $language=>$fields) {
   if (!Translations::locale($language) || 'en' === $language || !is_array($fields)) { return false; }
   foreach (array('title','excerpt','content') as $field) {
    if (isset($fields[$field]) && !is_string($fields[$field])) { return false; }
   }
  }
  return true;
 }
 private static function text($value) {
  return preg_replace('/[\s\x{00a0}]+/u','',strip_tags(html_entity_decode((string)$value,ENT_QUOTES,'UTF-8')));
 }
 public static function missing($id,$source,$staged=null) {
  $required=array('title');
  foreach (array('content','excerpt') as $field) { if ('' !== self::text($source[$field] ?? '')) { $required[]=$field; } }
  $missing=array();
  foreach (Translations::locales() as $language=>$label) {
   if ('en' === $language) { continue; }
   $fields=Translations::read('post',$id,$language);
   if (is_array($staged) && isset($staged[$language])) { $fields=array_replace($fields,$staged[$language]); }
   foreach ($required as $field) {
    if (!is_string($fields[$field] ?? '')) { $missing[]=$language; break; }
    $value='title' === $field ? sanitize_text_field($fields[$field] ?? '') : wp_kses_post($fields[$field] ?? '');
    if ('' === self::text($value)) { $missing[]=$language; break; }
   }
  }
  return $missing;
 }
 public static function register() {
  foreach (Translations::all_single_id_types() as $type) {
   register_rest_field($type,'et_pll_translations',array(
    'get_callback'=>function($object) { $out=array(); foreach (Translations::locales() as $language=>$label) { if ('en' !== $language) { $out[$language]=Translations::read('post',$object['id'],$language); } } return $out; },
    'update_callback'=>function($value,$post) {
     if (!current_user_can('edit_post',$post->ID) || !self::valid($value)) { return new \WP_Error('et_translations_invalid','Invalid translations or insufficient permission.',array('status'=>400)); }
     Translations::save('post',$post->ID,$value); return true;
    },
    'schema'=>array('type'=>'object','context'=>array('edit'),'additionalProperties'=>true),
   ));
   add_filter('rest_pre_insert_'.$type,array(__CLASS__,'rest'),10,2);
  }
 }
 public static function rest($post,$request) {
  if (is_wp_error($post)) { return $post; }
  $id=(int)($request['id'] ?? 0); $staged=$request['et_pll_translations'];
  if (null !== $staged && !self::valid($staged)) { return new \WP_Error('et_translations_invalid','Translations must contain valid language fields.',array('status'=>400)); }
  self::$rest_payload[$id]=$staged;
  $old=$id ? get_post($id) : null;
  $post_type=$post->post_type ?? ($old->post_type ?? '');
  $status=$post->post_status ?? ($old->post_status ?? 'draft');
  if (!self::enabled() || !in_array($post_type,Translations::types(),true) || !in_array($status,array('publish','future'),true)) { return $post; }
  $source=array('title'=>$post->post_title ?? ($old->post_title ?? ''),'content'=>$post->post_content ?? ($old->post_content ?? ''),'excerpt'=>$post->post_excerpt ?? ($old->post_excerpt ?? ''));
  $missing=self::missing($id,$source,$staged);
  return $missing ? new \WP_Error('et_translations_required','Translate all languages before publishing. Missing: '.strtoupper(implode(', ',$missing)).'. Save a draft to keep your work.',array('status'=>400,'languages'=>$missing)) : $post;
 }
 public static function classic($data,$postarr,$unsanitized=array(),$update=false) {
  if (!self::enabled() || !in_array($data['post_type'] ?? '',Translations::types(),true) || !in_array($data['post_status'] ?? '',array('publish','future'),true)) { return $data; }
  $id=(int)($postarr['ID'] ?? 0);
  $staged=self::$rest_payload[$id] ?? Admin::submitted('post',$id);
  if(null===$staged&&class_exists(FormTranslations::class))$staged=FormTranslations::staged($id,$data['post_type']);
  $source=array('title'=>wp_unslash($data['post_title'] ?? ''),'content'=>wp_unslash($data['post_content'] ?? ''),'excerpt'=>wp_unslash($data['post_excerpt'] ?? ''));
  $missing=self::missing($id,$source,$staged);
  if (!$missing) { return $data; }
  set_transient('et_pll_notice_'.get_current_user_id(),'Publishing blocked. Translate all languages first. Missing: '.strtoupper(implode(', ',$missing)).'. Save a draft to keep new work; existing published content is preserved.',MINUTE_IN_SECONDS);
  $old=$id ? get_post($id) : null;
  // Do not silently unpublish an existing item or replace its source when an update is rejected.
  if ($old && in_array($old->post_status,array('publish','future'),true)) {
   foreach ($data as $key=>$value) { if (isset($old->$key)) { $data[$key]=is_string($old->$key) ? wp_slash($old->$key) : $old->$key; } }
  } else { $data['post_status']='draft'; }
  return $data;
 }
 public static function scheduled($id) {
  $post=get_post($id);
  if (!$post || 'future' !== $post->post_status || !self::enabled() || !in_array($post->post_type,Translations::types(),true)) { return; }
  $missing=self::missing($id,array('title'=>$post->post_title,'content'=>$post->post_content,'excerpt'=>$post->post_excerpt));
  if ($missing) {
   // The core scheduler sees draft status and does not publish this incomplete item.
   wp_update_post(array('ID'=>$id,'post_status'=>'draft'));
   update_post_meta($id,'_et_i18n_publish_blocked',$missing);
  }
 }
}
