<?php
/** Public provider profile translation controls. GPL-3.0-or-later. */
namespace EldersTalent\Polylang;
defined('ABSPATH') || exit;

final class Profiles {
 public static function boot() {
  add_action('show_user_profile',array(__CLASS__,'editor'));
  add_action('edit_user_profile',array(__CLASS__,'editor'));
  add_action('personal_options_update',array(__CLASS__,'save'));
  add_action('edit_user_profile_update',array(__CLASS__,'save'));
  add_action('after_wcfm_marketplace_settings',array(__CLASS__,'dashboard'));
  add_action('tutor_profile_edit_form_after',array(__CLASS__,'dashboard'));
  add_action('rest_api_init',array(__CLASS__,'register'));
 }
 public static function supported($id) {
  $user=get_userdata($id);
  return $user && (array_intersect((array)$user->roles,array('wcfm_vendor','dc_vendor','vendor','seller','tutor_instructor','instructor','employer','company')) || '' !== self::text($id,'organization_name') || (int)get_user_meta($id,'_company',true)>0);
 }
 private static function text($id,$key) { $value=get_user_meta($id,$key,true); return is_string($value) ? $value : ''; }
 public static function source($id) {
  return array('title'=>self::text($id,'organization_name') ?: (self::text($id,'wcfmmp_store_name') ?: self::text($id,'store_name')),'excerpt'=>self::text($id,'_store_description'),'content'=>self::text($id,'description') ?: self::text($id,'_tutor_profile_bio'));
 }
 public static function editor($user,$dashboard=false) {
  if (!self::supported($user->ID) || !current_user_can('edit_user',$user->ID)) { return; }
  echo '<h2>Public profile translations</h2><p>Save English profile changes first, then translate the saved public text below. Review the language tabs and '.($dashboard?'use Save translations below.':'use Update User / Update Profile to save translations.').'</p>';
  foreach (self::source($user->ID) as $field=>$value) {
   $labels=array('title'=>'Organization / store name','excerpt'=>'Vendor description','content'=>'Instructor biography');
   echo '<p><label>English '.esc_html($labels[$field]).'<textarea class="widefat et-profile-source" data-field="'.esc_attr($field).'" readonly rows="3">'.esc_html($value).'</textarea></label></p>';
  }
  Admin::editor('user',$user->ID,'',null,$dashboard);
 }
 public static function dashboard($id=null) {
  $id=is_numeric($id)?(int)$id:get_current_user_id();
  if (!self::supported($id) || !current_user_can('edit_user',$id)) { return; }
  Admin::enqueue(); wp_print_styles('et-pll-editor');
  echo '<section class="et-dashboard-translations">';self::editor(get_userdata($id),true);
  echo '<button type="button" class="button et-profile-save" data-id="'.esc_attr($id).'">Save translations</button><p class="et-profile-save-status" role="status" aria-live="polite"></p></section>';
 }
 public static function register() {
  register_rest_route('et-pll/v1','/profile-translations/(?P<id>\d+)',array('methods'=>'PUT','permission_callback'=>function($request){return self::supported((int)$request['id']) && current_user_can('edit_user',(int)$request['id']);},'callback'=>array(__CLASS__,'rest_save')));
 }
 public static function rest_save($request) {
  $id=(int)$request['id'];$data=$request['translations'];
  if (!self::supported($id) || !current_user_can('edit_user',$id)) { return new \WP_Error('et_profile_permission','You cannot edit this profile.',array('status'=>403)); }
  if (!Publication::valid($data)) { return new \WP_Error('et_profile_input','Invalid translation fields.',array('status'=>400)); }
  Translations::save('user',$id,$data);
  return new \WP_REST_Response(array('saved'=>true,'id'=>$id));
 }
 public static function save($id) {
  if (!self::supported($id) || !current_user_can('edit_user',$id)) { return; }
  $data=Admin::submitted('user',$id);
  if (null !== $data) { Translations::save('user',$id,$data); }
 }
}
