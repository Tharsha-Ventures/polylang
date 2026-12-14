<?php
/** Direct provider previews. Copyright 2026 Tharsha Ventures. GPL-3.0-or-later. */
namespace EldersTalent\Polylang;
defined( 'ABSPATH' ) || exit;

final class Providers {
 public static function preview_all($fields,$driver='runpod') {
  if ('runpod' !== self::driver($driver)) { return new \WP_Error('et_batch_provider','All-language batching requires RunPod.',array('status'=>400)); }
  require_once __DIR__.'/batch.php';
  return Batch::preview($fields);
 }
 private static $deadline;
 public static function driver($driver) {
  $driver='default' === $driver ? Translations::env('TRANSLATION_DRIVER','runpod') : $driver;
  return in_array($driver,array('aws','sarvam','runpod'),true) ? $driver : '';
 }
 /** Preserve markup, Gutenberg comments, shortcodes, placeholders, URLs and whitespace. */
 public static function fragments($text) {
  $pattern='~(<[^>]*>|\[[^\]\r\n]+\]|\{\{.*?\}\}|\{[\w.:-]+\}|:[a-zA-Z_]\w*|%(?:\d+\$)?[-+0-9.]*[a-zA-Z%]|https?://[^\s<>]+|&(?:\#\d+|\#x[\da-fA-F]+|\w+);)~u';
  $tokens=preg_split($pattern,$text,-1,PREG_SPLIT_DELIM_CAPTURE);
  $out=array();
  foreach ($tokens as $i=>$token) {
   if ('' === $token) { continue; }
   if ($i % 2 || !preg_match('/\p{L}/u',$token)) { $out[]=array($token,false); continue; }
   // Keep exact whitespace around model input. At most 600 Unicode characters per segment.
   preg_match_all('/\s+|\S+/u',$token,$words);
   $chunk='';
   foreach ($words[0] as $word) {
    if (mb_strlen($chunk.$word)>600 && '' !== $chunk) { self::fragment($out,$chunk); $chunk=''; }
    while (mb_strlen($word)>600) { self::fragment($out,mb_substr($word,0,600)); $word=mb_substr($word,600); }
    $chunk.=$word;
   }
   self::fragment($out,$chunk);
  }
  return $out;
 }
 private static function fragment(&$out,$text) {
  if ('' === $text) { return; }
  preg_match('/^(\s*)(.*?)(\s*)$/us',$text,$m);
  if ('' !== $m[1]) { $out[]=array($m[1],false); }
  if ('' !== $m[2]) { $out[]=array($m[2],(bool) preg_match('/\p{L}/u',$m[2])); }
  if ('' !== $m[3]) { $out[]=array($m[3],false); }
 }
 public static function preview($fields,$target,$driver) {
  self::$deadline=microtime(true)+12;
  $out=array();
  foreach ($fields as $field=>$text) {
   $translated='';
   foreach (self::fragments($text) as $part) {
    if (!$part[1]) { $translated.=$part[0]; continue; }
    $value=self::segment($part[0],$target,$driver);
    if (is_wp_error($value)) { return $value; }
    if (null === $value) { return array('status'=>'pending','retry_after'=>5); }
    // Models receive text only; never accept generated markup or shortcodes.
    $translated.=htmlspecialchars($value,ENT_NOQUOTES|ENT_SUBSTITUTE,'UTF-8');
   }
   $out[$field]='title' === $field ? sanitize_text_field(html_entity_decode($translated,ENT_QUOTES,'UTF-8')) : wp_kses_post($translated);
  }
  return array('status'=>'completed','fields'=>$out,'provider'=>$driver);
 }
 private static function segment($text,$target,$driver) {
  $identity=array(get_current_user_id(),$driver,$target,$text,Translations::env('RUNPOD_ENDPOINT_ID'),Translations::env('RUNPOD_MODEL_REVISION'),Translations::env('SARVAM_TRANSLATE_MODEL','sarvam-translate:v1'));
  $key='et_pll_'.hash_hmac('sha256',wp_json_encode($identity),wp_salt('auth'));
  $state=get_transient($key);
  if (is_array($state) && isset($state['text'])) { return $state['text']; }
  if (is_array($state) && isset($state['limit'])) { return self::smaller($text,$target,$driver); }
  if (microtime(true)>=self::$deadline) { return null; }
  $lock=$key.'_lock'; $expires=get_option($lock);
  if ($expires && $expires < time()) { delete_option($lock); }
  if (!add_option($lock,time()+60,'',false)) { return null; }
  try {
   $state=get_transient($key);
   if (is_array($state) && isset($state['text'])) { return $state['text']; }
   if ('runpod' === $driver) {
    $result=self::runpod($text,$target,$key,$state);
    return is_wp_error($result) && 'et_token_limit' === $result->get_error_code() ? self::smaller($text,$target,$driver) : $result;
   }
   $result='sarvam' === $driver ? self::sarvam($text,$target) : self::aws($text,$target);
   if (!is_wp_error($result)) { set_transient($key,array('text'=>$result),HOUR_IN_SECONDS); }
   return $result;
  } finally { delete_option($lock); }
 }
 private static function smaller($text,$target,$driver) {
  $length=mb_strlen($text);
  if ($length<80) { return new \WP_Error('et_token_limit','RunPod rejected a short segment. Use another provider or revise this text.',array('status'=>422)); }
  $cut=(int)floor($length/2);
  // Prefer a word boundary, but guarantee progress for scripts without spaces.
  $space=mb_strrpos(mb_substr($text,0,$cut),' ');
  if (false !== $space && $space>0) { $cut=$space; }
  $left=self::segment(mb_substr($text,0,$cut),$target,$driver);
  if (null === $left || is_wp_error($left)) { return $left; }
  $right_text=mb_substr($text,$cut); preg_match('/^(\s*)(.*)$/us',$right_text,$parts);
  $right=self::segment($parts[2],$target,$driver);
  return null === $right || is_wp_error($right) ? $right : $left.$parts[1].$right;
 }
 private static function request($url,$body,$headers,$method='POST') {
  $args=array('method'=>$method,'timeout'=>8,'redirection'=>0,'headers'=>$headers,'limit_response_size'=>1000000);
  if (null !== $body) { $args['body']=is_string($body) ? $body : wp_json_encode($body); }
  $response=wp_remote_request($url,$args);
  if (is_wp_error($response)) { return new \WP_Error('et_provider_connection','Translation provider could not be reached. Retry to resume.',array('status'=>502)); }
  $code=wp_remote_retrieve_response_code($response);
  if ($code<200 || $code>=300) { return new \WP_Error('et_provider_http','Translation provider returned HTTP '.$code.'.',array('status'=>502)); }
  $data=json_decode(wp_remote_retrieve_body($response),true);
  return is_array($data) ? $data : new \WP_Error('et_provider_output','Translation provider returned invalid JSON.',array('status'=>502));
 }
 private static function sarvam($text,$target) {
  $key=Translations::env('SARVAM_API_KEY');
  if (!$key) { return self::configuration('SARVAM_API_KEY'); }
  $data=self::request('https://api.sarvam.ai/translate',array('input'=>$text,'source_language_code'=>'en-IN','target_language_code'=>$target.'-IN','model'=>Translations::env('SARVAM_TRANSLATE_MODEL','sarvam-translate:v1')),array('Content-Type'=>'application/json','api-subscription-key'=>$key));
  return self::value($data,'translated_text');
 }
 /** SigV4 keeps the fork independent of a Bedrock-level AWS SDK. */
 private static function aws($text,$target) {
  $access=Translations::env('AWS_TRANSLATE_ACCESS_KEY_ID'); $secret=Translations::env('AWS_TRANSLATE_SECRET_ACCESS_KEY'); $region=Translations::env('AWS_TRANSLATE_REGION','ap-south-1');
  if (!$access || !$secret || !preg_match('/^[a-z0-9-]+$/',$region)) { return self::configuration('AWS_TRANSLATE_ACCESS_KEY_ID / AWS_TRANSLATE_SECRET_ACCESS_KEY / AWS_TRANSLATE_REGION'); }
  $host='translate.'.$region.'.amazonaws.com'; $date=gmdate('Ymd'); $stamp=gmdate('Ymd\THis\Z');
  $body=wp_json_encode(array('Text'=>$text,'SourceLanguageCode'=>'en','TargetLanguageCode'=>$target));
  $headers=array('content-type'=>'application/x-amz-json-1.1','host'=>$host,'x-amz-date'=>$stamp,'x-amz-target'=>'AWSShineFrontendService_20170701.TranslateText');
  $session=Translations::env('AWS_TRANSLATE_SESSION_TOKEN'); if ($session) { $headers['x-amz-security-token']=$session; }
  ksort($headers); $canonical=''; foreach ($headers as $name=>$value) { $canonical.=$name.':'.trim($value)."\n"; }
  $signed=implode(';',array_keys($headers)); $scope=$date.'/'.$region.'/translate/aws4_request';
  $request="POST\n/\n\n".$canonical."\n".$signed."\n".hash('sha256',$body);
  $to_sign="AWS4-HMAC-SHA256\n".$stamp."\n".$scope."\n".hash('sha256',$request);
  $signing=hash_hmac('sha256',$date,'AWS4'.$secret,true);
  foreach (array($region,'translate','aws4_request') as $part) { $signing=hash_hmac('sha256',$part,$signing,true); }
  $headers['Authorization']='AWS4-HMAC-SHA256 Credential='.$access.'/'.$scope.', SignedHeaders='.$signed.', Signature='.hash_hmac('sha256',$to_sign,$signing);
  return self::value(self::request('https://'.$host.'/',$body,$headers),'TranslatedText');
 }
 private static function runpod($text,$target,$key,$state) {
  $api=Translations::env('RUNPOD_API_KEY'); $endpoint=Translations::env('RUNPOD_ENDPOINT_ID');
  if (!$api || !preg_match('/^[a-zA-Z0-9_-]+$/',$endpoint)) { return self::configuration('RUNPOD_API_KEY / RUNPOD_ENDPOINT_ID'); }
  if (isset($state['unknown'])) { return new \WP_Error('et_submission_unknown','RunPod submission outcome is unknown. Reconcile the job before retrying this text; automatic resubmission is blocked for 30 minutes.',array('status'=>409)); }
  $headers=array('Content-Type'=>'application/json','Authorization'=>'Bearer '.$api); $base='https://api.runpod.ai/v2/'.$endpoint;
  $map=array('hi'=>'hin_Deva','ta'=>'tam_Taml','te'=>'tel_Telu','kn'=>'kan_Knda','mr'=>'mar_Deva','bn'=>'ben_Beng','ml'=>'mal_Mlym','gu'=>'guj_Gujr');
  if (!isset($state['id'])) {
   set_transient($key,array('unknown'=>true),30*MINUTE_IN_SECONDS);
   $data=self::request($base.'/run',array('input'=>array('texts'=>array($text),'target_languages'=>array($map[$target]))),$headers);
   if (is_wp_error($data)) { return $data; }
   if (empty($data['id']) || !is_string($data['id']) || !preg_match('/^[a-zA-Z0-9_-]+$/',$data['id'])) { return new \WP_Error('et_runpod_id','RunPod returned no valid job ID; submission requires reconciliation.',array('status'=>502)); }
   $state=array('id'=>$data['id']); set_transient($key,$state,DAY_IN_SECONDS);
  } else { $data=self::request($base.'/status/'.$state['id'],null,$headers,'GET'); }
  if (is_wp_error($data)) { return $data; }
  $status=$data['status'] ?? '';
  if (in_array($status,array('IN_QUEUE','IN_PROGRESS'),true)) { return null; }
  if ('COMPLETED' !== $status) { return new \WP_Error('et_runpod_failed','RunPod job did not complete successfully.',array('status'=>502)); }
  $output=$data['output'] ?? array();
  if (in_array($output['code'] ?? '',array('INPUT_TOKEN_LIMIT','OUTPUT_TOKEN_LIMIT'),true)) {
   set_transient($key,array('limit'=>true),DAY_IN_SECONDS);
   return new \WP_Error('et_token_limit','RunPod token limit; retrying smaller segments.',array('status'=>422));
  }
  $value=$output['translations'][$map[$target]][0] ?? null;
  if ('success' !== ($output['status'] ?? '') || !is_string($value) || '' === trim($value)) { return new \WP_Error('et_runpod_output','RunPod returned invalid translation output.',array('status'=>502)); }
  set_transient($key,array('text'=>$value),DAY_IN_SECONDS); return $value;
 }
 private static function value($data,$field) {
  if (is_wp_error($data)) { return $data; }
  return isset($data[$field]) && is_string($data[$field]) && '' !== trim($data[$field]) ? $data[$field] : new \WP_Error('et_provider_output','Provider returned an empty translation.',array('status'=>502));
 }
 private static function configuration($name) { return new \WP_Error('et_provider_configuration','Configure '.$name.' on the server first.',array('status'=>503)); }
}
