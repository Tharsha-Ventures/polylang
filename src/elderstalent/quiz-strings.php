<?php
/** Quiz display text only; Tutor grading tables remain untouched. GPL-3.0-or-later. */
namespace EldersTalent\Polylang;
defined('ABSPATH') || exit;
final class QuizStrings {
 public static function boot() {
  add_action('add_meta_boxes',function($type){if('tutor_quiz'===$type)add_meta_box('et-quiz-strings','Question and answer translations',array(__CLASS__,'editor'),$type,'normal');});
  add_action('add_meta_boxes',function($type){if('courses'===$type)add_meta_box('et-course-quiz-strings','Quiz translations',array(__CLASS__,'course_editor'),$type,'normal');});
  add_action('admin_menu',function(){add_submenu_page(null,'Quiz translations','Quiz translations','read','et-pll-quiz-translations',array(__CLASS__,'page'));});
  add_action('rest_api_init',function(){register_rest_route('et-pll/v1','/quiz-translations',array('methods'=>'PUT','permission_callback'=>array(__CLASS__,'can_edit'),'callback'=>array(__CLASS__,'save')));});
 }
 public static function course_editor($post) {
  global $wpdb;
  $ids=$wpdb->get_col($wpdb->prepare("SELECT q.ID FROM {$wpdb->posts} q LEFT JOIN {$wpdb->posts} topic ON topic.ID=q.post_parent WHERE q.post_type='tutor_quiz' AND (q.post_parent=%d OR topic.post_parent=%d) ORDER BY q.ID",$post->ID,$post->ID));
  echo '<p>Save English questions in the course builder first, then open the separate translation editor.</p><ul>';
  foreach($ids as $id)if(current_user_can('edit_post',$id))echo '<li><a href="'.esc_url(admin_url('admin.php?page=et-pll-quiz-translations&quiz='.(int)$id)).'">'.esc_html(get_the_title($id)).' — Translate questions and answers</a></li>';
  echo '</ul>';
 }
 public static function page() {
  $id=absint($_GET['quiz']??0);
  if('tutor_quiz'!==get_post_type($id)||!current_user_can('edit_post',$id))wp_die('You cannot edit this quiz.');
  Admin::enqueue();wp_print_styles('et-pll-editor');
  echo '<div class="wrap"><h1>Quiz translations: '.esc_html(get_the_title($id)).'</h1>';
  self::editor(get_post($id));echo '</div>';
 }
 public static function item($kind,$id) {
  global $wpdb;
  if ('quiz-question'===$kind) {
   $row=$wpdb->get_row($wpdb->prepare("SELECT question_id,quiz_id,question_title,question_description FROM {$wpdb->prefix}tutor_quiz_questions WHERE question_id=%d",$id));
   return $row ? array('quiz'=>(int)$row->quiz_id,'source'=>array('title'=>$row->question_title,'content'=>$row->question_description)) : null;
  }
  if ('quiz-answer'===$kind) {
   $row=$wpdb->get_row($wpdb->prepare("SELECT a.answer_id,a.answer_title,q.quiz_id FROM {$wpdb->prefix}tutor_quiz_question_answers a JOIN {$wpdb->prefix}tutor_quiz_questions q ON q.question_id=a.belongs_question_id WHERE a.answer_id=%d",$id));
   return $row ? array('quiz'=>(int)$row->quiz_id,'source'=>array('title'=>$row->answer_title)) : null;
  }
  return null;
 }
 public static function can_edit($request) {
  $item=self::item($request['kind'],absint($request['id']));
  return $item && 'tutor_quiz'===get_post_type($item['quiz']) && (current_user_can('edit_post',$item['quiz'])||(class_exists(FormTranslations::class)&&FormTranslations::can_edit($item['quiz'],'tutor_quiz')));
 }
 public static function key($kind,$id,$language,$field) { return '_et_'.str_replace('-','_',$kind).'_'.(int)$id.'_'.$language.'_'.$field; }
 public static function read($kind,$id,$language) {
  $item=self::item($kind,$id);$out=array();
  if ($item) foreach(array('title','content','meta') as $field)$out[$field]=get_post_meta($item['quiz'],self::key($kind,$id,$language,$field),true);
  return $out;
 }
 public static function save($request) {
  if (!self::can_edit($request)) return new \WP_Error('et_quiz_permission','You cannot edit this quiz.',array('status'=>403));
  $data=$request['translations'];if(!Publication::valid($data))return new \WP_Error('et_quiz_input','Invalid translation fields.',array('status'=>400));
  $kind=$request['kind'];$id=absint($request['id']);$item=self::item($kind,$id);
  foreach($data as $language=>$fields)foreach(array('title','content') as $field)if(isset($fields[$field])){
   if(!array_key_exists($field,$item['source']))continue;
   if(substr_count($fields[$field],'{dash}')!==substr_count($item['source'][$field],'{dash}'))return new \WP_Error('et_quiz_placeholder','Keep every {dash} placeholder unchanged.',array('status'=>400));
  }
  foreach($data as $language=>$fields)foreach(array('title','content') as $field)if(isset($fields[$field])&&array_key_exists($field,$item['source']))update_post_meta($item['quiz'],self::key($kind,$id,$language,$field),wp_slash('title'===$field?sanitize_text_field($fields[$field]):wp_kses_post($fields[$field])));
  foreach($data as $language=>$fields){$meta=is_array($fields['meta']??null)?$fields['meta']:array();update_post_meta($item['quiz'],self::key($kind,$id,$language,'meta'),array('verified'=>!empty($meta['verified']),'provider'=>is_string($meta['provider']??null)?sanitize_key($meta['provider']):'','updated_by'=>get_current_user_id(),'updated_at'=>gmdate('c')));}
  return new \WP_REST_Response(array('saved'=>true));
 }
 public static function editor($post) {
  if(!current_user_can('edit_post',$post->ID)&&(!class_exists(FormTranslations::class)||!FormTranslations::can_edit($post->ID,'tutor_quiz')))return;
  global $wpdb;$questions=$wpdb->get_results($wpdb->prepare("SELECT question_id FROM {$wpdb->prefix}tutor_quiz_questions WHERE quiz_id=%d ORDER BY question_id",$post->ID));
  echo '<p>Display translations only. Save English quiz changes first. Answer IDs, correct answers and grading values stay unchanged. Use Save translations for each item.</p>';
  foreach($questions as $question){self::panel('quiz-question',(int)$question->question_id);$answers=$wpdb->get_col($wpdb->prepare("SELECT answer_id FROM {$wpdb->prefix}tutor_quiz_question_answers WHERE belongs_question_id=%d ORDER BY answer_id",$question->question_id));foreach($answers as $id)self::panel('quiz-answer',(int)$id);}
 }
 private static function panel($kind,$id) {
  $item=self::item($kind,$id);echo '<details class="et-quiz-item"><summary>'.esc_html(('quiz-question'===$kind?'Question ':'Answer ').$id).'</summary>';
  Admin::editor($kind,$id,'',$item['source']);echo '<button type="button" class="button et-quiz-save">Save translations</button><p class="et-quiz-save-status" role="status"></p></details>';
 }
}
