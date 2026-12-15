<?php
/** Deterministic transport tests; no credentials, network or content writes. */
ob_start();require __DIR__.'/translations.php';ob_end_clean();
use EldersTalent\Polylang\Providers as Provider;
use EldersTalent\Polylang\Rest as PreviewRest;
$GLOBALS['http']=array();$GLOBALS['transients']=array();$GLOBALS['options']=array();
$_ENV['RUNPOD_API_KEY']='test-key';$_ENV['RUNPOD_ENDPOINT_ID']='test-endpoint';
function batch_output($input) {
 $out=array();foreach($input['target_languages'] as $lang) { $out[$lang]=array_map(function($text)use($lang){return $lang.' '.$text;},$input['texts']); }
 return array('status'=>'success','translations'=>$out);
}
$submitted=array();
$GLOBALS['transport']=function($url,$args)use(&$submitted){
 if (substr($url,-4)==='/run') { $input=json_decode($args['body'],true)['input'];$submitted['batch-job']=$input;return array('code'=>200,'data'=>array('id'=>'batch-job','status'=>'IN_QUEUE')); }
 return array('code'=>200,'data'=>array('status'=>'COMPLETED','output'=>batch_output($submitted['batch-job'])));
};
$source=array('title'=>'Batch title','content'=>'<p>Hello <strong>world</strong> {{name}} [course id="4"] https://example.com</p>');
$before=$GLOBALS['meta'];$request=array('locale'=>'all','driver'=>'runpod','fields'=>$source);
$pending=PreviewRest::preview($request);
check($pending->status===202,'all-language REST returns resumable HTTP 202');
$input=json_decode($GLOBALS['http'][0][1]['body'],true)['input'];
check(count($input['target_languages'])===8 && count($input['texts'])===3,'one job contains all eight languages and text fragments across fields');
check(!preg_match('/[<>\[\]{}]|https?:/',implode('',$input['texts'])),'markup placeholders shortcodes and URLs stay outside inference');
$done=PreviewRest::preview($request);$data=$done->get_data();
check($done->status===200 && count($data['translations'])===8,'one completed response returns all eight languages');
check(count($GLOBALS['http'])===2 && strpos($GLOBALS['http'][1][0],'/status/batch-job')!==false,'pending request resumes same job without duplicate submission');
check(strpos($data['translations']['ta']['content'],'<strong>tam_Taml world</strong> {{name}} [course id="4"] https://example.com')!==false,'batch reconstruction preserves original protected syntax');
check($GLOBALS['meta']===$before,'batch preview never writes post metadata');
Provider::preview_all($source);check(count($GLOBALS['http'])===2,'completed batch reused without network calls');
$cached=wp_json_encode($GLOBALS['transients']);check(strpos($cached,'tam_Taml world')===false && strpos($cached,'Batch title')===false,'completed translation cache is encrypted');
check(is_wp_error(PreviewRest::preview(array('locale'=>'all','driver'=>'sarvam','fields'=>$source))),'batch rejects unsupported provider without changing legacy preview path');
check(is_wp_error(PreviewRest::preview(array('locale'=>'all','driver'=>'runpod','fields'=>array('content'=>str_repeat('x',100001))))),'batch retains request size limit');
$GLOBALS['transients']=array();$GLOBALS['http']=array();
$GLOBALS['transport']=function(){return new WP_Error('timeout','timeout');};
Provider::preview_all(array('title'=>'Ambiguous batch'));$r=Provider::preview_all(array('title'=>'Ambiguous batch'));
check(is_wp_error($r) && $r->get_error_code()==='et_submission_unknown' && count($GLOBALS['http'])===1,'ambiguous submission is not automatically repeated or split');
$GLOBALS['transients']=array();$GLOBALS['http']=array();
$GLOBALS['transport']=function($url,$args){$input=json_decode($args['body'],true)['input'];$out=batch_output($input);array_pop($out['translations']['tam_Taml']);return array('code'=>200,'data'=>array('id'=>'partial','status'=>'COMPLETED','output'=>$out));};
$r=Provider::preview_all(array('title'=>'Partial output'));
check(is_wp_error($r) && $r->get_error_code()==='et_runpod_output','missing translated value rejects entire response');
$GLOBALS['transients']=array();$GLOBALS['http']=array();
$GLOBALS['transport']=function($url,$args){$input=json_decode($args['body'],true)['input'];return array('code'=>200,'data'=>array('id'=>'limits','status'=>'COMPLETED','output'=>count($input['target_languages'])>2?array('status'=>'error','code'=>'OUTPUT_TOKEN_LIMIT'):batch_output($input)));};
$r=Provider::preview_all(array('title'=>'Language output limit'));
check(!is_wp_error($r) && count($r['translations'])===8 && count($GLOBALS['http'])===7,'confirmed output limit splits language batches and assembles all eight results');
$GLOBALS['transients']=array();$GLOBALS['http']=array();
$GLOBALS['transport']=function($url,$args){$input=json_decode($args['body'],true)['input'];return array('code'=>200,'data'=>array('id'=>'chunks','status'=>'COMPLETED','output'=>batch_output($input)));};
$r=Provider::preview_all(array('content'=>str_repeat('<p>Fragment text.</p>',35)));
check(count($GLOBALS['http'])===2 && count($r['translations'])===8,'large source uses bounded batches of at most 32 fragments');
foreach($GLOBALS['http'] as $call){$input=json_decode($call[1]['body'],true)['input'];check(count($input['texts'])<=32 && count($input['target_languages'])===8,'every normal source batch includes all eight targets');}
$GLOBALS['transients']=array();$GLOBALS['http']=array();
$GLOBALS['transport']=function($url,$args){return array('code'=>200,'data'=>array('id'=>'failed-job','status'=>'FAILED'));};
Provider::preview_all(array('title'=>'Failed batch'));Provider::preview_all(array('title'=>'Failed batch'));
check(count($GLOBALS['http'])===1,'terminal failure is retained for review rather than resubmitted');
function seed_old_batch($text,$state,$age=3600) {
 $languages=array('hin_Deva','tam_Taml','tel_Telu','kan_Knda','mar_Deva','ben_Beng','mal_Mlym','guj_Gujr');sort($languages);
 $key='et_pll_batch_'.hash_hmac('sha256',wp_json_encode(array('v1',7,'test-endpoint',\EldersTalent\Polylang\Translations::env('RUNPOD_MODEL_REVISION'),array($text),$languages)),wp_salt('auth'));
 $GLOBALS['transients']=array($key=>$state);$GLOBALS['options']['_transient_timeout_'.$key]=time()+DAY_IN_SECONDS-$age;$GLOBALS['http']=array();return $key;
}
$key=seed_old_batch('Expired batch',array('id'=>'old-job'));
$freshInput=null;
$GLOBALS['transport']=function($url,$args)use(&$freshInput){
 if(strpos($url,'/status/old-job')!==false)return array('code'=>404,'data'=>array('status'=>404));
 if(str_ends_with($url,'/health'))return array('code'=>200,'data'=>array('workers'=>array()));
 if(str_ends_with($url,'/run')){$freshInput=json_decode($args['body'],true)['input'];return array('code'=>200,'data'=>array('id'=>'replacement-job','status'=>'IN_QUEUE'));}
 return array('code'=>200,'data'=>array('status'=>'COMPLETED','output'=>batch_output($freshInput)));
};
$r=Provider::preview_all(array('title'=>'Expired batch'));
check($r['status']==='pending'&&count($GLOBALS['http'])===4&&count($freshInput['target_languages'])===8,'confirmed old job 404 plus healthy endpoint starts one all-eight replacement');
check($GLOBALS['transients'][$key]['previous_id']==='old-job'&&isset($GLOBALS['transients'][$key]['submitted_at']),'replacement retains prior identity and submission time');
$r=Provider::preview_all(array('title'=>'Expired batch'));
check($r['status']==='completed'&&count($r['translations'])===8&&count($GLOBALS['http'])===5,'replacement resumes by polling and returns all eight translations');
seed_old_batch('Young missing batch',array('id'=>'new-job','submitted_at'=>time()));
$GLOBALS['transport']=function(){return array('code'=>404,'data'=>array());};
$r=Provider::preview_all(array('title'=>'Young missing batch'));
check(is_wp_error($r)&&$r->get_error_code()==='et_runpod_missing'&&count($GLOBALS['http'])===1,'fresh job 404 never triggers replacement');
seed_old_batch('Missing endpoint',array('id'=>'old-job','submitted_at'=>time()-3600));
$r=Provider::preview_all(array('title'=>'Missing endpoint'));
check(is_wp_error($r)&&count($GLOBALS['http'])===2,'endpoint health 404 never triggers paid resubmission');
seed_old_batch('Temporary status 404',array('id'=>'old-job','submitted_at'=>time()-3600));$polls=0;
$GLOBALS['transport']=function($url)use(&$polls){if(str_ends_with($url,'/health'))return array('code'=>200,'data'=>array());return ++$polls===1?array('code'=>404,'data'=>array()):array('code'=>200,'data'=>array('status'=>'IN_PROGRESS'));};
$r=Provider::preview_all(array('title'=>'Temporary status 404'));
check($r['status']==='pending'&&count($GLOBALS['http'])===3,'reappearing job is resumed instead of replaced');
seed_old_batch('Uncertain replacement',array('id'=>'old-job','submitted_at'=>time()-3600));
$GLOBALS['transport']=function($url){if(str_ends_with($url,'/health'))return array('code'=>200,'data'=>array());if(str_ends_with($url,'/run'))return new WP_Error('timeout','timeout');return array('code'=>404,'data'=>array());};
Provider::preview_all(array('title'=>'Uncertain replacement'));$count=count($GLOBALS['http']);$r=Provider::preview_all(array('title'=>'Uncertain replacement'));
check(is_wp_error($r)&&$r->get_error_code()==='et_submission_unknown'&&count($GLOBALS['http'])===$count,'ambiguous replacement remains blocked from automatic retries');
echo "Batch transport checks completed.\n";
