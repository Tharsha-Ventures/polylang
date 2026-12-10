<?php
/** Regression checks for public URLs bypassing language availability. */
namespace EldersTalent\Polylang {
 final class Translations {
  public static function locales() { return array('en'=>array(), 'hi'=>array(), 'ta'=>array()); }
 }
}
namespace {
 define('ABSPATH', __DIR__ . '/');
 class RolloutRedirect extends \RuntimeException { public $url; public $status; }
 function get_option($key, $fallback = null) { return $GLOBALS['policy']; }
 function is_admin() { return $GLOBALS['admin']; }
 function wp_doing_ajax() { return false; }
 function is_preview() { return $GLOBALS['preview']; }
 function current_user_can($cap) { return $GLOBALS['editor']; }
 function pll_current_language($field) { return $GLOBALS['current']; }
 function PLL() { return (object)array('model'=>new class { public function get_language($code) { return (object)array('slug'=>$code); } }); }
 function is_singular() { return $GLOBALS['kind'] === 'post'; }
 function is_category() { return false; }
 function is_tag() { return false; }
 function is_tax() { return $GLOBALS['kind'] === 'term'; }
 function get_queried_object_id() { return 5; }
 function pll_get_post_language($id, $field) { return $GLOBALS['entity_language'] ?? 'hi'; }
 function pll_get_term_language($id, $field) { return $GLOBALS['entity_language'] ?? 'hi'; }
 function pll_home_url($lang) { return '/english/'; }
 function pll_get_post($id, $lang) { return $GLOBALS['translation']; }
 function pll_get_term($id, $lang) { return $GLOBALS['translation']; }
 function get_permalink($id) { return '/english/page/' . $id; }
 function get_term_link($id) { return '/english/category/' . $id; }
 function is_wp_error($value) { return false; }
 function nocache_headers() { $GLOBALS['no_cache'] = true; }
 function wp_safe_redirect($url, $status, $by) {
  $error = new RolloutRedirect(); $error->url = $url; $error->status = $status; throw $error;
 }
 require __DIR__ . '/../src/elderstalent/rollout.php';
 function reset_rollout() {
  $GLOBALS['policy'] = array('wordpress'=>array('enabled'=>true, 'locales'=>array('en','ta')));
  $GLOBALS['admin'] = $GLOBALS['preview'] = $GLOBALS['editor'] = $GLOBALS['no_cache'] = false;
  $GLOBALS['current'] = 'en'; $GLOBALS['kind'] = 'post'; $GLOBALS['translation'] = 4;
  unset($GLOBALS['entity_language']);
  $_SERVER['REQUEST_METHOD'] = 'GET';
  $hidden = new \ReflectionProperty(\EldersTalent\Polylang\Rollout::class, 'hidden_language');
  $hidden->setAccessible(true); $hidden->setValue(null, null);
 }
 function verify_redirect($label, $expected) {
  $actual = null;
  try { \EldersTalent\Polylang\Rollout::redirect_hidden_language(); }
  catch (RolloutRedirect $redirect) {
   if ($redirect->status !== 302 || !$GLOBALS['no_cache']) { throw new \RuntimeException('Redirect must be temporary and uncached'); }
   $actual = $redirect->url;
  }
  if ($actual !== $expected) { throw new \RuntimeException($label . ': unexpected destination'); }
  echo 'PASS ' . $label . PHP_EOL;
 }
 reset_rollout(); verify_redirect('Hidden linked page redirects even after current language falls back to English', '/english/page/4');
 reset_rollout(); $GLOBALS['kind']='term'; verify_redirect('Hidden taxonomy redirects to its English term', '/english/category/4');
 reset_rollout(); $GLOBALS['translation']=false; verify_redirect('Missing English translation falls back to English home', '/english/');
 reset_rollout(); $GLOBALS['policy']['wordpress']['locales'][]='hi'; verify_redirect('Re-enabled language retains access to the original page', null);
 reset_rollout(); $GLOBALS['policy']['wordpress']=array('enabled'=>false,'locales'=>array('en','hi')); verify_redirect('Master disable enforces English despite saved selections', '/english/page/4');
 reset_rollout(); $_SERVER['REQUEST_METHOD']='HEAD'; verify_redirect('HEAD requests use the same fallback', '/english/page/4');
 reset_rollout(); $_SERVER['REQUEST_METHOD']='POST'; verify_redirect('Form submissions are not redirected', null);
 reset_rollout(); $GLOBALS['admin']=true; verify_redirect('Admin editing remains available', null);
 reset_rollout(); $GLOBALS['preview']=$GLOBALS['editor']=true; verify_redirect('Authorized editorial previews remain available', null);
 reset_rollout(); $GLOBALS['preview']=true; verify_redirect('Public preview parameter cannot bypass rollout', '/english/page/4');
 reset_rollout(); $GLOBALS['kind']='archive'; \EldersTalent\Polylang\Rollout::current_language((object)array('slug'=>'hi')); verify_redirect('Hidden archive remembers the original language after fallback', '/english/');
 function verify_hreflangs($label, $input, $expected) {
  if (\EldersTalent\Polylang\Rollout::visible_hreflangs($input) !== $expected) { throw new \RuntimeException($label); }
  echo 'PASS ' . $label . PHP_EOL;
 }
 reset_rollout();
 $alternates=array('en'=>'/english/', 'hi'=>'/hindi/', 'ta'=>'/tamil/', 'x-default'=>'/');
 verify_hreflangs('SEO alternates omit hidden Hindi while preserving English, Tamil and x-default', $alternates, array('en'=>'/english/', 'ta'=>'/tamil/', 'x-default'=>'/'));
 verify_hreflangs('Regional language tags obey the same visibility policy', array('en-US'=>'/en/', 'HI-in'=>'/hi/', 'ta_IN'=>'/ta/'), array('en-US'=>'/en/', 'ta_IN'=>'/ta/'));
 $GLOBALS['policy']['wordpress']['enabled']=false;
 verify_hreflangs('Master disable removes non-English SEO alternates', $alternates, array('en'=>'/english/', 'x-default'=>'/'));
 $GLOBALS['policy']['wordpress']=array('enabled'=>true,'locales'=>array('en','hi','ta'));
 verify_hreflangs('Re-enabling restores unchanged alternate URLs', $alternates, $alternates);
 verify_hreflangs('Empty alternate lists remain empty', array(), array());
 reset_rollout();
 $list=\EldersTalent\Polylang\Rollout::sitemap_languages(array('en','hi','ta'));
 if ($list !== array('en','ta')) { throw new \RuntimeException('Sitemap language list exposes hidden language'); }
 echo 'PASS Sitemap language slugs follow WordPress policy' . PHP_EOL;
 $entry=array('loc'=>'/canonical/5');
 foreach (array('post'=>(object)array('ID'=>5), 'term'=>(object)array('term_id'=>5)) as $type=>$entity) {
  if (false !== \EldersTalent\Polylang\Rollout::sitemap_entry($entry,$type,$entity)) { throw new \RuntimeException('Hidden sitemap entry'); }
  echo 'PASS Hidden linked ' . $type . ' omitted from sitemap' . PHP_EOL;
 }
 $GLOBALS['entity_language']=false;
 if ($entry !== \EldersTalent\Polylang\Rollout::sitemap_entry($entry,'post',(object)array('ID'=>5))) { throw new \RuntimeException('Canonical entry changed'); }
 echo 'PASS Canonical unassigned sitemap entry remains unchanged' . PHP_EOL;
 $GLOBALS['entity_language']='hi'; $GLOBALS['policy']['wordpress']['locales'][]='hi';
 if ($entry !== \EldersTalent\Polylang\Rollout::sitemap_entry($entry,'post',(object)array('ID'=>5))) { throw new \RuntimeException('Re-enabled sitemap entry missing'); }
 echo 'PASS Re-enabled linked sitemap entry restores its original URL' . PHP_EOL;
 echo 'Completed 21 rollout regression checks.' . PHP_EOL;
}
