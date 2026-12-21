<?php
/** REST localization and protected preview API. Copyright 2026 Tharsha Ventures. GPL-3.0-or-later. */
namespace EldersTalent\Polylang;
defined( 'ABSPATH' ) || exit;

final class Rest {
 public static function boot() { add_action('rest_api_init',array(__CLASS__,'register')); }
 public static function register() {
  register_rest_route('et-pll/v1','/languages',array('methods'=>'GET','permission_callback'=>'__return_true','callback'=>array(__CLASS__,'languages')));
  register_rest_route('et-pll/v1','/strings/(?P<locale>[a-z]{2})',array('methods'=>'GET','permission_callback'=>'__return_true','callback'=>array(__CLASS__,'strings')));
  register_rest_route('et-pll/v1','/preview',array('methods'=>'POST','permission_callback'=>array(__CLASS__,'can_preview'),'callback'=>array(__CLASS__,'preview')));
  register_rest_route('et-pll/v1','/app-strings',array('methods'=>array('GET','PUT'),'permission_callback'=>function(){return current_user_can('manage_options');},'callback'=>array(__CLASS__,'app_strings')));
  foreach (get_post_types(array('show_in_rest'=>true),'objects') as $type) {
   if (!in_array($type->name,array_merge(array('post','page'),Translations::all_single_id_types()),true)) { continue; }
   register_rest_field($type->name,'lang',array('get_callback'=>function($object){return in_array(get_post_type($object['id']),Translations::all_single_id_types(),true) ? 'en' : pll_get_post_language($object['id']);},'schema'=>array('type'=>'string','readonly'=>true)));
   register_rest_field($type->name,'translations',array('get_callback'=>array(__CLASS__,'post_links'),'schema'=>array('type'=>'object','readonly'=>true)));
   add_filter('rest_'.$type->name.'_collection_params',array(__CLASS__,'params'));
   add_filter('rest_'.$type->name.'_query',array(__CLASS__,'query'),10,2);
   add_filter('rest_prepare_'.$type->name,array(__CLASS__,'prepare'),20,3);
  }
  foreach (get_taxonomies(array('show_in_rest'=>true),'objects') as $tax) {
   add_filter('rest_'.$tax->name.'_collection_params',array(__CLASS__,'params'));
   add_filter('rest_'.$tax->name.'_query',array(__CLASS__,'term_query'),10,2);
   add_filter('rest_prepare_'.$tax->name,array(__CLASS__,'prepare_term'),20,3);
  }
 }
 public static function languages() {
  $out=array(); foreach (Translations::locales() as $slug=>$data) { if (class_exists(Rollout::class) && !in_array($slug,Rollout::visible_locales(),true)) { continue; } $out[]=array('slug'=>$slug,'name'=>$data[0],'locale'=>$data[1],'default'=>'en' === $slug); }
  return rest_ensure_response($out);
 }
 public static function strings($request) {
  $locale=Translations::locale($request['locale']); if (!$locale) { return new \WP_Error('et_locale','Unsupported language.',array('status'=>400)); }
  // Only intentionally published app strings are exported, never arbitrary WP admin strings.
  $catalog=(array) apply_filters('et_pll_public_strings',array()); $out=array();
  foreach ($catalog as $key=>$source) { if (is_string($source)) { $out[$key]=pll_translate_string($source,$locale); } }
  return rest_ensure_response(array('locale'=>$locale,'version'=>hash('sha256',wp_json_encode($out)),'strings'=>(object)$out));
 }
 public static function params($params) { $params['lang']=array('type'=>'string','enum'=>array_keys(Translations::locales()),'description'=>'EldersTalent content language'); return $params; }
 public static function query($args,$request) {
  if ($request['lang'] && !array_intersect((array)($args['post_type'] ?? array()),Translations::all_single_id_types())) { $args['lang']=class_exists(Rollout::class) ? Rollout::locale($request['lang']) : $request['lang']; }
  return $args;
 }
 public static function term_query($args,$request) {
  $tax=(array)($args['taxonomy'] ?? array());
  if ($request['lang'] && !array_intersect($tax,Translations::taxonomies())) { $args['lang']=class_exists(Rollout::class) ? Rollout::locale($request['lang']) : $request['lang']; }
  return $args;
 }
 private static function readable_post($id) {
  $post=get_post($id); return $post && (is_post_publicly_viewable($post) || current_user_can('read_post',$id));
 }
 public static function post_links($object) {
  $id=$object['id']; $out=array();
  if (in_array(get_post_type($id),Translations::all_single_id_types(),true)) {
   $out['en']=$id;
   foreach (array_keys(Translations::locales()) as $locale) { $data=Translations::read('post',$id,$locale); if ('' !== $data['title'] || '' !== $data['content'] || '' !== $data['excerpt']) { $out[$locale]=$id; } }
  } else { foreach (pll_get_post_translations($id) as $lang=>$target) { if (self::readable_post($target)) { $out[$lang]=(int)$target; } } }
  return (object)$out;
 }
 public static function prepare($response,$post,$request) {
  $locale=Translations::locale($request['lang']);
  if (class_exists(Rollout::class)) { $locale=Rollout::locale($locale); }
  if (!$locale || 'en' === $locale || !in_array($post->post_type,Translations::all_single_id_types(),true) || post_password_required($post)) { return $response; }
  $data=$response->get_data(); $saved=Translations::read('post',$post->ID,$locale);
  foreach (array('title','excerpt','content') as $field) {
   if ('' === $saved[$field] || !isset($data[$field])) { continue; }
   if (isset($data[$field]['raw'])) { $data[$field]['raw']=$saved[$field]; }
   // Run normal rendering/access filters on translated HTML as WordPress does for the source.
   $data[$field]['rendered']='title' === $field ? esc_html(apply_filters('the_title',$saved[$field],$post->ID)) : apply_filters('content' === $field ? 'the_content' : 'the_excerpt',wp_kses_post($saved[$field]));
  }
  $data['lang']=$locale; $response->set_data($data); return $response;
 }
 public static function prepare_term($response,$term,$request) {
  $locale=Translations::locale($request['lang']); $data=$response->get_data();
  if (class_exists(Rollout::class)) { $locale=Rollout::locale($locale); }
  if (in_array($term->taxonomy,Translations::taxonomies(),true)) {
   $data['lang']=$locale ?: 'en'; $data['translations']=array('en'=>$term->term_id);
   foreach (array_keys(Translations::locales()) as $lang) { $saved=Translations::read('term',$term->term_id,$lang); if ('' !== $saved['title'] || '' !== $saved['content']) { $data['translations'][$lang]=$term->term_id; } }
   if ($locale && 'en' !== $locale) { $saved=Translations::read('term',$term->term_id,$locale); if ('' !== $saved['title']) { $data['name']=$saved['title']; } if ('' !== $saved['content']) { $data['description']=wp_kses_post($saved['content']); } }
  } elseif (function_exists('pll_get_term_translations')) { $data['lang']=pll_get_term_language($term->term_id); $data['translations']=(object)pll_get_term_translations($term->term_id); }
  $response->set_data($data); return $response;
 }
 public static function can_preview($request) {
  $kind=$request['kind'] ?: 'post'; $id=absint($request['id']);
  if('provider-form'===$kind&&class_exists(ProviderFormTranslations::class))return $id?current_user_can('edit_user',$id):ProviderFormTranslations::can_preview();
  if('application-form'===$kind)return $id&&'job_application_form'===get_post_type($id)&&current_user_can('edit_post',$id);
  if(in_array($kind,array('bp-group','bp-activity'),true)&&class_exists(CommunityForms::class)&&CommunityForms::allowed($kind,$id))return true;
  if (class_exists(FormTranslations::class) && FormTranslations::can_preview($request)) { return true; }
  if ('strings' === $kind) { return current_user_can('manage_options'); }
  if (in_array($kind,array('quiz-question','quiz-answer'),true)) { return class_exists(QuizStrings::class) && QuizStrings::can_edit($request); }
  if ('user' === $kind) { return class_exists(Profiles::class) && $id && Profiles::supported($id) && current_user_can('edit_user',$id); }
  if (in_array($kind,array('bp-group','bp-activity'),true)) { return class_exists(Socialize::class) && $id && Socialize::can_edit($kind,$id); }
  if ('term' === $kind) {
   if (!$id) {
    $taxonomy=is_string($request['taxonomy']) ? $request['taxonomy'] : ''; $object=get_taxonomy($taxonomy);
    return $object && in_array($taxonomy,Translations::taxonomies(),true) && current_user_can($object->cap->edit_terms);
   }
   $term=get_term($id); return $term && !is_wp_error($term) && in_array($term->taxonomy,Translations::taxonomies(),true) && current_user_can('edit_term',$id);
  }
  return 'post' === $kind && $id && Admin::supported(get_post_type($id)) && current_user_can('edit_post',$id);
 }
 public static function preview($request) {
  $locale=Translations::locale($request['locale']); $driver=Providers::driver($request['driver'] ?: 'default'); $fields=$request['fields'];
  $all='all' === $request['locale'];
  if ((!$locale && !$all) || 'en' === $locale || !$driver || ($all && 'runpod' !== $driver) || !is_array($fields) || !$fields || count($fields)>3) { return new \WP_Error('et_preview_input','Choose a supported target language, provider and fields.',array('status'=>400)); }
  $size=0; foreach ($fields as $key=>$value) { if (!in_array($key,array('title','excerpt','content'),true) || !is_string($value)) { return new \WP_Error('et_preview_fields','Invalid translation fields.',array('status'=>400)); } $size+=strlen($value); }
  if ($size>100000) { return new \WP_Error('et_preview_size','Preview text exceeds 100 KB.',array('status'=>413)); }
  $rate='et_pll_rate_'.get_current_user_id(); $count=(int)get_transient($rate);
  if ($count>=60) { return new \WP_Error('et_preview_rate','Too many preview requests. Try again in a minute.',array('status'=>429)); }
  set_transient($rate,$count+1,MINUTE_IN_SECONDS);
  $result=$all ? Providers::preview_all($fields,$driver) : Providers::preview($fields,$locale,$driver);
  if (is_wp_error($result)) { return $result; }
  return new \WP_REST_Response($result,'pending' === $result['status'] ? 202 : 200);
 }
 public static function app_strings($request) {
  $base=rtrim(Translations::env('ET_PLL_API_URL'),'/'); $token=Translations::env('ET_PLL_API_TOKEN');
  if (!$token || !filter_var($base,FILTER_VALIDATE_URL) || 'https' !== wp_parse_url($base,PHP_URL_SCHEME)) { return new \WP_Error('et_api_configuration','Configure ET_PLL_API_URL (HTTPS API base) and ET_PLL_API_TOKEN on the server.',array('status'=>503)); }
  $locale=Translations::locale($request['locale']); if (!$locale) { return new \WP_Error('et_locale','Unsupported language.',array('status'=>400)); }
  $args=array('method'=>$request->get_method(),'timeout'=>15,'redirection'=>0,'headers'=>array('Authorization'=>'Bearer '.$token,'Accept'=>'application/json','Content-Type'=>'application/json'),'limit_response_size'=>2000000);
  $url=$base.'/admin/translations?locale='.rawurlencode($locale);
  if ('PUT' === $args['method']) {
   $strings=$request['translations']; if (!is_array($strings) || count($strings)>1000) { return new \WP_Error('et_strings','Provide a translations object with at most 1000 keys.',array('status'=>400)); }
   foreach ($strings as $key=>$value) { if (!is_string($key) || !is_string($value) || strlen($key)>200 || strlen($value)>20000) { return new \WP_Error('et_strings','Invalid string key or value.',array('status'=>400)); } }
   $args['body']=wp_json_encode(array('locale'=>$locale,'translations'=>$strings));
  }
  $result=wp_remote_request($url,$args);
  if (is_wp_error($result)) { return new \WP_Error('et_api_connection','Translation API could not be reached.',array('status'=>502)); }
  $status=wp_remote_retrieve_response_code($result); $data=json_decode(wp_remote_retrieve_body($result),true);
  if ($status<200 || $status>=300 || !is_array($data)) { return new \WP_Error('et_api_response','Translation API is not ready or returned an error (HTTP '.$status.').',array('status'=>502)); }
  return rest_ensure_response($data);
 }
}
