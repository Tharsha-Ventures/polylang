<?php
/** Translation editing screens. Copyright 2026 Tharsha Ventures. GPL-3.0-or-later. */
namespace EldersTalent\Polylang;
defined( 'ABSPATH' ) || exit;

final class Admin {
 private static $saving=false;
 public static function boot() {
  add_action('add_meta_boxes',array(__CLASS__,'metaboxes'));
  add_action('save_post',array(__CLASS__,'save_post'),30,2);
  add_action('admin_enqueue_scripts',array(__CLASS__,'assets'));
  add_action('admin_menu',array(__CLASS__,'menu'),30);
  add_action('init',array(__CLASS__,'taxonomy_hooks'),100);
  add_action('admin_notices',array(__CLASS__,'notices'));
  add_action('init',array(__CLASS__,'columns'),100);
 }
 public static function supported($type) { return in_array($type,array_merge(array('post','page'),Translations::all_single_id_types()),true); }
 public static function metaboxes($type) {
  if (self::supported($type)) { add_meta_box('et-pll-translations','EldersTalent translations',array(__CLASS__,'post_editor'),$type,'normal','default',array('__block_editor_compatible_meta_box'=>true)); }
 }
 public static function assets() {
  $screen=get_current_screen(); if (!$screen) { return; }
  if ('edit' === $screen->base && self::supported($screen->post_type)) { wp_enqueue_style('et-pll-editor',plugins_url('src/elderstalent/editor.css',POLYLANG_FILE),array(),(string)filemtime(__DIR__.'/editor.css')); return; }
  if (!in_array($screen->base,array('post','term','edit-tags','user-edit','profile'),true) && false === strpos($screen->id,'mlang') && false === strpos($screen->id,'et-pll') && false === strpos($screen->id,'bp-groups') && false === strpos($screen->id,'bp-activity')) { return; }
  self::enqueue();
 }
 public static function enqueue() {
  $version=(string)filemtime(__DIR__.'/editor.js');
  wp_enqueue_script('et-pll-editor',plugins_url('src/elderstalent/editor.js',POLYLANG_FILE),array(),$version,true);
  wp_localize_script('et-pll-editor','etPll',array('root'=>esc_url_raw(rest_url('et-pll/v1/')),'nonce'=>wp_create_nonce('wp_rest'),'locales'=>Translations::locales(),'driver'=>Providers::driver('default')));
  wp_enqueue_style('et-pll-editor',plugins_url('src/elderstalent/editor.css',POLYLANG_FILE),array(),$version);
 }
 public static function post_editor($post) {
  if (!in_array($post->post_type,Translations::all_single_id_types(),true)) {
   $lang=pll_get_post_language($post->ID);
   if ($lang && 'en' !== $lang) { echo '<p>Edit translations from the English source post. This post remains editable through its normal editor.</p>'; return; }
  }
  self::editor('post',$post->ID);
 }
 private static function data($kind,$id) {
  $out=array();
  foreach (Translations::locales() as $locale=>$label) {
   if ('en' === $locale) { continue; }
   if (in_array($kind,array('quiz-question','quiz-answer'),true)) { $out[$locale]=QuizStrings::read($kind,$id,$locale); continue; }
   if (in_array($kind,array('bp-group','bp-activity'),true)) { $out[$locale]=class_exists(Socialize::class) ? Socialize::read($kind,$id,$locale) : array(); continue; }
   if (!$id) { $out[$locale]=array(); continue; }
   if ('post' === $kind && !in_array(get_post_type($id),Translations::all_single_id_types(),true)) {
    $target=pll_get_post($id,$locale); $post=$target ? get_post($target) : null;
    $out[$locale]=$post && current_user_can('edit_post',$target) ? array('title'=>$post->post_title,'excerpt'=>$post->post_excerpt,'content'=>$post->post_content,'meta'=>get_post_meta($target,'_et_translation_meta',true)) : array();
   } else { $out[$locale]=Translations::read($kind,$id,$locale); }
  }
  return $out;
 }
 public static function editor($kind,$id,$taxonomy='',$source=null,$dashboard=false,$integration=array()) {
  $quiz_item=in_array($kind,array('quiz-question','quiz-answer'),true);
  $single_id='post' === $kind && in_array(get_post_type($id),Translations::all_single_id_types(),true);
  $optional_post='post' === $kind && in_array(get_post_type($id),Translations::optional_types(),true);
  $mode=$integration['mode']??'';
  if(!$quiz_item&&!$mode)wp_nonce_field('et_pll_save_'.$kind.'_'.$id,'et_pll_nonce');
  echo '<div class="et-pll-editor" data-kind="'.esc_attr($kind).'" data-id="'.esc_attr($id).'" data-taxonomy="'.esc_attr($taxonomy).'" data-dashboard="'.($dashboard?'1':'0').'" data-single-id="'.($single_id && !$mode ? '1' : '0').'" data-mode="'.esc_attr($mode).'" data-post-type="'.esc_attr($integration['post_type']??'').'" data-form-nonce="'.esc_attr($integration['nonce']??'').'" data-source-map="'.esc_attr(wp_json_encode($integration['map']??array())).'" data-source-hash="'.esc_attr($integration['source_hash']??'').'">';
  if(is_array($source))foreach($source as $field=>$value)echo '<p><label>Saved English '.esc_html($field).'<textarea class="widefat et-item-source" data-field="'.esc_attr($field).'" readonly>'.esc_html($value).'</textarea></label></p>';
  echo $mode==='saved' ? '<p>Save the English source in its builder first. Review the language tabs and save the translations below.</p>' : ($mode ? '<p>Enter the English source, preview or enter translations, then save the form.</p>' : ($quiz_item ? '<p>Translate this display text, review all eight languages, then use Save translations for this item.</p>' : ('user' === $kind ? '<p>Translate the saved public profile text, then use the save action below.</p>' : ('term' === $kind ? '<p>English is the source. Translate the name and description, review each language, then use Add or Update to save.</p>' : ('bp-group' === $kind ? '<p>English is the source. Translate the group name and description, review each language, then use Save Changes.</p>' : ('bp-activity' === $kind ? '<p>English is the source. Translate the activity text, review each language, then use Update Activity.</p>' : '<p>English is the source. Preview translations, edit them, then use Update / Publish to save. Linked post translations are created as drafts.</p>'))))));
  echo '<p><label>Provider <select class="et-driver"><option value="runpod" selected>RunPod</option><option value="sarvam">Sarvam</option><option value="aws">AWS</option></select></label> <label><input type="checkbox" class="et-fill" checked> Fill missing fields only</label></p>';
  echo '<div class="et-tabs" role="tablist" aria-label="Translation language">';
  foreach (Translations::locales() as $locale=>$label) { if ('en' !== $locale) { echo '<button type="button" class="button et-tab" role="tab" aria-selected="false" data-locale="'.esc_attr($locale).'">'.esc_html($label[0]).'</button> '; } }
  echo '</div><p><button type="button" class="button button-primary et-preview">Translate all languages</button> <button type="button" class="button et-cancel" hidden disabled>Stop translation</button> <span class="et-status" role="status" aria-live="polite"></span></p>';
  if(!$mode) echo $quiz_item ? '<p>Original answer text, IDs and grading values are preserved. Keep every {dash} placeholder unchanged.</p>' : ('user' === $kind ? '<p>All eight languages are prepared together. Only the public organization name and biography/store descriptions are translated.</p>' : ('term' === $kind ? '<p>Translate the English name and description into all eight languages. Review the tabs, then use Add or Update to save. The option ID, slug and parent stay unchanged.</p>' : (in_array($kind,array('bp-group','bp-activity'),true) || $optional_post ? '<p>One click prepares every language. Translations are optional for this content type; missing languages fall back to English.</p>' : '<p>One click prepares every language. Review the tabs and save your draft. When multilingual views are enabled, publishing requires translations in all eight languages.</p>')));
  foreach ($integration['labels']??array('title'=>'Title','excerpt'=>'Excerpt','content'=>'Content / HTML') as $key=>$label) {
   if (('term' === $kind || 'bp-group' === $kind) && 'excerpt' === $key) { continue; }
   if ('bp-activity' === $kind && 'content' !== $key) { continue; }
   if($quiz_item && !array_key_exists($key,$source??array()))continue;
   $label=('term' === $kind || 'bp-group' === $kind) ? ('title' === $key ? 'Name' : 'Description') : $label;
   if ('user' === $kind) { $label=array('title'=>'Organization / store name','excerpt'=>'Vendor description','content'=>'Instructor biography')[$key]; }
   echo '<p><label>'.esc_html($label).'<textarea class="widefat et-field" data-field="'.esc_attr($key).'" rows="'.('content' === $key ? '8' : '2').'"></textarea></label></p>';
  }
  echo '<p><label><input type="checkbox" class="et-verified"> Verified by editor</label> <span class="et-badge"></span> <button type="button" class="button et-render">Preview rendered HTML</button></p><iframe class="et-rendered" title="Translation preview" sandbox hidden></iframe>';
  $dataName=$integration['data_name']??($mode||$quiz_item?'':'et_pll_translations');
  $dirtyName=$integration['dirty_name']??($mode||$quiz_item?'':'et_pll_dirty');
  echo '<input type="hidden" '.($dataName?'name="'.esc_attr($dataName).'"':'').' class="et-data" value="'.esc_attr(wp_json_encode($integration['data']??self::data($kind,$id))).'"><input type="hidden" '.($dirtyName?'name="'.esc_attr($dirtyName).'"':'').' class="et-dirty" value="0">';
  if($mode==='inline')foreach(array('type'=>$integration['post_type'],'origin'=>$id,'nonce'=>$integration['nonce']) as $key=>$value)echo '<input type="hidden" name="et_pll_form_'.esc_attr($key).'" value="'.esc_attr($value).'">';
  if($mode==='saved')echo '<p><button type="button" class="button et-form-save">Save translations</button> <span class="et-form-save-status" role="status" aria-live="polite"></span></p>';
  echo '</div>';
 }
 public static function submitted($kind,$id) {
  if (empty($_POST['et_pll_dirty']) || empty($_POST['et_pll_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['et_pll_nonce'])),'et_pll_save_'.$kind.'_'.$id)) { return null; }
  $raw=isset($_POST['et_pll_translations']) && is_string($_POST['et_pll_translations']) ? wp_unslash($_POST['et_pll_translations']) : '';
  if (strlen($raw)>1000000) { self::error('Translation form exceeds 1 MB. No translations were saved.'); return null; }
  $data=json_decode($raw,true);
  if (!is_array($data)) { return null; }
  foreach ($data as $locale=>$fields) {
   if (!Translations::locale($locale) || !is_array($fields)) { self::error('Invalid translation language or fields. No translations were saved.'); return null; }
   foreach (array('title','excerpt','content') as $field) { if (isset($fields[$field]) && !is_string($fields[$field])) { self::error('Translation fields must contain text.'); return null; } }
   if (isset($fields['meta']) && !is_array($fields['meta'])) { $data[$locale]['meta']=array(); }
  }
  return $data;
 }
 public static function save_post($id,$post) {
  if (self::$saving || !self::supported($post->post_type) || wp_is_post_revision($id) || wp_is_post_autosave($id) || (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) || !current_user_can('edit_post',$id)) { return; }
  $data=self::submitted('post',$id); if (null === $data) { return; }
  if (in_array($post->post_type,Translations::all_single_id_types(),true)) { Translations::save('post',$id,$data); return; }
  $lang=pll_get_post_language($id); if ($lang && 'en' !== $lang) { self::error('Use the English source post to save linked translations.'); return; }
  $links=pll_get_post_translations($id);
  foreach ($data as $locale=>$fields) {
   if (Translations::locale($locale) && !empty($links[$locale]) && !current_user_can('edit_post',$links[$locale])) { self::error('You cannot edit one of the linked translations. No linked translations were saved.'); return; }
  }
  self::$saving=true;
  try {
   pll_set_post_language($id,'en'); $links['en']=$id;
   foreach ($data as $locale=>$fields) {
    if (!Translations::locale($locale) || 'en' === $locale || !is_array($fields)) { continue; }
    $target=$links[$locale] ?? 0;
    if (!$target && empty($fields['title']) && empty($fields['content']) && empty($fields['excerpt'])) { continue; }
    if (!$target) { $type=get_post_type_object($post->post_type); if (!current_user_can($type->cap->create_posts)) { self::error('You cannot create translation drafts.'); continue; } }
    $args=array('post_type'=>$post->post_type);
    foreach (array('title','excerpt','content') as $field) { if (isset($fields[$field]) && is_string($fields[$field])) { $args['post_'.$field]='title' === $field ? sanitize_text_field($fields[$field]) : wp_kses_post($fields[$field]); } }
    if ($target) { $args['ID']=$target; } else { $args['post_status']='draft'; $args['post_author']=get_current_user_id(); }
    $target=wp_insert_post(wp_slash($args),true);
    if (is_wp_error($target)) { self::error('A linked translation could not be saved.'); continue; }
    pll_set_post_language($target,$locale); $links[$locale]=$target;
    update_post_meta($target,'_et_translation_meta',array('verified'=>!empty($fields['meta']['verified']),'provider'=>is_string($fields['meta']['provider'] ?? null) ? sanitize_key($fields['meta']['provider']) : '','updated_by'=>get_current_user_id(),'updated_at'=>gmdate('c')));
   }
   pll_save_post_translations($links);
  } finally { self::$saving=false; }
 }
 public static function taxonomy_hooks() {
  foreach (Translations::taxonomies() as $tax) {
   add_action($tax.'_add_form_fields',array(__CLASS__,'new_term_editor'));
   add_action($tax.'_edit_form_fields',array(__CLASS__,'term_editor'));
   add_action('created_'.$tax,array(__CLASS__,'save_new_term'));
   add_action('edited_'.$tax,array(__CLASS__,'save_term'));
  }
 }
 public static function new_term_editor($taxonomy) {
  $object=get_taxonomy($taxonomy);
  if ($object && in_array($taxonomy,Translations::taxonomies(),true) && current_user_can($object->cap->edit_terms)) {
   echo '<div class="form-field"><h2>Translations</h2>'; self::editor('term',0,$taxonomy); echo '</div>';
  }
 }
 public static function term_editor($term) { if (in_array($term->taxonomy,Translations::taxonomies(),true) && current_user_can('edit_term',$term->term_id)) { echo '<tr class="form-field"><th scope="row">Translations</th><td>'; self::editor('term',$term->term_id,$term->taxonomy); echo '</td></tr>'; } }
 public static function save_new_term($id) { self::save_term($id,true); }
 public static function save_term($id,$created=false) {
  $term=get_term($id);
  if ($term && !is_wp_error($term) && in_array($term->taxonomy,Translations::taxonomies(),true) && current_user_can('edit_term',$id)) {
   $data=self::submitted('term',$created ? 0 : $id); if (null !== $data) { Translations::save('term',$id,$data); }
  }
 }
 public static function columns() {
  foreach (Translations::all_single_id_types() as $type) {
   add_filter('manage_'.$type.'_posts_columns',function($columns){$columns['et_translations']='Translations';return $columns;});
   add_action('manage_'.$type.'_posts_custom_column',array(__CLASS__,'column'),10,2);
  }
 }
 public static function column($column,$id) {
  if ('et_translations' !== $column) { return; }
  foreach (Translations::locales() as $locale=>$label) {
   if ('en' === $locale) { continue; }
   $data=Translations::read('post',$id,$locale); $exists=$data['title'] || $data['content'] || $data['excerpt'];
   $status=!$exists ? '+' : (!empty($data['meta']['verified']) ? '✓' : (!empty($data['meta']['provider']) ? 'AI' : 'Draft'));
   echo '<span title="'.esc_attr($label[0]).'">'.esc_html(strtoupper($locale).' '.$status).'</span> ';
  }
 }
 public static function menu() { add_submenu_page('mlang','App & API strings','App & API strings','manage_options','et-pll-app-strings',array(__CLASS__,'app_page')); }
 public static function app_page() {
  if (!current_user_can('manage_options')) { return; }
  echo '<div class="wrap" id="et-app-strings"><h1>App & API strings</h1><p>Load a language bundle, edit its JSON values, then explicitly save it to the translation API.</p><p><select id="et-app-locale">';
  foreach (Translations::locales() as $slug=>$label) { echo '<option value="'.esc_attr($slug).'">'.esc_html($label[0]).'</option>'; }
  echo '</select> <button type="button" class="button" id="et-app-load">Load strings</button> <button type="button" class="button button-primary" id="et-app-save" disabled>Save strings</button></p><textarea id="et-app-json" class="large-text code" rows="24" aria-label="Translation strings JSON" disabled></textarea><p role="status" id="et-app-status"></p><h2>Content type inventory</h2><p>Single-ID types registered on this environment:</p><ul>';
  foreach (Translations::all_single_id_types() as $type) { echo '<li>'.esc_html($type).': '.(post_type_exists($type) ? 'registered' : 'not registered').'</li>'; }
  echo '</ul></div>';
 }
 private static function error($text) { set_transient('et_pll_notice_'.get_current_user_id(),$text,MINUTE_IN_SECONDS); }
 public static function notices() { $key='et_pll_notice_'.get_current_user_id(); $notice=get_transient($key); if ($notice) { delete_transient($key); echo '<div class="notice notice-error"><p>'.esc_html($notice).'</p></div>'; } }
}
