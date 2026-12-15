<?php
/** All-language RunPod batches; preserves the shared endpoint contract. GPL-3.0-or-later. */
namespace EldersTalent\Polylang;
defined('ABSPATH') || exit;

final class Batch {
 private static $deadline;
 private static $pending_status;
 private static $map=array('hi'=>'hin_Deva','ta'=>'tam_Taml','te'=>'tel_Telu','kn'=>'kan_Knda','mr'=>'mar_Deva','bn'=>'ben_Beng','ml'=>'mal_Mlym','gu'=>'guj_Gujr');

 public static function preview($fields) {
  self::$deadline=microtime(true)+12;
  self::$pending_status=null;
  $fragments=array(); $texts=array();
  foreach ($fields as $field=>$text) {
   $fragments[$field]=Providers::fragments($text);
   foreach ($fragments[$field] as $index=>$part) { if ($part[1]) { $texts[$field.':'.$index]=$part[0]; } }
  }
  $translated=array_fill_keys(array_keys(self::$map),array());
  foreach (array_chunk($texts,32,true) as $chunk) {
   $result=self::translate(array_values($chunk),array_values(self::$map));
   if (is_wp_error($result)) { return $result; }
   if (null === $result) { return array('status'=>'pending','retry_after'=>5,'message'=>'IN_QUEUE' === self::$pending_status ? 'Translation queued at RunPod; waiting for a worker. The same job will resume.' : 'Translation pending; resuming the same job…'); }
   foreach (self::$map as $language=>$code) {
    foreach (array_keys($chunk) as $position=>$key) { $translated[$language][$key]=$result[$code][$position]; }
   }
  }
  $out=array();
  foreach (self::$map as $language=>$code) {
   foreach ($fragments as $field=>$parts) {
    $value='';
    foreach ($parts as $index=>$part) { $value.=$part[1] ? htmlspecialchars($translated[$language][$field.':'.$index],ENT_NOQUOTES|ENT_SUBSTITUTE,'UTF-8') : $part[0]; }
    $out[$language][$field]='title' === $field ? sanitize_text_field(html_entity_decode($value,ENT_QUOTES,'UTF-8')) : wp_kses_post($value);
   }
  }
  return array('status'=>'completed','translations'=>$out,'provider'=>'runpod');
 }
 private static function translate($texts,$languages) {
  $result=self::job($texts,$languages);
  if (!is_wp_error($result) || 'et_token_limit' !== $result->get_error_code()) { return $result; }
  // Split only a confirmed model limit. Pending and ambiguous jobs keep their identity.
  if (count($texts)>1) {
   $out=array_fill_keys($languages,array());
   foreach (array_chunk($texts,(int)ceil(count($texts)/2)) as $chunk) {
    $part=self::translate($chunk,$languages);
    if (null === $part || is_wp_error($part)) { return $part; }
    foreach ($languages as $language) { $out[$language]=array_merge($out[$language],$part[$language]); }
   }
   return $out;
  }
  if (count($languages)>1) {
   $out=array();
   foreach (array_chunk($languages,(int)ceil(count($languages)/2)) as $chunk) {
    $part=self::translate($texts,$chunk);
    if (null === $part || is_wp_error($part)) { return $part; }
    $out+=$part;
   }
   return $out;
  }
  $text=$texts[0]; $length=mb_strlen($text);
  if ($length<80) { return $result; }
  $cut=(int)floor($length/2); $space=mb_strrpos(mb_substr($text,0,$cut),' ');
  if (false !== $space && $space>0) { $cut=$space; }
  $left=self::translate(array(mb_substr($text,0,$cut)),$languages);
  if (null === $left || is_wp_error($left)) { return $left; }
  preg_match('/^(\s*)(.*)$/us',mb_substr($text,$cut),$right);
  $part=self::translate(array($right[2]),$languages);
  if (null === $part || is_wp_error($part)) { return $part; }
  return array($languages[0]=>array($left[$languages[0]][0].$right[1].$part[$languages[0]][0]));
 }
 private static function crypt_key() { return hash('sha256',wp_salt('auth'),true); }
 private static function job($texts,$languages) {
  sort($languages);
  $endpoint=Translations::env('RUNPOD_ENDPOINT_ID'); $api=Translations::env('RUNPOD_API_KEY');
  if (!$api || !preg_match('/^[a-zA-Z0-9_-]+$/D',$endpoint)) { return new \WP_Error('et_provider_configuration','Configure RunPod on the server.',array('status'=>503)); }
  $key='et_pll_batch_'.hash_hmac('sha256',wp_json_encode(array('v1',get_current_user_id(),$endpoint,Translations::env('RUNPOD_MODEL_REVISION'),$texts,$languages)),wp_salt('auth'));
  if (microtime(true)>=self::$deadline) { return null; }
  $lock=$key.'_lock'; $expires=get_option($lock);
  if ($expires && $expires<time()) { delete_option($lock); }
  if (!add_option($lock,time()+60,'',false)) { return null; }
  try {
   $state=get_transient($key);
   if (isset($state['result'])) {
    $cached=$state['result'];
    $json=openssl_decrypt(base64_decode($cached['data']), 'aes-256-gcm',self::crypt_key(),OPENSSL_RAW_DATA,base64_decode($cached['iv']),base64_decode($cached['tag']));
    $result=false === $json ? null : json_decode($json,true);
    return is_array($result) ? $result : new \WP_Error('et_batch_cache','Translation cache could not be read.',array('status'=>502));
   }
   if (isset($state['limit'])) { return new \WP_Error('et_token_limit','RunPod token limit.',array('status'=>422)); }
   if (isset($state['unknown'])) { return new \WP_Error('et_submission_unknown','RunPod submission outcome is unknown. Reconcile before retrying; automatic resubmission is blocked.',array('status'=>409)); }
   if (isset($state['failed'])) { return new \WP_Error('et_runpod_failed','RunPod batch failed. Review the failed job before retrying.',array('status'=>502)); }
   $base='https://api.runpod.ai/v2/'.$endpoint;
   $headers=array('Content-Type'=>'application/json','Authorization'=>'Bearer '.$api);
   if (!isset($state['id'])) {
    $submitted=self::submit($base,$texts,$languages,$headers,$key);
    if (is_wp_error($submitted)) { return $submitted; }
    $job=$submitted['job']; $state=$submitted['state'];
   } else { $job=self::request($base.'/status/'.$state['id'],null,$headers); }
   if (is_wp_error($job) && 'et_runpod_missing' === $job->get_error_code()) {
    // Old results can outlive RunPod's retention in our cache. Never infer expiry
    // from a connection error, a missing endpoint, or a newly submitted job.
    $created=$state['submitted_at'] ?? ((int)get_option('_transient_timeout_'.$key)-DAY_IN_SECONDS);
    if ($created<=0 || time()-$created<30*MINUTE_IN_SECONDS) { return $job; }
    $health=self::request($base.'/health',null,$headers);
    if (is_wp_error($health)) { return $job; }
    $confirmed=self::request($base.'/status/'.$state['id'],null,$headers);
    if (is_wp_error($confirmed) && 'et_runpod_missing' === $confirmed->get_error_code()) {
     $submitted=self::submit($base,$texts,$languages,$headers,$key,$state['id']);
     if (is_wp_error($submitted)) { return $submitted; }
     $job=$submitted['job']; $state=$submitted['state'];
    } else { $job=$confirmed; }
   }
   if (is_wp_error($job)) { return $job; }
   $status=$job['status'] ?? '';
   if (in_array($status,array('IN_QUEUE','IN_PROGRESS'),true)) { self::$pending_status=$status; return null; }
   if ('COMPLETED' !== $status) {
    if (in_array($status,array('FAILED','CANCELLED','TIMED_OUT'),true)) { set_transient($key,$state+array('failed'=>true),DAY_IN_SECONDS); }
    return new \WP_Error('et_runpod_failed','RunPod batch did not complete successfully.',array('status'=>502));
   }
   $output=$job['output'] ?? array();
   if (is_array($output) && in_array($output['code'] ?? '',array('INPUT_TOKEN_LIMIT','OUTPUT_TOKEN_LIMIT'),true)) {
    set_transient($key,$state+array('limit'=>true),DAY_IN_SECONDS);
    return new \WP_Error('et_token_limit','RunPod token limit.',array('status'=>422));
   }
   $result=is_array($output) ? ($output['translations'] ?? null) : null;
   if (!is_array($output) || 'success' !== ($output['status'] ?? '') || !is_array($result)) { return self::invalid(); }
   foreach ($languages as $language) {
    if (!isset($result[$language]) || !is_array($result[$language]) || array_keys($result[$language])!==array_keys($texts)) { return self::invalid(); }
    foreach ($result[$language] as $value) { if (!is_string($value) || '' === trim($value)) { return self::invalid(); } }
   }
   $iv=random_bytes(12); $tag='';
   $encrypted=openssl_encrypt(wp_json_encode($result),'aes-256-gcm',self::crypt_key(),OPENSSL_RAW_DATA,$iv,$tag);
   if (false === $encrypted) { return new \WP_Error('et_batch_cache','Translation cache could not be secured.',array('status'=>502)); }
   set_transient($key,array('result'=>array('data'=>base64_encode($encrypted),'iv'=>base64_encode($iv),'tag'=>base64_encode($tag))),DAY_IN_SECONDS);
   return $result;
  } finally { delete_option($lock); }
 }
 private static function submit($base,$texts,$languages,$headers,$key,$previous=null) {
  if (microtime(true)+1>=self::$deadline) { return new \WP_Error('et_batch_budget','Translation request budget elapsed. Retry the same payload to resume.',array('status'=>503)); }
  $trace=$previous ? array('previous_id'=>$previous) : array();
  set_transient($key,array('unknown'=>true)+$trace,30*MINUTE_IN_SECONDS);
  $job=self::request($base.'/run',array('input'=>array('texts'=>$texts,'target_languages'=>$languages)),$headers);
  if (is_wp_error($job)) { return $job; }
  if (!is_string($job['id'] ?? null) || !preg_match('/^[a-zA-Z0-9_-]+$/D',$job['id'])) { return new \WP_Error('et_runpod_id','RunPod returned no valid job ID; reconciliation is required.',array('status'=>502)); }
  $state=array('id'=>$job['id'],'submitted_at'=>time())+$trace;
  set_transient($key,$state,DAY_IN_SECONDS);
  return array('job'=>$job,'state'=>$state);
 }
 private static function invalid() { return new \WP_Error('et_runpod_output','RunPod returned incomplete or invalid batch output.',array('status'=>502)); }
 private static function request($url,$body,$headers) {
  $remaining=(int)floor(self::$deadline-microtime(true));
  if ($remaining<1) { return new \WP_Error('et_batch_budget','Translation request budget elapsed. Retry the same payload to resume.',array('status'=>503)); }
  $args=array('method'=>null === $body ? 'GET' : 'POST','timeout'=>min(8,$remaining),'redirection'=>0,'headers'=>$headers,'limit_response_size'=>1000000);
  if (null !== $body) { $args['body']=wp_json_encode($body); }
  $response=wp_remote_request($url,$args);
  if (is_wp_error($response)) { return new \WP_Error('et_provider_connection','Translation provider could not be reached. Retry to resume.',array('status'=>502)); }
  $status=wp_remote_retrieve_response_code($response);
  if (404 === (int)$status && null === $body && false !== strpos($url,'/status/')) { return new \WP_Error('et_runpod_missing','The saved translation job is no longer available. Retry to check recovery; existing translations are kept.',array('status'=>502)); }
  if ($status<200 || $status>=300) { return new \WP_Error('et_provider_http','Translation provider returned HTTP '.$status.'.',array('status'=>502)); }
  $data=json_decode(wp_remote_retrieve_body($response),true);
  return is_array($data) ? $data : self::invalid();
 }
}
