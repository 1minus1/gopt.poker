<?php
require __DIR__ . '/../api/chat-lib.php';
function check_miley($ok,$message){if(!$ok)throw new RuntimeException($message);}
check_miley(gopt_chat_citation_url('https://www.grammy.com/artists/miley-cyrus/18344'),'Valid HTTPS citation');
foreach(['javascript:alert(1)','https://user:secret@example.com','http://example.com','data:text/html,hello'] as $url)check_miley(!gopt_chat_citation_url($url),'Reject unsafe citation URLs');
$mock=function($config,$request){
 check_miley($request['tools'][0]['type']==='web_search'&&$request['tool_choice']==='required','Verified Miley search route');
 $prefix='Miley’s Flowers won. ';$marker='SOURCE';$start=count(preg_split('//u',$prefix,-1,PREG_SPLIT_NO_EMPTY));
 return ['output'=>[['type'=>'web_search_call','status'=>'completed'],['type'=>'message','content'=>[['type'=>'output_text','text'=>$prefix.$marker."\n\n## Highlights:\n- NEWS, Published on Monday\n",'annotations'=>[
 ['type'=>'url_citation','start_index'=>$start,'end_index'=>$start+6,'url'=>'https://www.grammy.com/a','title'=>'GRAMMY'],
 ['type'=>'url_citation','start_index'=>$start,'end_index'=>$start+6,'url'=>'https://www.mileycyrus.com/','title'=>'Official website'],
 ['type'=>'url_citation','start_index'=>$start+30,'end_index'=>$start+34,'url'=>'https://example.com/news','title'=>'Unrequested news widget']
 ]]]]]];
};
$r=gopt_chat_miley(['max_output_tokens'=>1600],[], 'Allowed Miley Cyrus.', $mock);
check_miley($r['answer']==='Miley’s Flowers won. [1][2]','Unicode and overlapping citation ranges preserved');
check_miley(count($r['sources'])===2&&$r['sources'][0]['external']===true,'Citations come from search annotations');
try{gopt_chat_miley(['max_output_tokens'=>1600],[],'Allowed Miley Cyrus.',fn()=>['output'=>[]]);throw new RuntimeException('Accepted unverified answer');}catch(GoptHistoryException $e){}
$root=sys_get_temp_dir().'/gopt-miley-test-'.bin2hex(random_bytes(8));mkdir($root,0700);putenv('GOPT_HISTORY_STORE_DIR='.$root);
try {
 $calls=0;$model=function()use(&$calls){$calls++;return $calls===1?['kind'=>'miley']:['allow'=>true];};
 $r=gopt_chat_answer(['max_output_tokens'=>1600],[['role'=>'user','content'=>'Which Grammy Awards did Miley Cyrus win for Flowers?']],$model,$mock);
 check_miley(!$r['rejected']&&$calls===2&&$r['sources'][0]['external'],'Miley classifier, searched answer and scope gate');
 $calls=0;$model=function()use(&$calls){$calls++;return $calls===1?['kind'=>'miley']:['allow'=>false];};
 check_miley(gopt_chat_answer(['max_output_tokens'=>1600],[['role'=>'user','content'=>'Miley Cyrus plus an unrelated topic']],$model,$mock)['rejected'],'Output gate still blocks unrelated content');
}finally{foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST)as $f){if($f->isDir())rmdir($f->getPathname());else unlink($f->getPathname());}rmdir($root);}
echo "PASS: Miley routing, mandatory search, safe Unicode citations, source isolation and independent scope gate.\n";
