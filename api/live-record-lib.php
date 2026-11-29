<?php
require_once __DIR__.'/history-lib.php';
require_once __DIR__.'/chat-data.php';
require_once __DIR__.'/chat-record.php';

function gopt_live_record_dir(): string { return getenv('GOPT_LIVE_RECORD_STORE_DIR') ?: dirname(gopt_site_root()).'/gopt-live-record-store'; }
function gopt_live_record_lock(callable $fn) {
    $dir=gopt_live_record_dir();
    if(!is_dir($dir)&&!mkdir($dir,0700,true)&&!is_dir($dir))throw new GoptHistoryException('Live recording is unavailable.',503);
    $handle=fopen($dir.'/record.lock','c');
    if(!$handle||!flock($handle,LOCK_EX))throw new GoptHistoryException('Live recording is unavailable.',503);
    try{return $fn($dir);}finally{flock($handle,LOCK_UN);fclose($handle);}
}
function gopt_live_record_read(string $dir): ?array {
    if(!is_file($dir.'/active.json'))return null;
    $record=json_decode(file_get_contents($dir.'/active.json'),true,512,JSON_THROW_ON_ERROR);
    return $record;
}
function gopt_live_record_write(string $dir,?array $record): void {
    $path=$dir.'/active.json';
    if($record===null){if(is_file($path)&&!unlink($path))throw new GoptHistoryException('Could not end recording.',503);return;}
    $tmp=tempnam($dir,'save-');
    try{if(file_put_contents($tmp,json_encode($record,JSON_THROW_ON_ERROR))===false||!chmod($tmp,0600)||!rename($tmp,$path))throw new GoptHistoryException('Could not save live recording.',503);}finally{if(is_file($tmp))unlink($tmp);}
}
function gopt_live_record_owner(?array $record,string $token): bool { return $record&&$token!==''&&hash_equals($record['owner_hash'],hash('sha256',$token)); }
function gopt_live_record_public(?array $record,string $token=''): array {
    return $record ? ['active'=>true,'event_id'=>$record['event_id'],'revision'=>$record['revision'],'started_at'=>$record['started_at'],'updated_at'=>$record['updated_at'],'can_edit'=>gopt_live_record_owner($record,$token),'draft'=>$record['draft']] : ['active'=>false,'can_edit'=>false];
}
function gopt_live_record_status(string $token=''): array { return gopt_live_record_lock(fn($dir)=>gopt_live_record_public(gopt_live_record_read($dir),$token)); }
function gopt_live_record_draft($raw): array {
    $normal=gopt_chat_record_draft($raw);
    if(!$normal)throw new GoptHistoryException('Provide the night details.');
    $d=$normal;
    $timestamp=(new DateTimeImmutable($d['date'].' 12:00:00',new DateTimeZone('America/New_York')))->getTimestamp();
    return ['version'=>1,'date'=>$d['date'],'savedAt'=>gmdate('c'),'screen'=>'ranking','details'=>['season'=>$d['season'],'host'=>$d['host'],'majorName'=>$d['major_name'],'isMajor'=>$d['is_major'],'pointsAtStake'=>$d['points_at_stake'],'buyIn'=>$d['points_at_stake']/($d['is_major']?2:1),'league'=>'GOPT','roster'=>$d['roster'],'tournamentCount'=>count($d['tournaments']),'timestamp'=>$timestamp], 'tournaments'=>array_map(fn($t)=>['outOrder'=>$t['out_order']],$d['tournaments'])];
}
function gopt_live_record_operation(array $body,string $token,?callable $authenticate=null): array {
    $action=$body['action']??'';$authenticate=$authenticate??'gopt_authenticate';
    $admin=in_array($action,['takeover','release'],true);
    if($admin&&!$authenticate((string)($body['username']??''),(string)($body['password']??'')))throw new GoptHistoryException('Admin sign-in failed.',403);
    $draft=in_array($action,['start','update'],true)?gopt_live_record_draft($body['draft']??null):null;
    return gopt_live_record_lock(function($dir)use($action,$body,$token,$draft){
        $record=gopt_live_record_read($dir);$newToken=null;
        if($action==='start'){
            if($record)throw new GoptHistoryException('An event is already being recorded. Reload to view its live status.',409);
            $history=gopt_with_history_lock(true,fn()=>gopt_get_current_history());
            foreach(gopt_chat_rows($history['text']) as $row)if($row['season']===$draft['details']['season']&&$row['iso_date']===$draft['date'])throw new GoptHistoryException('That event is already in published history. Choose a new event date.',409);
            $newToken=bin2hex(random_bytes(32));$now=gmdate('c');
            $record=['event_id'=>bin2hex(random_bytes(16)),'revision'=>1,'owner_hash'=>hash('sha256',$newToken),'started_at'=>$now,'updated_at'=>$now,'draft'=>$draft];
        }else{
            if(!$record||($body['event_id']??'')!==$record['event_id'])throw new GoptHistoryException('The active event changed. Reload its live status.',409);
            if(!in_array($action,['takeover','release'],true)&&!gopt_live_record_owner($record,$token))throw new GoptHistoryException('Another recorder holds this event. You can view its live status.',403);
            if(($body['revision']??null)!==$record['revision'])throw new GoptHistoryException('The event has newer results. Reload before changing them.',409);
            if($action==='update'){$record['draft']=$draft;$record['revision']++;$record['updated_at']=gmdate('c');}
            elseif($action==='takeover'){$newToken=bin2hex(random_bytes(32));$record['owner_hash']=hash('sha256',$newToken);$record['revision']++;$record['updated_at']=gmdate('c');}
            elseif(in_array($action,['release','complete'],true)){
                if($action==='complete'){
                    $normal=gopt_chat_record_draft($record['draft']);
                    foreach($normal['tournaments'] as $t)if(count($t['remaining'])!==0)throw new GoptHistoryException('Finish all tournaments before ending recording.');
                    $history=gopt_with_history_lock(true,fn()=>gopt_get_current_history());
                    $rows=array_values(array_filter(gopt_chat_rows($history['text']),fn($r)=>$r['season']===$normal['season']&&$r['iso_date']===$normal['date']));
                    if(count($rows)!==count($normal['tournaments']))throw new GoptHistoryException('Upload this event to history before ending recording.');
                    foreach($rows as$i=>$r)if($r['finishers']!==array_reverse($normal['tournaments'][$i]['out_order'])||str_replace('Mrs. Clay Matthews','Mrs. Clay',trim($r['host']))!==$normal['host']||(float)$r['points_at_stake']!==$normal['points_at_stake']||($r['is_major']==='YES')!==$normal['is_major'])throw new GoptHistoryException('Published results differ from the live event. Check the upload.');
                }
                $archive=$dir.'/'.$record['event_id'].'-'.$record['revision'].'.json';
                if(file_put_contents($archive,json_encode($record,JSON_THROW_ON_ERROR))===false)throw new GoptHistoryException('Could not archive recording.',503);
                chmod($archive,0600);$record=null;
            }else throw new GoptHistoryException('Unknown recording action.');
        }
        gopt_live_record_write($dir,$record);$result=gopt_live_record_public($record,$newToken??$token);if($newToken)$result['recorder_token']=$newToken;return $result;
    });
}
