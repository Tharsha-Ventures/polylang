<?php
/** Deterministic extension contract tests. No database, credentials or paid API calls. */
define('ABSPATH',__DIR__.'/');
define('HOUR_IN_SECONDS',3600); define('MINUTE_IN_SECONDS',60); define('DAY_IN_SECONDS',86400);
class WP_Error { public $code; public $message; public function __construct($code,$message,$data=array()){$this->code=$code;$this->message=$message;} public function get_error_code(){return $this->code;} }
class WP_REST_Response { private $data; public $status; public function __construct($data,$status=200){$this->data=$data;$this->status=$status;} public function get_data(){return $this->data;} public function set_data($data){$this->data=$data;} }
function is_wp_error($v){return $v instanceof WP_Error;}
function apply_filters($tag,$value){return 'et_pll_public_strings' === $tag ? ($GLOBALS['public_strings']??$value) : $value;}
function pll_translate_string($value,$locale){return $GLOBALS['string_translations'][$locale][$value]??$value;}
function get_current_user_id(){return 7;}
function sanitize_key($v){return preg_replace('/[^a-z0-9_-]/','',strtolower($v));}
function sanitize_text_field($v){return trim(strip_tags($v));}
function wp_kses_post($v){return preg_replace('~<script\b[^>]*>.*?</script>~is','',$v);}
function wp_slash($v){return is_array($v)?array_map('wp_slash',$v):addslashes($v);}
function wp_unslash($v){return stripslashes($v);}
function wp_json_encode($v){return json_encode($v);}
function wp_salt($v){return 'test-secret';}
function get_metadata($kind,$id,$key,$single){return $GLOBALS['meta'][$kind][$id][$key]??'';}
function update_metadata($kind,$id,$key,$value){$GLOBALS['meta'][$kind][$id][$key]=is_string($value)?stripslashes($value):$value;}
function get_post_meta($id,$key,$single){return get_metadata('post',$id,$key,$single);}
function update_post_meta($id,$key,$value){update_metadata('post',$id,$key,$value);}
function get_post_type($id){return $GLOBALS['types'][$id]??'courses';}
function get_post($id){return $GLOBALS['posts'][$id]??null;}
function get_term($id){return $GLOBALS['terms'][$id]??(object)array('term_id'=>$id,'taxonomy'=>'course-category');}
function is_admin(){return $GLOBALS['is_admin']??false;}
function get_the_ID(){return 42;}
function pll_current_language($v){return $GLOBALS['locale']??'hi';}
function get_transient($key){return $GLOBALS['transients'][$key]??false;}
function set_transient($key,$value,$ttl){$GLOBALS['transients'][$key]=$value;}
function get_option($key){return $GLOBALS['options'][$key]??false;}
function update_option($key,$value,$autoload=false){$GLOBALS['options'][$key]=$value;}
function PLL(){return $GLOBALS['pll_fixture'];}
function add_option($key,$value,$unused='',$autoload=false){if(isset($GLOBALS['options'][$key]))return false;$GLOBALS['options'][$key]=$value;return true;}
function delete_option($key){unset($GLOBALS['options'][$key]);}
function wp_remote_request($url,$args){$GLOBALS['http'][]=array($url,$args);return ($GLOBALS['transport'])($url,$args);}
function wp_remote_retrieve_response_code($v){return $v['code'];}
function wp_remote_retrieve_body($v){return json_encode($v['data']);}
function current_user_can($cap,$id=0){return !in_array($cap.':'.$id,$GLOBALS['denied']??array(),true);}
function absint($v){return abs((int)$v);}
function rest_ensure_response($v){return new WP_REST_Response($v);}
function wp_is_post_revision($id){return false;}
function wp_is_post_autosave($id){return false;}
function wp_verify_nonce($nonce,$action){return $nonce==='valid' && (!isset($GLOBALS['expected_nonce_action']) || $GLOBALS['expected_nonce_action']===$action);}
function pll_get_post_language($id){return $GLOBALS['languages'][$id]??'en';}
function pll_get_post_translations($id){return $GLOBALS['links'][$id]??array();}
function pll_set_post_language($id,$locale){$GLOBALS['languages'][$id]=$locale;}
function pll_save_post_translations($links){$GLOBALS['saved_links']=$links;}
function get_post_type_object($type){return (object)array('cap'=>(object)array('create_posts'=>'edit_posts'));}
function wp_insert_post($args,$error){$id=$args['ID']??(100+count($GLOBALS['writes']??array()));$GLOBALS['writes'][$id]=$args;return $id;}
function wpautop($v){return '<p>'.$v.'</p>';}
function esc_html($v){return htmlspecialchars($v,ENT_QUOTES,'UTF-8');}
function esc_attr($v){return esc_html((string)$v);}
function post_password_required($post){return !empty($post->post_password);}
function is_post_publicly_viewable($post){return $post->post_status==='publish';}
require __DIR__.'/../src/elderstalent/translations.php';
require __DIR__.'/../src/elderstalent/providers.php';
require __DIR__.'/../src/elderstalent/admin.php';
require __DIR__.'/../src/elderstalent/rest.php';
use EldersTalent\Polylang\Translations as T;
use EldersTalent\Polylang\Providers as P;
use EldersTalent\Polylang\Admin as A;
use EldersTalent\Polylang\Rest as R;
$checks=0;
function check($condition,$message){global $checks;$checks++;if(!$condition){throw new RuntimeException($message);} echo "PASS $message\n";}
check(count(T::locales())===9,'nine supported locales');
check(T::locales()['ml']===array('മലയാളം','ml_IN') && T::locales()['gu']===array('ગુજરાતી','gu_IN'),'Malayalam and Gujarati native labels and WordPress locales');
$GLOBALS['seeded']=array_fill_keys(array('en','hi','ta','te','kn','mr','bn'),true);
$GLOBALS['seed_adds']=array();
$GLOBALS['pll_fixture']=(object)array('model'=>new class {
 public $languages;
 public function __construct(){ $this->languages=new class {public function add($args){$GLOBALS['seed_adds'][]=$args['slug'];$GLOBALS['seeded'][$args['slug']]=true;return (object)$args;}}; }
 public function get_language($slug){return $GLOBALS['seeded'][$slug]??false;}
});
$GLOBALS['options']['et_pll_locales_seeded']=1;
T::seed();T::seed();
check($GLOBALS['seed_adds']===array('ml','gu'),'existing seven-language setup adds only missing languages and remains idempotent');
check(!T::locale('xx') && !T::locale(array()),'invalid locale rejected');
$types=T::post_types(array_merge(array_combine(T::types(),T::types()),array('post'=>'post','page'=>'page')));
foreach(T::types() as $singleType){check(!isset($types[$singleType]),"$singleType excluded from linked translation model");}
check(isset($types['post'],$types['page']),'editorial post and page remain in linked translation model');
T::save('post',42,array('hi'=>array('title'=>"नमस्ते O'Reilly",'content'=>'<p>Hindi</p><script>alert(1)</script>','meta'=>array('provider'=>'RunPod','verified'=>true)),'xx'=>array('title'=>'invalid'),'en'=>array('title'=>'overwrite')));
check(T::field('English','title',42)==="नमस्ते O'Reilly",'single-ID translation preserves Unicode and apostrophes');
check(T::field('English excerpt','excerpt',42)==='English excerpt','missing field falls back to source');
check(T::field('English','title',42,'en')==='English','English source stays unchanged');
check(strpos(T::read('post',42,'hi')['content'],'script')===false,'stored content sanitized');
check(T::read('post',42,'hi')['meta']['verified']===true,'verification attribution saved');
check(T::read('post',42,'xx')['title']==='' && T::read('post',42,'en')['title']==='','unsupported and English metadata not written');
check(T::title('English',42)==="नमस्ते O'Reilly" && T::content('English content')==='<p>Hindi</p>' && T::excerpt('English excerpt',(object)array('ID'=>42))==='English excerpt','frontend hooks localize title and content and fall back for missing excerpt');
$GLOBALS['is_admin'] = true;
check(T::title('English',42)==='English' && T::content('English content')==='English content','admin rendering preserves source fields');
$GLOBALS['is_admin'] = false;
$statusPostId = 43;
T::save('post',$statusPostId,array('hi'=>array('title'=>'Hindi','meta'=>array('verified'=>true)),'ta'=>array('title'=>'Tamil','meta'=>array('provider'=>'aws')),'te'=>array('title'=>'Telugu')));
ob_start();
A::column('et_translations',$statusPostId);
$statuses = ob_get_clean();
foreach (array('HI ✓', 'TA AI', 'TE Draft', 'KN +') as $status) {
 check(strpos($statuses, $status) !== false, "translation column shows $status");
}
$term=(object)array('term_id'=>11,'name'=>'English','description'=>'Source');
T::save('term',11,array('hi'=>array('title'=>'Hindi name','content'=>'Hindi description')));
$localized=T::term($term,'course-category');
check($localized->name==='Hindi name' && $term->name==='English','term localization does not mutate cached source object');
$source='<p>Hello {{name}} %1$s :count [course id="4"] https://example.com &amp; <strong>world</strong></p><!-- wp:paragraph -->';
$fragments=P::fragments($source);
check(implode('',array_column($fragments,0))===$source,'segmentation round-trips HTML, blocks, placeholders, shortcodes and URLs');
foreach($fragments as $fragment){if($fragment[1])check(!preg_match('/[<>\[\]{}%]|https?:/',$fragment[0]),'protected syntax never sent to provider');}
$long=str_repeat('தமிழ் ',400); $pieces=P::fragments($long);
check(implode('',array_column($pieces,0))===$long && max(array_map('mb_strlen',array_column($pieces,0)))<=600,'Unicode text split without corruption');
$_ENV['SARVAM_API_KEY']='test-key'; $GLOBALS['http']=array();
$GLOBALS['transport']=function($url,$args){return array('code'=>200,'data'=>array('translated_text'=>'नमस्ते'));};
$before=$GLOBALS['meta'];$result=P::preview(array('content'=>'<p>Hello {{name}}</p>'),'hi','sarvam');
check($result['status']==='completed' && strpos($result['fields']['content'],'{{name}}')!==false,'Sarvam preview preserves placeholders');
check($before===$GLOBALS['meta'],'AI preview does not save content');
P::preview(array('content'=>'<p>Hello {{name}}</p>'),'hi','sarvam');
check(count($GLOBALS['http'])===1,'completed segments cached across retries');
$_ENV['RUNPOD_API_KEY']='test-key';$_ENV['RUNPOD_ENDPOINT_ID']='test-endpoint';$GLOBALS['http']=array();
$GLOBALS['transport']=function($url,$args){return array('code'=>200,'data'=>strpos($url,'/run')!==false?array('id'=>'job-1','status'=>'IN_QUEUE'):array('status'=>'COMPLETED','output'=>array('status'=>'success','translations'=>array('hin_Deva'=>array('अनुवाद')))));};
$result=P::preview(array('title'=>'Async source'),'hi','runpod');
check($result['status']==='pending','RunPod queued job returns pending');
$result=P::preview(array('title'=>'Async source'),'hi','runpod');
check($result['status']==='completed' && count($GLOBALS['http'])===2 && strpos($GLOBALS['http'][1][0],'/status/job-1')!==false,'retry polls existing RunPod job without resubmission');
$GLOBALS['transport']=function($url,$args){$body=json_decode($args['body'],true);$language=$body['input']['target_languages'][0];return array('code'=>200,'data'=>array('id'=>'new-locale-job','status'=>'COMPLETED','output'=>array('status'=>'success','translations'=>array($language=>array('Translated new language')))));};
foreach(array('ml'=>'mal_Mlym','gu'=>'guj_Gujr') as $locale=>$expected){
 $result=P::preview(array('title'=>'New language source'),''.$locale,'runpod');$last=end($GLOBALS['http']);$body=json_decode($last[1]['body'],true);
 check($result['status']==='completed' && $body['input']['target_languages']===array($expected),'RunPod mapping works for '.$locale);
}
$GLOBALS['http']=array();
$GLOBALS['transport']=function($url,$args){
 $body=json_decode($args['body']??'{}',true);$text=$body['input']['texts'][0]??'';
 return array('code'=>200,'data'=>array('id'=>'limit-job','status'=>'COMPLETED','output'=>strlen($text)>150?array('status'=>'error','code'=>'INPUT_TOKEN_LIMIT'):array('status'=>'success','translations'=>array('hin_Deva'=>array('smaller output')))));
};
$result=P::preview(array('title'=>str_repeat('Long test text ',18)),'hi','runpod');
check($result['status']==='completed' && count($GLOBALS['http'])>1,'confirmed RunPod token limits retry with smaller fragments');
$GLOBALS['transport']=function(){return new WP_Error('timeout','timeout');};$GLOBALS['http']=array();
P::preview(array('title'=>'Unknown submission'),'hi','runpod');
$result=P::preview(array('title'=>'Unknown submission'),'hi','runpod');
check(is_wp_error($result) && $result->code==='et_submission_unknown' && count($GLOBALS['http'])===1,'ambiguous submission never automatically duplicates paid job');
$_ENV['AWS_TRANSLATE_ACCESS_KEY_ID']='test-access';$_ENV['AWS_TRANSLATE_SECRET_ACCESS_KEY']='test-secret';$GLOBALS['http']=array();
$GLOBALS['transport']=function($url,$args){return array('code'=>200,'data'=>array('TranslatedText'=>'AWS output'));};
$result=P::preview(array('title'=>'AWS source'),'ta','aws');
check($result['status']==='completed' && strpos($GLOBALS['http'][0][1]['headers']['Authorization'],'AWS4-HMAC-SHA256 Credential=test-access/')===0,'AWS request signed with server credentials');
check($GLOBALS['http'][0][1]['headers']['x-amz-target']==='AWSShineFrontendService_20170701.TranslateText','AWS target matches TranslateText protocol');
$GLOBALS['denied']=array('edit_post:42');
check(!R::can_preview(array('kind'=>'post','id'=>42)),'preview rejects unauthorized source post');
$GLOBALS['denied']=array();
check(is_wp_error(R::preview(array('locale'=>'xx','driver'=>'aws','fields'=>array('title'=>'x')))),'preview rejects unsupported locale');
check(is_wp_error(R::preview(array('locale'=>'hi','driver'=>'aws','fields'=>array('content'=>str_repeat('x',100001))))),'preview bounds request size');
$GLOBALS['http'] = array();
$GLOBALS['transport'] = static function ($url) {
 if (substr($url, -4) === '/run') { return array('code'=>200,'data'=>array('id'=>'rest-job','status'=>'IN_QUEUE')); }
 return array('code'=>200,'data'=>array('status'=>'COMPLETED','output'=>array('status'=>'success','translations'=>array('hin_Deva'=>array('REST draft')))));
};
$request = array('locale'=>'hi','driver'=>'runpod','fields'=>array('title'=>'REST polling source'));
$metaBefore = $GLOBALS['meta'];
$pending = R::preview($request);
check($pending->status===202 && $pending->get_data()['retry_after']>0,'preview REST returns HTTP 202 with retry delay');
$completed = R::preview($request);
check($completed instanceof WP_REST_Response && $completed->status===200 && $completed->get_data()['fields']['title']==='REST draft' && count($GLOBALS['http'])===2 && substr($GLOBALS['http'][1][0],-16)==='/status/rest-job' && $GLOBALS['meta']===$metaBefore,'preview REST resumes the same job and returns a draft without saving');
$GLOBALS['types'][1]='post';$post=(object)array('post_type'=>'post','ID'=>1);$GLOBALS['links'][1]=array('en'=>1,'hi'=>2);
$_POST=array('et_pll_dirty'=>'1','et_pll_nonce'=>'valid','et_pll_translations'=>wp_slash(json_encode(array('hi'=>array('title'=>'Linked Hindi'),'ta'=>array('title'=>'New Tamil')))));
$GLOBALS['denied']=array('edit_post:2'); A::save_post(1,$post);
check(empty($GLOBALS['writes']),'linked save refuses unauthorized existing translation before writing');
$GLOBALS['denied']=array(); A::save_post(1,$post);
check(isset($GLOBALS['writes'][2]) && !isset($GLOBALS['writes'][1]),'linked update changes target, never source ID');
$new=$GLOBALS['saved_links']['ta'];check($GLOBALS['writes'][$new]['post_status']==='draft','new linked translations remain drafts');
$GLOBALS['writes']=array();$_POST['et_pll_nonce']='invalid'; A::save_post(1,$post);
check(!$GLOBALS['writes'],'invalid nonce prevents translation save');

$_POST['et_pll_nonce'] = 'valid';
$_POST['et_pll_translations'] = wp_slash(json_encode(array('hi' => array('title' => 'Hindi draft'))));
$canonicalTypes = array('event_organizer', 'event_venue', 'company', 'courses', 'course-bundle', 'offline_courses', 'lesson', 'topics', 'tutor_quiz', 'tutor_assignments', 'job_listing', 'event_listing', 'product', 'tip', 'thought', 'challenge', 'humour_zone', 'spiritual_zone');
foreach ($canonicalTypes as $index => $type) {
 $id = 200 + $index;
 $GLOBALS['types'][$id] = $type;
 $GLOBALS['saved_links'] = array();
 A::save_post($id, (object) array('ID' => $id, 'post_type' => $type));
 check(
  get_post_meta($id, '_et_i18n_hi_title', true) === 'Hindi draft' && !$GLOBALS['writes'] && !$GLOBALS['saved_links'],
  "$type editor saves translation metadata on the original ID"
 );
}

$pageId = 300;
$GLOBALS['types'][$pageId] = 'page';
A::save_post($pageId, (object) array('ID' => $pageId, 'post_type' => 'page'));
$pageTranslation = $GLOBALS['saved_links']['hi'] ?? $pageId;
check(
 $pageTranslation !== $pageId && ($GLOBALS['saved_links']['en'] ?? null) === $pageId &&
 ($GLOBALS['writes'][$pageTranslation]['post_type'] ?? null) === 'page' &&
 ($GLOBALS['writes'][$pageTranslation]['post_status'] ?? null) === 'draft' &&
 !isset($GLOBALS['writes'][$pageId]) && get_post_meta($pageId, '_et_i18n_hi_title', true) === '',
 'page editor creates a distinct linked draft and preserves the English source'
);

$response=new WP_REST_Response(array('title'=>array('rendered'=>'Source'),'content'=>array('rendered'=>'Source')));
$password=(object)array('ID'=>42,'post_type'=>'courses','post_password'=>'secret');R::prepare($response,$password,array('lang'=>'hi'));
check($response->get_data()['content']['rendered']==='Source','REST localization does not bypass password protection');
$GLOBALS['posts'][2]=(object)array('post_status'=>'draft');$GLOBALS['denied']=array('read_post:2');
check(!isset(((array)R::post_links(array('id'=>1)))['hi']),'public translation map hides unreadable drafts');

$languages = R::languages()->get_data();
check(array_column($languages, 'slug') === array_keys(T::locales()), 'REST language catalog exposes all supported locales');
check(array_column(array_filter($languages, static function ($language) { return $language['default']; }), 'slug') === array('en'), 'REST language catalog identifies English as the sole default');
check(R::params(array())['lang']['enum'] === array_keys(T::locales()), 'REST collections validate supported locales');
check(R::query(array('post_type'=>'page'),array('lang'=>'hi'))['lang']==='hi' && !isset(R::query(array('post_type'=>'courses'),array('lang'=>'hi'))['lang']),'REST locale filter selects linked pages and preserves canonical courses');
check(R::term_query(array('taxonomy'=>'category'),array('lang'=>'hi'))['lang']==='hi' && !isset(R::term_query(array('taxonomy'=>'course-category'),array('lang'=>'hi'))['lang']),'REST locale filter distinguishes linked and canonical terms');

$GLOBALS['public_strings'] = array('welcome'=>'Welcome','fallback'=>'Source fallback','invalid'=>array('admin-only'));
$GLOBALS['string_translations']['hi'] = array('Welcome'=>'स्वागत है','Admin'=>'Private label');
$bundle = R::strings(array('locale'=>'hi'))->get_data();
check((array)$bundle['strings']===array('welcome'=>'स्वागत है','fallback'=>'Source fallback'),'REST strings export only allowlisted strings and fall back to source');
check(R::strings(array('locale'=>'hi'))->get_data()['version']===$bundle['version'],'unchanged REST strings retain their version');
$GLOBALS['string_translations']['hi']['Welcome'] = 'नमस्ते';
check(R::strings(array('locale'=>'hi'))->get_data()['version']!==$bundle['version'],'editing REST strings changes the bundle version');
check(R::strings(array('locale'=>'xx'))->get_error_code()==='et_locale','REST strings reject unsupported locales');

$course = (object)array('ID'=>42,'post_type'=>'courses','post_password'=>'');
T::save('post',42,array('gu'=>array('title'=>'0')));
$data = array('id'=>42,'title'=>array('raw'=>'Source','rendered'=>'Source'),'excerpt'=>array('rendered'=>'Original excerpt'));
$localized = R::prepare(new WP_REST_Response($data),$course,array('lang'=>'gu'))->get_data();
check($localized['id']===42 && $localized['lang']==='gu' && $localized['title']===array('raw'=>'0','rendered'=>'0') && $localized['excerpt']===$data['excerpt'] && ((array)R::post_links(array('id'=>42)))['gu']===42,'REST post preserves canonical ID, zero titles, and missing-field fallback');
T::save('term',11,array('gu'=>array('title'=>'0')));
$data = array('id'=>11,'name'=>'Source','description'=>'Original description');
$localized = R::prepare_term(new WP_REST_Response($data),get_term(11),array('lang'=>'gu'))->get_data();
check($localized['id']===11 && $localized['lang']==='gu' && $localized['translations']['gu']===11 && $localized['name']==='0' && $localized['description']===$data['description'],'REST term preserves canonical ID, zero labels, and missing-field fallback');

$productId = 500;
$GLOBALS['types'][$productId] = 'product';
$GLOBALS['posts'][$productId] = (object) array('post_type'=>'product','post_password'=>'');
$product = new class($productId) {
 private $id;
 public function __construct($id) { $this->id = $id; }
 public function get_id() { return $this->id; }
};
T::save('post',$productId,array('hi'=>array('title'=>'हिन्दी उत्पाद')));
$GLOBALS['locale'] = 'hi';
check(T::product_name('Original product',$product)==='हिन्दी उत्पाद' && $product->get_id()===$productId,'WooCommerce display name uses translation on the original product ID');
$GLOBALS['locale'] = 'ta';
check(T::product_name('Original product',$product)==='Original product','WooCommerce display name falls back when translation is missing');
$GLOBALS['locale'] = 'hi';
$GLOBALS['is_admin'] = true;
check(T::product_name('Original product',$product)==='Original product','WooCommerce admin keeps the original product name');
$GLOBALS['is_admin'] = false;
$GLOBALS['posts'][$productId]->post_password = 'secret';
check(T::product_name('Original product',$product)==='Original product','WooCommerce display name respects password protection');
$GLOBALS['posts'][$productId]->post_password = '';
$sourceProduct = clone $GLOBALS['posts'][$productId];
foreach (array_keys(T::locales()) as $language) {
 if ($language === 'en') { continue; }
 T::save('post',$productId,array($language=>array('content'=>'<p>'.$language.' description</p>','excerpt'=>$language.' summary')));
 $GLOBALS['locale'] = $language;
 check(T::product_description('Source description',$product)==='<p>'.$language.' description</p>' &&
       T::product_short_description('Source summary',$product)===$language.' summary' &&
       $product->get_id()===$productId && $GLOBALS['posts'][$productId]==$sourceProduct,
       "WooCommerce $language description getters preserve source object and canonical ID");
}
$GLOBALS['locale'] = 'en';
check(T::product_description('Source description',$product)==='Source description' && T::product_short_description('Source summary',$product)==='Source summary','English product descriptions keep source fields');
$GLOBALS['locale'] = 'hi';
$GLOBALS['is_admin'] = true;
check(T::product_description('Source description',$product)==='Source description' && T::product_short_description('Source summary',$product)==='Source summary','Admin description getters keep editable source fields');
$GLOBALS['is_admin'] = false;
$GLOBALS['posts'][$productId]->post_password = 'secret';
check(T::product_description('Source description',$product)==='Source description' && T::product_short_description('Source summary',$product)==='Source summary','Protected product descriptions do not expose translation metadata');
$GLOBALS['posts'][$productId]->post_password = '';
$GLOBALS['posts'][$productId]->post_type = 'product_variation';
check(T::product_description('Variation description',$product)==='Variation description','Variation getter does not substitute a parent product translation');
$GLOBALS['posts'][$productId]->post_type = 'product';
unset($GLOBALS['meta']['post'][$productId]['_et_i18n_hi_content']);
$GLOBALS['meta']['post'][$productId]['_et_i18n_hi_excerpt'] = '0';
check(T::product_description('Source description',$product)==='Source description' && T::product_short_description('Source summary',$product)==='0','Missing product fields fall back while zero-valued translations remain valid');
define('REST_REQUEST',true);
check(T::product_description('Source description',$product)==='Source description' && T::product_short_description('Source summary',$product)==='Source summary','WooCommerce REST source getters are not implicitly localized');

echo "Completed $checks contract checks.\n";
