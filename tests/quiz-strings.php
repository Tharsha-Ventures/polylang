<?php
function wp_nonce_field($action,$name){echo '<input name="'.$name.'">';}
ob_start();require __DIR__.'/translations.php';ob_end_clean();require __DIR__.'/../src/elderstalent/publication.php';require __DIR__.'/../src/elderstalent/quiz-strings.php';
use EldersTalent\Polylang\QuizStrings as Quiz;
use EldersTalent\Polylang\Rest as Preview;
$GLOBALS['types'][42]='tutor_quiz';
$GLOBALS['wpdb']=new class {
 public $prefix='wp_';
 public function prepare($query,$id){return str_replace('%d',(int)$id,$query);}
 public function get_row($query){if(strpos($query,'JOIN')!==false)return preg_match('/answer_id=9(?:\D|$)/',$query)?(object)array('answer_id'=>9,'quiz_id'=>42,'answer_title'=>'Source {dash} text'):null;return strpos($query,'question_id=7')!==false?(object)array('question_id'=>7,'quiz_id'=>42,'question_title'=>'Source question','question_description'=>'<p>Source description</p>'):null;}
 public function get_results($query){return array((object)array('question_id'=>7));}
 public function get_col($query){return array(9);}
};
check(Quiz::can_edit(array('kind'=>'quiz-question','id'=>7))&&Quiz::can_edit(array('kind'=>'quiz-answer','id'=>9)),'question and answer resolve canonical parent quiz');
check(!Quiz::can_edit(array('kind'=>'quiz-answer','id'=>999))&&!Quiz::can_edit(array('kind'=>'post','id'=>42)),'missing or unsupported items rejected');
$GLOBALS['denied']=array('edit_post:42');check(!Preview::can_preview(array('kind'=>'quiz-question','id'=>7)),'preview enforces parent quiz edit permission');$GLOBALS['denied']=array();
$source=Quiz::item('quiz-answer',9);$request=array('kind'=>'quiz-answer','id'=>9,'translations'=>array('ta'=>array('title'=>'தமிழ் {dash} உரை','meta'=>array('provider'=>'runpod'))));
$r=Quiz::save($request);check($r instanceof WP_REST_Response&&Quiz::read('quiz-answer',9,'ta')['title']==='தமிழ் {dash} உரை','answer display translation saved outside Tutor grading tables');
check(Quiz::item('quiz-answer',9)===$source,'source answer and relationship unchanged');
check(Quiz::read('quiz-answer',9,'ta')['meta']['provider']==='runpod','translation review metadata retained');
$before=$GLOBALS['meta'];$request['translations']['ta']['title']='Missing blank';$r=Quiz::save($request);check(is_wp_error($r)&&$GLOBALS['meta']===$before,'blank placeholder mismatch rejects entire save');
$request['translations']=array('xx'=>array('title'=>'Bad'));check(is_wp_error(Quiz::save($request)),'unsupported language rejected');
$GLOBALS['denied']=array('edit_post:42');check(is_wp_error(Quiz::save($request))&&$GLOBALS['meta']===$before,'unauthorized save rejected');$GLOBALS['denied']=array();
ob_start();Quiz::editor((object)array('ID'=>42));$html=ob_get_clean();
check(substr_count($html,'role="tab"')===16&&strpos($html,'Save translations')!==false,'quiz renders independent eight-language question and answer controls');
check(strpos($html,'name="et_pll_nonce"')===false&&strpos($html,'name="et_pll_translations"')===false,'item panels do not collide with parent post save inputs');
function wp_die($message){throw new RuntimeException($message);}
$_GET['quiz']=42;$GLOBALS['denied']=array('edit_post:42');$blocked=false;
try{Quiz::page();}catch(RuntimeException $error){$blocked=$error->getMessage()==='You cannot edit this quiz.';}
check($blocked,'dedicated translation page enforces canonical quiz edit permission');$GLOBALS['denied']=array();
echo "Quiz display checks completed.\n";
