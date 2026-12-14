<?php
/** Publishing regressions with deterministic WP fixtures; no database or paid calls. */
ob_start(); require __DIR__.'/translations.php'; ob_end_clean();
function register_rest_field($type,$name,$settings) { $GLOBALS['rest_fields'][$type]=$settings; }
function add_filter(...$args) {}
function add_action(...$args) {}
function wp_update_post($args) { foreach ($args as $key=>$value) { $GLOBALS['posts'][$args['ID']]->$key=$value; } }
require __DIR__.'/../src/elderstalent/publication.php';
use EldersTalent\Polylang\Publication as Publish;
use EldersTalent\Polylang\Translations as Translation;

$GLOBALS['types'][42]='event_listing';
$GLOBALS['posts'][42]=(object)array('ID'=>42,'post_type'=>'event_listing','post_status'=>'draft','post_title'=>'English event','post_content'=>'<p>Source content</p>','post_excerpt'=>'');
$GLOBALS['meta']['post'][42]=array();
$GLOBALS['options']['et_pll_language_rollout']=array('app'=>array('enabled'=>true,'locales'=>array('en','ta')));
$source=array('title'=>'English event','content'=>'<p>Source content</p>','excerpt'=>'');
check(count(Publish::missing(42,$source))===8,'all eight languages required independently of visible subset');
$all=array();foreach(Translation::locales() as $language=>$label){if('en'!==$language){$all[$language]=array('title'=>'Title '.$language,'content'=>'<p>Content '.$language.'</p>');}}
check(Publish::missing(42,$source,$all)===array(),'complete staged translations satisfy publishing');
$empty=$all;$empty['ta']['content']=' <p>&nbsp;</p> ';
check(Publish::missing(42,$source,$empty)===array('ta'),'blank HTML is not a translation');
check(count(Publish::missing(42,$source+array(),array('ta'=>$all['ta'])))===7,'partial preview does not enable publishing');
$request=new ArrayObject(array('id'=>42,'et_pll_translations'=>null));
$post=(object)array('post_type'=>'event_listing','post_status'=>'publish','post_title'=>'English event','post_content'=>'<p>Source content</p>','post_excerpt'=>'');
check(is_wp_error(Publish::rest($post,$request)),'REST publishing missing translations rejected');
$post->post_status='future';check(is_wp_error(Publish::rest($post,$request)),'REST scheduling missing translations rejected');
$post->post_status='draft';check(Publish::rest($post,$request)===$post,'draft saves remain available');
$post->post_status='publish';$request['et_pll_translations']=$all;
check(Publish::rest($post,$request)===$post,'REST can publish complete unsaved batch atomically');
$request['et_pll_translations']=array('ta'=>array('title'=>array('invalid')));
check(is_wp_error(Publish::rest($post,$request)),'malformed REST translations rejected');
Publish::register();$field=$GLOBALS['rest_fields']['event_listing'];
check(($field['update_callback'])($all,$GLOBALS['posts'][42])===true,'REST saves validated translated batch');
check(Publish::missing(42,$source)===array(),'saved translations survive read-back');
$deletion=$all;$deletion['hi']['title']='';$request['et_pll_translations']=$deletion;
check(is_wp_error(Publish::rest($post,$request)),'published translations cannot be cleared while publishing');
$GLOBALS['options']['et_pll_language_rollout']=array('app'=>array('enabled'=>false),'wordpress'=>array('enabled'=>false));$request['et_pll_translations']=null;
check(Publish::rest($post,$request)===$post,'English-only publishing remains available');
$GLOBALS['options']['et_pll_language_rollout']=array('wordpress'=>array('enabled'=>true));
$GLOBALS['types'][44]='event_listing';$GLOBALS['meta']['post'][44]=array();$_POST=array();
$data=array('post_type'=>'event_listing','post_status'=>'publish','post_title'=>'New source','post_content'=>'Body','post_excerpt'=>'');
check(Publish::classic($data,array('ID'=>44))['post_status']==='draft','classic and non-core writes retain new work as draft');
$GLOBALS['posts'][44]=(object)array('ID'=>44,'post_type'=>'event_listing','post_status'=>'publish','post_title'=>'Old source','post_content'=>'Old body','post_excerpt'=>'');
$rejected=Publish::classic($data,array('ID'=>44));
check($rejected['post_status']==='publish' && $rejected['post_title']==='Old source','rejected edit does not unpublish existing item or change its source');
$GLOBALS['posts'][44]->post_status='future';Publish::scheduled(44);
check($GLOBALS['posts'][44]->post_status==='draft','scheduled incomplete item cannot bypass publish guard');
check(!empty($GLOBALS['meta']['post'][44]['_et_i18n_publish_blocked']),'scheduled block retains missing-language evidence');
echo "Publication checks completed.\n";
