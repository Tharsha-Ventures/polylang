<?php
/** Socialize (BuddyPress & bbPress) translation contracts; no network/database. */
define('ABSPATH', __DIR__ . '/');
define('HOUR_IN_SECONDS', 3600);
define('MINUTE_IN_SECONDS', 60);
define('DAY_IN_SECONDS', 86400);

class WP_Error { public $code; public $message; public function __construct($code,$message,$data=array()){$this->code=$code;$this->message=$message;} public function get_error_code(){return $this->code;} }
class WP_REST_Response { private $data; public $status; public function __construct($data,$status=200){$this->data=$data;$this->status=$status;} public function get_data(){return $this->data;} public function set_data($data){$this->data=$data;} }
function is_wp_error($v){return $v instanceof WP_Error;}
function apply_filters($tag,$value){return $value;}
function get_current_user_id(){return 7;}
function sanitize_key($v){return preg_replace('/[^a-z0-9_-]/','',strtolower($v));}
function sanitize_text_field($v){return trim(strip_tags($v));}
function wp_kses_post($v){return preg_replace('~<script\b[^>]*>.*?</script>~is','',$v);}
function wp_slash($v){return is_array($v)?array_map('wp_slash',$v):addslashes($v);}
function wp_unslash($v){return stripslashes($v);}
function wp_json_encode($v){return json_encode($v);}
function get_metadata($kind,$id,$key,$single=true){return $GLOBALS['meta'][$kind][$id][$key]??'';}
function update_metadata($kind,$id,$key,$value){$GLOBALS['meta'][$kind][$id][$key]=is_string($value)?stripslashes($value):$value;}
function get_post_meta($id,$key,$single=true){return get_metadata('post',$id,$key,$single);}
function update_post_meta($id,$key,$value){update_metadata('post',$id,$key,$value);}
function get_post_type($id){return $GLOBALS['types'][$id]??'topic';}
function get_post($id){return $GLOBALS['posts'][$id]??null;}
function is_admin(){return $GLOBALS['is_admin']??false;}
function get_the_ID(){return 71;}
function pll_current_language($v){return $GLOBALS['locale']??'hi';}
function get_option($key,$default=false){return $GLOBALS['options'][$key]??$default;}
function set_transient($key,$value,$ttl){$GLOBALS['transients'][$key]=$value;}
function current_user_can($cap,$id=0){return !in_array($cap.':'.$id,$GLOBALS['denied']??array(),true);}
function absint($v){return abs((int)$v);}
function wp_is_post_revision($id){return false;}
function wp_is_post_autosave($id){return false;}
function wp_verify_nonce($nonce,$action){return $nonce==='valid' && (!isset($GLOBALS['expected_nonce_action']) || $GLOBALS['expected_nonce_action']===$action);}
function esc_html($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function esc_attr($v){return esc_html($v);}
function wp_update_post($args){foreach($args as $k=>$v){$GLOBALS['posts'][$args['ID']]->$k=$v;}}
function register_rest_field($type,$name,$settings){$GLOBALS['rest_fields'][$type]=$settings;}
function add_filter($hook,$cb,$p=10,$a=1){$GLOBALS['bp_filters'][$hook]=$cb;}
function add_action($hook,$cb,$p=10,$a=1){$GLOBALS['bp_hooks'][$hook]=$cb;}
function add_meta_box($id,$title,$cb,$screen,$context,$priority){$GLOBALS['bp_metaboxes'][$id]=$cb;}
function get_current_screen(){return (object)array('id'=>'toplevel_page_bp-groups');}
function wp_nonce_field($action,$name){echo '<input name="'.$name.'" value="valid">';}
function bp_current_user_can($cap){return !in_array($cap.':0',$GLOBALS['denied']??array(),true);}
function groups_get_group($id){return (object)array('id'=>isset($GLOBALS['bp_groups'][$id])?$id:0);}
function groups_get_groupmeta($id,$key,$single=true){return $GLOBALS['bp_groupmeta'][$id][$key]??'';}
function groups_update_groupmeta($id,$key,$value){$GLOBALS['bp_groupmeta'][$id][$key]=is_string($value)?stripslashes($value):$value;}
function bp_activity_get_meta($id,$key,$single=true){return $GLOBALS['bp_activitymeta'][$id][$key]??'';}
function bp_activity_update_meta($id,$key,$value){$GLOBALS['bp_activitymeta'][$id][$key]=is_string($value)?stripslashes($value):$value;}

require __DIR__.'/../src/elderstalent/translations.php';
require __DIR__.'/../src/elderstalent/providers.php';
require __DIR__.'/../src/elderstalent/admin.php';
require __DIR__.'/../src/elderstalent/rest.php';
require __DIR__.'/../src/elderstalent/publication.php';
require __DIR__.'/../src/elderstalent/socialize.php';

use EldersTalent\Polylang\Admin as Editor;
use EldersTalent\Polylang\Publication as Publish;
use EldersTalent\Polylang\Rest as Preview;
use EldersTalent\Polylang\Socialize as Social;
use EldersTalent\Polylang\Translations as Storage;

function check($condition, $message) {
 if (!$condition) { throw new RuntimeException($message); }
 echo "PASS $message\n";
}

Social::boot();
check(isset($GLOBALS['bp_hooks']['bp_groups_admin_meta_boxes'], $GLOBALS['bp_hooks']['bp_group_admin_edit_after'], $GLOBALS['bp_hooks']['bp_activity_admin_meta_boxes'], $GLOBALS['bp_hooks']['bp_activity_admin_edit_after']), 'BuddyPress group and activity admin hooks registered');
check(isset($GLOBALS['bp_filters']['bp_get_group_name'], $GLOBALS['bp_filters']['bp_get_group_description'], $GLOBALS['bp_filters']['bp_get_activity_content_body']), 'BuddyPress group and activity display filters registered');

foreach (array('forum', 'topic', 'reply') as $bbpType) {
 check(in_array($bbpType, Storage::optional_types(), true) && !in_array($bbpType, Storage::types(), true), "$bbpType is an optional non-blocking single-ID type");
 check(Editor::supported($bbpType), "$bbpType exposes translation editor");
}

$GLOBALS['options']['et_pll_language_rollout'] = array('app' => array('enabled' => true, 'locales' => array('en', 'hi')));
$GLOBALS['types'][71] = 'topic';
$GLOBALS['meta']['post'][71] = array();
$topicPost = (object) array('ID' => 71, 'post_type' => 'topic', 'post_status' => 'publish', 'post_title' => 'Community topic', 'post_content' => 'English topic body', 'post_excerpt' => '');
check(!is_wp_error(Publish::rest($topicPost, new ArrayObject(array('id' => 71, 'et_pll_translations' => null)))), 'topic publishing is not blocked when translations are optional');
$classicTopic = Publish::classic(array('post_type' => 'topic', 'post_status' => 'publish', 'post_title' => 'Community topic', 'post_content' => 'English topic body', 'post_excerpt' => ''), array('ID' => 71));
check($classicTopic['post_status'] === 'publish', 'classic topic publish remains unblocked without all eight translations');

$_POST = array('et_pll_dirty' => '1', 'et_pll_nonce' => 'valid', 'et_pll_translations' => wp_slash(json_encode(array('hi' => array('title' => 'हिन्दी विषय', 'content' => '<p>हिन्दी चर्चा</p>')))));
$GLOBALS['expected_nonce_action'] = 'et_pll_save_post_71';
Editor::save_post(71, $topicPost);
$GLOBALS['is_admin'] = false;
$GLOBALS['locale'] = 'hi';
check(Storage::title('Community topic', 71) === 'हिन्दी विषय' && Storage::content('English topic body') === '<p>हिन्दी चर्चा</p>', 'topic title and content localize on frontend');

$GLOBALS['bp_groups'][15] = true;
$GLOBALS['denied'] = array();
check(Preview::can_preview(array('kind' => 'bp-group', 'id' => 15)), 'authorized moderator can preview BuddyPress group');
check(!Preview::can_preview(array('kind' => 'bp-group', 'id' => 999)), 'missing BuddyPress group preview rejected');
$GLOBALS['denied'] = array('bp_moderate:0', 'manage_options:0');
check(!Preview::can_preview(array('kind' => 'bp-group', 'id' => 15)), 'unauthorized BuddyPress group preview rejected');
$GLOBALS['denied'] = array();

$_POST = array('et_pll_dirty' => '1', 'et_pll_nonce' => 'valid', 'et_pll_translations' => wp_slash(json_encode(array('hi' => array('title' => 'वरिष्ठ समूह', 'content' => '<p>समूह विवरण</p><script>bad()</script>', 'meta' => array('provider' => 'runpod', 'verified' => true))))));
$GLOBALS['expected_nonce_action'] = 'et_pll_save_bp-group_15';
Social::save_group(15);
$groupObj = (object) array('id' => 15);
check(Social::group_name('Seniors Group', $groupObj) === 'वरिष्ठ समूह', 'BuddyPress group name localizes on frontend');
check(Social::group_description('English description', $groupObj) === '<p>समूह विवरण</p>', 'BuddyPress group description sanitizes and localizes');
$GLOBALS['locale'] = 'ta';
check(Social::group_name('Seniors Group', $groupObj) === 'Seniors Group', 'missing BuddyPress group language falls back to source');
$GLOBALS['is_admin'] = true;
$GLOBALS['locale'] = 'hi';
check(Social::group_name('Seniors Group', $groupObj) === 'Seniors Group', 'admin retains English BuddyPress group name');
$GLOBALS['is_admin'] = false;

ob_start();
Social::render_group_metabox($groupObj);
$groupHtml = ob_get_clean();
check(strpos($groupHtml, 'data-kind="bp-group"') !== false && substr_count($groupHtml, 'role="tab"') === 8, 'BuddyPress group metabox renders eight language tabs');

$activityObj = (object) array('id' => 88, 'type' => 'activity_update');
$curriculumObj = (object) array('id' => 89, 'type' => 'new_blog_lesson');
$_POST = array('et_pll_dirty' => '1', 'et_pll_nonce' => 'valid', 'et_pll_translations' => wp_slash(json_encode(array('hi' => array('content' => 'सुप्रभात मित्रों', 'meta' => array('provider' => 'sarvam'))))));
$GLOBALS['expected_nonce_action'] = 'et_pll_save_bp-activity_88';
Social::save_activity($activityObj, false);
check(Social::activity_content('Good morning friends', $activityObj) === 'सुप्रभात मित्रों', 'BuddyPress activity content localizes on frontend');
$GLOBALS['bp_activitymeta'][89]['_et_i18n_hi_content'] = 'Leaked lesson';
check(Social::activity_content('Original lesson', $curriculumObj) === 'Original lesson', 'excluded curriculum activity type never reads translation metadata');

$_POST['et_pll_nonce'] = 'invalid';
$beforeActivityMeta = $GLOBALS['bp_activitymeta'];
Social::save_activity($activityObj, false);
check($GLOBALS['bp_activitymeta'] === $beforeActivityMeta, 'invalid nonce prevents BuddyPress activity translation save');

echo "Socialize checks completed.\n";
