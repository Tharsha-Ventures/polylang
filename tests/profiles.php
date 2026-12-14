<?php
function get_userdata($id){return $GLOBALS['users'][$id]??false;}
function get_user_meta($id,$key,$single){return get_metadata('user',$id,$key,$single);}
function add_action($hook,$callback,$priority=10,$args=1){$GLOBALS['profile_hooks'][$hook]=$callback;}
function wp_nonce_field($action,$name){echo '<input name="'.$name.'" value="valid">';}
ob_start();require __DIR__.'/translations.php';ob_end_clean();
require __DIR__.'/../src/elderstalent/profiles.php';
use EldersTalent\Polylang\Profiles as Profile;
use EldersTalent\Polylang\Translations as Storage;
use EldersTalent\Polylang\Admin as Editor;
use EldersTalent\Polylang\Rest as Preview;
Profile::boot();check(count($GLOBALS['profile_hooks'])===4,'profile view/save hooks registered');
check(in_array('company',Storage::types(),true)&&Editor::supported('company'),'company gets canonical content translation editor');
$GLOBALS['users'][91]=(object)array('ID'=>91,'roles'=>array('wcfm_vendor'));
$GLOBALS['users'][92]=(object)array('ID'=>92,'roles'=>array('tutor_instructor'));
$GLOBALS['users'][93]=(object)array('ID'=>93,'roles'=>array('customer'));
$GLOBALS['meta']['user'][91]=array('organization_name'=>'Public organization','_store_description'=>'Public vendor description','description'=>'Public biography','user_email'=>'private@example.invalid','mobile_number'=>'private phone','wcfmmp_profile_settings'=>array('payment'=>'private bank'));
$source=$GLOBALS['meta']['user'][91];
check(Profile::supported(91)&&Profile::supported(92)&&!Profile::supported(93),'provider roles supported; ordinary customer profile excluded');
check(Profile::source(91)===array('title'=>'Public organization','excerpt'=>'Public vendor description','content'=>'Public biography'),'only allowlisted public fields enter translation source');
$GLOBALS['meta']['user'][92]=array('_tutor_profile_bio'=>'Tutor biography');check(Profile::source(92)['content']==='Tutor biography','Tutor biography supported when standard bio is empty');
check(Preview::can_preview(array('kind'=>'user','id'=>91)),'authorized public profile preview accepted');
$GLOBALS['denied']=array('edit_user:91');check(!Preview::can_preview(array('kind'=>'user','id'=>91)),'profile preview enforces edit_user capability');$GLOBALS['denied']=array();
check(!Preview::can_preview(array('kind'=>'user','id'=>93))&&!Preview::can_preview(array('kind'=>'user','id'=>0)),'customer and missing profile previews rejected');
ob_start();Profile::editor($GLOBALS['users'][91]);$html=ob_get_clean();
check(substr_count($html,'role="tab"')===8&&strpos($html,'data-kind="user"')!==false&&strpos($html,'readonly')!==false,'provider profile renders eight tabs and saved English source');
check(strpos($html,'private@example.invalid')===false&&strpos($html,'private bank')===false&&strpos($html,'private phone')===false,'private contact and payment fields excluded from translation markup');
$_POST=array('et_pll_dirty'=>'1','et_pll_nonce'=>'valid','et_pll_translations'=>wp_slash(json_encode(array('ta'=>array('title'=>'தமிழ் நிறுவனம்','content'=>'தமிழ் ஆசிரியர்','excerpt'=>'தமிழ் விற்பனையாளர்','meta'=>array('provider'=>'runpod'))))));
$GLOBALS['expected_nonce_action']='et_pll_save_user_91';Profile::save(91);
check(Storage::read('user',91,'ta')['content']==='தமிழ் ஆசிரியர்','profile translations saved separately on canonical user');
foreach($source as $key=>$value)check($GLOBALS['meta']['user'][91][$key]===$value,'original user field preserved: '.$key);
$before=$GLOBALS['meta'];$GLOBALS['denied']=array('edit_user:91');Profile::save(91);check($before===$GLOBALS['meta'],'unauthorized profile write rejected');$GLOBALS['denied']=array();
$_POST['et_pll_nonce']='invalid';Profile::save(91);check($before===$GLOBALS['meta'],'invalid profile nonce rejected');
Profile::save(93);check($before===$GLOBALS['meta'],'customer profile save excluded');
echo "Profile checks completed.\n";
