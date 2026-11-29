<?php
// CLI-only: install privately, never expose a quota-bypass HTTP endpoint.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root=$argv[1]??dirname(__DIR__);
require $root.'/api/chat-lib.php';
$payload=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
$config=gopt_chat_config();
$config['store_dir']=sys_get_temp_dir().'/gopt-chat-qa-'.bin2hex(random_bytes(8));
$budget=max(30000,min(800000,(int)($payload['max_tokens']??800000)));
$config['ip_per_minute']=0;$config['ip_per_day']=0;$config['daily_tokens']=$budget;$config['monthly_tokens']=$budget;
try {
 foreach($payload['cases'] as$case){
  $current=gopt_with_history_lock(true,fn()=>gopt_get_current_history());
  if(hash('sha256',$current['text'])!==$payload['snapshot_sha256']){echo json_encode(['id'=>$case['id'],'error'=>'Snapshot changed; recapture expected tables before continuing.'])."\n";break;}
  $before=gopt_chat_state($config,fn(&$s)=>$s['daily_tokens']);$start=microtime(true);$route=null;$calls=0;$query=null;$topics=[];
  $model=function($c,$i,$h,$s,$m)use(&$route,&$calls,&$query,&$topics){$calls++;$r=gopt_chat_model($c,$i,$h,$s,$m);if(isset($r['kind']))$route=$r['kind'];if(isset($r['out_of_scope_topics']))$topics=$r['out_of_scope_topics'];if(isset($r['table']))$query=$r;return $r;};
  try{$result=gopt_chat_answer($config,[['role'=>'user','content'=>$case['question']]],$model);}
  catch(Throwable $e){$result=['error'=>'The test request could not complete safely.','error_kind'=>get_class($e)];if($e instanceof GoptHistoryException)$result['safe_error']=$e->getMessage();}
  $tokens=gopt_chat_state($config,fn(&$s)=>$s['daily_tokens'])-$before;
  echo json_encode(['id'=>$case['id'],'question'=>$case['question'],'expected'=>$case['expected'],'route'=>$route,'model_calls'=>$calls,'query'=>$query,'out_of_scope_topics'=>$topics,'tokens'=>$tokens,'seconds'=>round(microtime(true)-$start,2)]+$result,JSON_UNESCAPED_UNICODE)."\n";flush();
 }
}finally{
 foreach(glob($config['store_dir'].'/*')?:[] as$file)unlink($file);
 if(is_dir($config['store_dir']))rmdir($config['store_dir']);
}
