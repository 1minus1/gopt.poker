<?php
require __DIR__.'/../api/chat-lib.php';
function live_check($ok,$message){if(!$ok)throw new RuntimeException($message);}
function live_throws($fn,$status){try{$fn();}catch(GoptHistoryException $e){live_check($e->statusCode===$status,'Expected status '.$status);return;}throw new RuntimeException('Expected rejection');}
$root=sys_get_temp_dir().'/gopt-live-test-'.bin2hex(random_bytes(8));mkdir($root,0700);
putenv('GOPT_LIVE_RECORD_STORE_DIR='.$root.'/live');putenv('GOPT_HISTORY_STORE_DIR='.$root.'/history');
$d=['date'=>'2099-01-01','savedAt'=>'2099-01-01T20:00:00Z','details'=>['season'=>'2099','host'=>'Coach','isMajor'=>false,'majorName'=>'','pointsAtStake'=>20,'tournamentCount'=>2,'roster'=>['Junior','Coach','Moe']],'tournaments'=>[['outOrder'=>[]],['outOrder'=>[]]]];
$auth=fn($u,$p)=>$u==='test-admin'&&$p==='test-pass';
try{
 live_check(!gopt_live_record_status()['active'],'No active event initially');
 $r=gopt_live_record_operation(['action'=>'start','draft'=>$d],'');$token=$r['recorder_token'];$id=$r['event_id'];$revision=$r['revision'];
 live_check($r['can_edit'],'Starter owns lock');
 $public=gopt_live_record_status();live_check(!$public['can_edit']&&$public['draft']['details']['roster']===$d['details']['roster'],'Other visitors receive live read-only snapshot');
 live_check(!str_contains(json_encode($public),$token)&&!isset($public['owner_hash'])&&!isset($public['recorder_token']),'No owner secret in public status');
 live_throws(fn()=>gopt_live_record_operation(['action'=>'start','draft'=>$d],''),409);
 $update=['action'=>'update','event_id'=>$id,'revision'=>$revision,'draft'=>$d];
 live_throws(fn()=>gopt_live_record_operation($update,'wrong'),403);
 $d['tournaments'][0]['outOrder']=['Moe','Coach','Junior'];$update['draft']=$d;
 $r=gopt_live_record_operation($update,$token);live_check($r['revision']===2&&gopt_live_record_status()['draft']['tournaments'][0]['outOrder']===$d['tournaments'][0]['outOrder'],'Saved progress visible to all visitors');
 live_throws(fn()=>gopt_live_record_operation($update,$token),409);
 $admin=['action'=>'takeover','event_id'=>$id,'revision'=>2,'username'=>'test-admin','password'=>'test-pass'];
 live_throws(fn()=>gopt_live_record_operation($admin,$token,fn()=>false),403);
 $r=gopt_live_record_operation($admin,'',$auth);$newToken=$r['recorder_token'];
 live_check(!gopt_live_record_status($token)['can_edit']&&gopt_live_record_status($newToken)['can_edit'],'Takeover invalidates old recorder and preserves results');
 $update['revision']=3;live_throws(fn()=>gopt_live_record_operation($update,$token),403);
 live_throws(fn()=>gopt_live_record_operation(['action'=>'complete','event_id'=>$id,'revision'=>3],$newToken),400);
 $d['tournaments'][1]['outOrder']=['Moe','Coach','Junior'];$update['draft']=$d;$r=gopt_live_record_operation($update,$newToken);
 live_throws(fn()=>gopt_live_record_operation(['action'=>'complete','event_id'=>$id,'revision'=>4],$newToken),400);
 $headers='history_version,league,season,date,is_major,major_name,host,points_at_stake,tournament_number,is_ordered,'.implode(',',array_map(fn($i)=>'finisher_'.$i,range(1,20)));
 $csv=$headers."\n";foreach([1,2] as $num)$csv.=implode(',',array_pad([99,'GOPT','2099','1/1/2099','NO','','Coach',20,$num,'YES','Junior','Coach','Moe'],30,''))."\n";
 gopt_with_history_lock(true,fn()=>gopt_save_history_version($csv));
 $r=gopt_live_record_operation(['action'=>'complete','event_id'=>$id,'revision'=>4],$newToken);live_check(!$r['active']&&count(glob($root.'/live/'.$id.'-*.json'))===1,'Matching published event ends and archives recording');
 live_throws(fn()=>gopt_live_record_operation(['action'=>'start','draft'=>$d],''),409);
 $d['date']='2099-01-02';$d['tournaments']=[['outOrder'=>[]],['outOrder'=>[]]];
 $children=[];for($i=0;$i<4;$i++){ $pid=pcntl_fork();if(!$pid){try{gopt_live_record_operation(['action'=>'start','draft'=>$d],'');$status='started';}catch(GoptHistoryException $e){$status=(string)$e->statusCode;}file_put_contents($root.'/race-'.$i,$status);exit(0);} $children[]=$pid;}
 foreach($children as$pid)pcntl_waitpid($pid,$status);
 $results=array_map('file_get_contents',glob($root.'/race-*'));sort($results);live_check($results===['409','409','409','started'],'Concurrent starts admit exactly one recorder');
 $live=gopt_live_record_status();
 $model=fn($c,$i,$h,$schema)=>isset($schema['properties']['kind'])?['kind'=>'record']:['allow'=>true];
 $tampered=gopt_chat_record_draft(array_replace($d,['tournaments'=>[['outOrder'=>['Moe','Coach','Junior']],['outOrder'=>['Moe']]]]));
 $answer=gopt_chat_answer(gopt_chat_config(),[['role'=>'user','content'=>'Consult the Matrix']],$model,null,$tampered,true);
 live_check(str_contains($answer['answer'],'Everyone is still in bracelet contention.')&&str_starts_with($answer['answer'],'Live event'),'Chat uses server snapshot instead of caller replacement');
 $r=gopt_live_record_operation(['action'=>'release','event_id'=>$live['event_id'],'revision'=>$live['revision'],'username'=>'test-admin','password'=>'test-pass'],'',$auth);live_check(!$r['active'],'Admin can release abandoned event');
 echo "PASS: exclusive concurrent start, public synchronization, secret redaction, owner-only updates, revision conflicts, admin takeover/release, publication completion, archive, and authoritative chat snapshot.\n";
}finally{
 $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);foreach($it as$f){if($f->isDir())rmdir($f->getPathname());else unlink($f->getPathname());}rmdir($root);
}
