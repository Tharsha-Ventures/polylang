<?php
/** Add Instructor integration contracts; in-memory fixtures only. */
ob_start(); require __DIR__.'/translations.php'; ob_end_clean();
define('POLYLANG_FILE', __DIR__.'/../polylang.php');
function add_action($hook,$callback,$priority=10,$args=1) {$GLOBALS['provider_hooks'][$hook]=$callback;}
function wp_enqueue_script(...$args) {}
function wp_enqueue_style(...$args) {}
function wp_localize_script(...$args) {}
function wp_print_styles(...$args) {}
function plugins_url($path,$file) {return '/plugins/polylang/'.$path;}
function rest_url($path) {return '/wp-json/'.$path;}
function esc_url_raw($url) {return $url;}
function wp_create_nonce($action) {return 'valid';}
function get_user_meta($id,$key,$single) {return get_metadata('user',$id,$key,$single);}
function update_user_meta($id,$key,$value) {$GLOBALS['meta']['user'][$id][$key]=$value;}
function sanitize_textarea_field($text) {return trim(strip_tags($text));}
require __DIR__.'/../src/elderstalent/publication.php';
require __DIR__.'/../src/elderstalent/provider-form-translations.php';
use EldersTalent\Polylang\ProviderFormTranslations as Provider;
use EldersTalent\Polylang\Translations as Storage;

Provider::boot();
check($GLOBALS['provider_hooks']['tutor_add_new_instructor_form_fields_after'] === array(Provider::class,'tutor_instructor_form'),'Tutor native modal/page form hook registered');
check($GLOBALS['provider_hooks']['user_register'] === array(Provider::class,'created'),'native user creation retains shared translation persistence');
ob_start(); Provider::tutor_instructor_form(); $html=ob_get_clean();
check(substr_count($html,'role="tab"')===8,'Add Instructor renders all eight target language tabs');
foreach(array('hi','ta','te','kn','mr','bn','ml','gu') as $language) {
    check(strpos($html,'data-locale="'.$language.'"')!==false,'Add Instructor language '.$language);
}
check(strpos($html,'tutor_profile_bio')!==false && strpos($html,'data-field="content"')!==false,'translation source maps to Tutor native biography');
check(strpos($html,'data-field="title"')===false && strpos($html,'data-field="excerpt"')===false,'only public biography is exposed by Tutor form');
check(strpos($html,'name="et_provider_translations"')!==false && strpos($html,'name="et_provider_nonce"')!==false,'native form serialization includes translation payload and nonce');
check(strpos($html,'<label>Biography<textarea')!==false && strpos($html,'Public profile translations')!==false,'translation panel labels remain English');

$GLOBALS['denied']=array('manage_options:0');
ob_start(); Provider::tutor_instructor_form(); check(ob_get_clean()==='','Tutor panel is admin-only');
$GLOBALS['denied']=array('create_users:0');
ob_start(); Provider::tutor_instructor_form(); check(ob_get_clean()==='','Tutor panel requires create-user permission');
$GLOBALS['denied']=array();

$id=991;
$original=array('description'=>'English biography','_tutor_profile_bio'=>'English biography','user_email'=>'private@example.invalid','phone_number'=>'private phone','_tutor_profile_job_title'=>'English job title');
$GLOBALS['meta']['user'][$id]=$original;
$samples=array('hi'=>'हिन्दी परीक्षण','ta'=>'தமிழ் சோதனை','te'=>'తెలుగు పరీక్ష','kn'=>'ಕನ್ನಡ ಪರೀಕ್ಷೆ','mr'=>'मराठी चाचणी','bn'=>'বাংলা পরীক্ষা','ml'=>'മലയാളം പരിശോധന','gu'=>'ગુજરાતી પરીક્ષણ');
$data=array(); foreach($samples as $language=>$text) $data[$language]=array('content'=>$text,'user_email'=>'must not save','phone_number'=>'must not save');
$_POST=array('et_provider_nonce'=>'valid','et_provider_translations'=>wp_slash(json_encode($data)),'tutor_profile_bio'=>'English biography');
$GLOBALS['expected_nonce_action']='et_provider_0';
Provider::created($id);
foreach($samples as $language=>$text) check(Storage::read('user',$id,$language)['content']===$text,'native creation translation readback '.$language);
foreach($original as $key=>$value) check($GLOBALS['meta']['user'][$id][$key]===$value,'native source/private field preserved '.$key);
$before=$GLOBALS['meta'];
$_POST['et_provider_nonce']='invalid'; Provider::created($id);
check($before===$GLOBALS['meta'],'invalid creation translation nonce rejected');
$_POST['et_provider_nonce']='valid'; $GLOBALS['denied']=array('create_users:0'); Provider::created($id);
check($before===$GLOBALS['meta'],'unauthorized translation creation rejected');
$GLOBALS['denied']=array(); $_POST['et_provider_translations']='not JSON'; Provider::created($id);
check($before===$GLOBALS['meta'],'malformed translations rejected');
$_POST['et_provider_translations']=wp_slash(json_encode(array('xx'=>array('content'=>'Invalid')))); Provider::created($id);
check($before===$GLOBALS['meta'],'unsupported language rejected');
echo "Tutor Add Instructor translation checks completed.\n";
