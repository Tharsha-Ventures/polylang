<?php
/** Taxonomy form authorization and save contracts; no network/database. */
function get_taxonomies($args=array(),$output='names'){return $GLOBALS['taxonomy_objects']??array();}
function get_taxonomy($name){return in_array($name,\EldersTalent\Polylang\Translations::taxonomies(),true)?(object)array('cap'=>(object)array('edit_terms'=>'manage_options')):false;}
function add_action($hook,$callback,$priority=10,$args=1){$GLOBALS['hooks'][$hook]=$callback;}
function wp_nonce_field($action,$name){echo '<input name="'.$name.'" value="valid">';}
ob_start();require __DIR__.'/translations.php';ob_end_clean();
use EldersTalent\Polylang\Translations as Options;
use EldersTalent\Polylang\Admin as Form;
use EldersTalent\Polylang\Rest as Preview;
$expected=array('job_listing_region','job_listing_category','job_listing_type','job_listing_salary','job_listing_career_level','job_listing_experience','job_listing_gender','job_listing_industry','job_listing_qualification','job_listing_tag','resume_region','resume_category','resume_skill','resume_experience','resume_age','resume_current_salary','resume_expected_salary','resume_gender','resume_education_level','resume_language','event_listing_category','event_listing_type','report-type','topic-tag','bp_member_type','bp_group_type','course-category','course-tag','product_cat','product_tag','product_brand');
foreach($expected as $taxonomy)check(in_array($taxonomy,Options::taxonomies(),true),'translation coverage: '.$taxonomy);
$GLOBALS['taxonomy_objects']=array((object)array('name'=>'pa_color','object_type'=>array('product')),(object)array('name'=>'pa_private','object_type'=>array('resume')));
check(in_array('pa_color',Options::taxonomies(),true)&&!in_array('pa_private',Options::taxonomies(),true),'only product option attributes extend supported taxonomies');
check(!in_array('product_type',Options::taxonomies(),true)&&!in_array('product_visibility',Options::taxonomies(),true),'internal commerce taxonomies excluded');
$native=Options::term_types(array_combine($expected,$expected));check(!$native,'form options stay single-ID instead of linked term copies');
Form::taxonomy_hooks();foreach(array_merge($expected,array('pa_color')) as $taxonomy){foreach(array($taxonomy.'_add_form_fields',$taxonomy.'_edit_form_fields','created_'.$taxonomy,'edited_'.$taxonomy) as $hook)check(isset($GLOBALS['hooks'][$hook]),'registered form hook: '.$hook);}
$GLOBALS['denied']=array();
check(Preview::can_preview(array('kind'=>'term','id'=>0,'taxonomy'=>'job_listing_region')),'authorized new option can preview before creation');
check(!Preview::can_preview(array('kind'=>'term','id'=>0,'taxonomy'=>'unrelated_private_taxonomy')),'unsupported new option preview rejected');
$GLOBALS['denied']=array('manage_options:0');check(!Preview::can_preview(array('kind'=>'term','id'=>0,'taxonomy'=>'job_listing_region')),'new option preview enforces taxonomy capability');$GLOBALS['denied']=array();
$GLOBALS['terms'][701]=(object)array('term_id'=>701,'taxonomy'=>'job_listing_region');
$GLOBALS['terms'][702]=(object)array('term_id'=>702,'taxonomy'=>'unrelated_private_taxonomy');
check(!Preview::can_preview(array('kind'=>'term','id'=>702)),'unsupported existing option preview rejected');
$_POST=array('et_pll_dirty'=>'1','et_pll_nonce'=>'valid','et_pll_translations'=>wp_slash(json_encode(array('ta'=>array('title'=>'சென்னை','content'=>'தமிழ் விளக்கம்','meta'=>array('provider'=>'runpod'))))));
$GLOBALS['expected_nonce_action']='et_pll_save_term_0';Form::save_new_term(701);
check(Options::read('term',701,'ta')['title']==='சென்னை','created option saves translations on its assigned canonical ID');
$GLOBALS['meta']['term'][701]=array();$GLOBALS['expected_nonce_action']='et_pll_save_term_701';Form::save_new_term(701);
check(Options::read('term',701,'ta')['title']==='','new option save cannot reuse edit-form nonce');
Form::save_term(701);check(Options::read('term',701,'ta')['title']==='சென்னை','existing option saves with ID-specific nonce');
$before=$GLOBALS['meta'];Form::save_term(702);check($GLOBALS['meta']===$before,'unsupported taxonomy is never saved');
$GLOBALS['denied']=array('edit_term:701');Form::save_term(701);check($GLOBALS['meta']===$before,'unauthorized option save rejected');$GLOBALS['denied']=array();unset($GLOBALS['expected_nonce_action']);
ob_start();Form::new_term_editor('job_listing_region');$html=ob_get_clean();
check(strpos($html,'data-id="0"')!==false&&strpos($html,'data-taxonomy="job_listing_region"')!==false&&substr_count($html,'role="tab"')===8,'Add form renders all eight language tabs and taxonomy identity');
ob_start();Form::term_editor($GLOBALS['terms'][701]);$html=ob_get_clean();
check(strpos($html,'data-id="701"')!==false&&strpos($html,'Translate all languages')!==false,'Edit form renders all-language control on existing canonical option');
echo "Form option checks completed.\n";
