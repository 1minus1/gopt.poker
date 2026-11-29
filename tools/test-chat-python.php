<?php
require __DIR__ . '/../api/chat-lib.php';
function check_python($ok, $message) { if (!$ok) throw new RuntimeException($message); }
$csv=file_get_contents(__DIR__.'/../data/GOPTdatav2.csv');$rows=gopt_chat_rows($csv);
$data=json_decode(gopt_chat_python_data($rows,$csv),true,512,JSON_THROW_ON_ERROR);
check_python(count($data['tournaments'])===count($rows),'Complete tournament export');
check_python(count($data['nights'])===count(gopt_chat_nights($rows)),'Complete night export');
foreach($data['front_page_all_time']['player_stats'] as $name=>$stats) {
 check_python($name===$stats['player'],'Summary is keyed by player name rather than standings position');
 $hosted=0;$won=0;
 foreach($data['nights'] as $night) if($night[5]===$name){$hosted++;if($data['players'][$night[3]]===$name)$won++;}
 check_python(($stats['hosted_nights']??0)===$hosted,'Named host count cross-check');
 check_python(($stats['won_as_host']??0)===$won,'Named host wins cross-check');
}
foreach($rows as $i=>$row) {
 [$values,$finishers]=$data['tournaments'][$i];$reconstructed=array_combine($data['tournament_fields'],$values);
 foreach($data['tournament_fields'] as $key) check_python($reconstructed[$key]===$row[$key],'Preserved source attribute '.$key);
 check_python(array_map(fn($id)=>$data['players'][$id],$finishers)===$row['finishers'],'Preserved finishers');
}
foreach(gopt_chat_nights($rows) as $i=>$night) {
 $export=$data['nights'][$i];check_python($data['players'][$export[3]]===$night['winner'],'Authoritative night winner');
 foreach($export[4] as [$id,$points,$lastPlace]) {
  $original=$night['players'][$data['players'][$id]];
  check_python($points==round($original['points'],2),'Official rounded nightly points');
  check_python($lastPlace===($original['final_place']===PHP_INT_MAX?null:$original['final_place']),'Unknown legacy rank remains unknown');
 }
}
$config=gopt_chat_config();$mock=function($config,$request) use($data) {
 check_python($request['tool_choice']==='required','Mandatory execution');
 check_python($request['max_tool_calls']===5,'Bounded execution');
 check_python($request['tools'][0]['container']['network_policy']['type']==='disabled','Network disabled');
 $file=$request['input'][count($request['input'])-1]['content'][0];
 $envelope=base64_decode(explode(',',$file['file_data'],2)[1]);
 $record=str_getcsv(explode("\n",$envelope)[1]);
 check_python($record[0]==='zlib-base64','Compressed CSV envelope');
 check_python(json_decode(gzuncompress(base64_decode($record[1])),true)===$data,'Entire canonical snapshot is attached');
 return ['output'=>[['type'=>'code_interpreter_call','status'=>'completed'],['type'=>'message','content'=>[['type'=>'output_text','text'=>'{"in_scope":true,"answer":"Computed GOPT result"}']]]]];
};
$r=gopt_chat_python($config,[['role'=>'user','content'=>'GOPT streaks']],$rows,$csv,'GOPT only',$mock);
check_python($r['answer']==='Computed GOPT result','Parsed executed result');
try {gopt_chat_python($config,[],$rows,$csv,'GOPT only',fn()=>['output'=>[['type'=>'message','content'=>[['type'=>'output_text','text'=>'{"in_scope":true,"answer":"Guessed"}']]]]]);throw new RuntimeException('Unexecuted answer was accepted');}catch(GoptHistoryException $e) {}
echo "Complete data export, scoring parity, sandbox constraints and mandatory execution passed.\n";
