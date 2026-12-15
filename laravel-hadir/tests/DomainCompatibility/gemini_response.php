<?php
require __DIR__.'/../domain_bootstrap.php';
if(PHP_SAPI!=='cli')exit;

$count=0;
function check($condition,string $label):void{global $count;if(!$condition)throw new RuntimeException('FAIL '.$label);$count++;echo "PASS $label\n";}
check(gemini_extract_text(['candidates'=>[['finishReason'=>'STOP','content'=>['parts'=>[['thought'=>true,'text'=>'private reasoning'],['text'=>'Ringkasan lengkap.']]]]]])==='Ringkasan lengkap.','Complete answer accepted, reasoning excluded');
foreach(['MAX_TOKENS','SAFETY','RECITATION','CONTINUATION']as$reason){
    try{gemini_extract_text(['candidates'=>[['finishReason'=>$reason,'content'=>['parts'=>[['text'=>'private partial answer']]]]]]);throw new LogicException('Partial answer accepted');}
    catch(RuntimeException $e){check(str_contains($e->getMessage(),'finishReason='.$reason)&&!str_contains($e->getMessage(),'private'),'Safe reason for '.$reason);}
}
foreach([
    [[], 'NO_FINISH_REASON'],
    [['candidates'=>[['finishReason'=>'private response data']]],'UNKNOWN'],
    [['promptFeedback'=>['blockReason'=>'private blocking detail']], 'PROMPT_BLOCKED']
]as[$input,$expected]){
    try{gemini_extract_text($input);throw new LogicException('Invalid result accepted');}
    catch(RuntimeException $e){check(str_contains($e->getMessage(),$expected)&&!str_contains($e->getMessage(),'private'),'Sanitized diagnostic '.$expected);}
}
echo "$count pengujian parser Gemini lulus.\n";
