<?php
require __DIR__.'/../api/chat-lib.php';
function check_record($ok,$message){if(!$ok)throw new RuntimeException($message);}
function fixture_record($orders){return gopt_chat_record_draft(['date'=>'2099-01-01','savedAt'=>'2099-01-01T20:00:00Z','details'=>['season'=>'2099','host'=>'Coach','majorName'=>'','isMajor'=>false,'pointsAtStake'=>20,'tournamentCount'=>count($orders),'roster'=>['Junior','Coach','Moe']],'tournaments'=>array_map(fn($o)=>['outOrder'=>$o],$orders)]);}
$d=fixture_record([['Moe','Coach','Junior'],['Moe']]);$r=gopt_chat_record_analysis($d);
check_record($r['exact']&&$r['possible_winners']===['Junior','Coach']&&$r['clinched']===null,'Both contenders including final-tournament tie break');
check_record(str_contains(implode(' ',$r['conditions']['Junior']),'if and only if they finish ahead of Coach'),'Necessary and sufficient condition');
$r=gopt_chat_record_analysis(fixture_record([['Moe','Coach','Junior'],['Coach','Moe']]));check_record($r['clinched']==='Junior','One remaining player is implied winner and clinch');
$r=gopt_chat_record_analysis(fixture_record([['Moe','Coach','Junior'],['Junior']]));check_record(!in_array('Junior',$r['possible_winners'],true)&&count($r['possible_winners'])===2,'Eliminated leader can lose by final-tournament tie break');
$d=fixture_record([[],[]]);$r=gopt_chat_record_analysis($d,1);check_record($r['exact']&&count($r['possible_winners'])===3&&$r['clinched']===null,'Blank night proves everyone can win without enumerating');
$r=gopt_chat_record_analysis(fixture_record([['Moe'],['Junior']]),1);check_record(!$r['exact']&&$r['clinched']===null,'Large unfinished early search cannot falsely certify contenders or clinch');
$r=gopt_chat_record_analysis($d);check_record($r['exact']&&$r['orders_tested']===36,'Multiple incomplete tournaments exhaustively combined');
foreach($r['possible_winners']as$p){$orders=$r['example_winning_orders'][$p];$rows=[];foreach($orders as$i=>$o)$rows[]=['date'=>'1/1/2099','iso_date'=>'2099-01-01','season'=>'2099','is_ordered'=>'YES','is_major'=>'NO','major_name'=>'','host'=>'Coach','points_at_stake'=>20,'tournament_number'=>$i+1,'finishers'=>$o];check_record(gopt_chat_nights($rows)[0]['winner']===$p,'Winning witness uses official nightly scoring');}
foreach([['Junior','Junior'],['Unknown']]as$out){try{fixture_record([$out]);throw new RuntimeException('Accepted invalid elimination list');}catch(GoptHistoryException$e){}}
$names=array_map(fn($i)=>'Player '.$i,range(1,20));$big=$d;$big['roster']=$names;$big['tournaments']=[['out_order'=>array_reverse($names),'remaining'=>[]],['out_order'=>[],'remaining'=>$names]];
$r=gopt_chat_record_analysis($big,1);check_record($r['exact']&&str_contains($r['method'],'rank matching'),'20-player final tournament has exact feasible contenders without factorial enumeration');
$early=$d;$early['roster']=array_map(fn($i)=>'Player '.$i,range(1,8));$early['tournaments']=[['out_order'=>['Player 8'],'remaining'=>array_slice($early['roster'],0,7)],['out_order'=>[],'remaining'=>$early['roster']]];
$r=gopt_chat_record_analysis($early,1);check_record($r['exact']&&count($r['possible_winners'])===8,'Partially recorded large early night proves everyone remains in contention');
foreach($r['example_winning_orders'] as$p=>$orders){$rows=[];foreach($orders as$i=>$o)$rows[]=['date'=>'1/1/2099','iso_date'=>'2099-01-01','season'=>'2099','is_ordered'=>'YES','is_major'=>'NO','major_name'=>'','host'=>'Coach','points_at_stake'=>20,'tournament_number'=>$i+1,'finishers'=>$o];check_record(end($orders[0])==='Player 8'&&gopt_chat_nights($rows)[0]['winner']===$p,'Constructive proof preserves elimination and official winner');}
foreach ([[], ['Moe'], ['Moe','Coach'], ['Moe','Coach','Junior']] as $out) {
 $single=fixture_record([$out]);$r=gopt_chat_record_analysis($single);
 $expected=array_values(array_diff($single['roster'],$out));if(!$expected)$expected=[end($out)];
 check_record($r['exact']&&$r['possible_winners']===$expected,'Single tournament contenders are exactly the remaining players (or recorded winner)');
 check_record($r['clinched']===(count($expected)===1?$expected[0]:null),'Single tournament clinches only when its winner is known');
 foreach($r['conditions'] as $condition)check_record(count($condition)===1&&!str_contains($condition[0],'ahead of'),'Single tournament conditions contain no pairwise combinations');
}
$calls=0;$summaryModel=function($config,$instructions,$history,$schema)use(&$calls){
 $calls++;
 if(isset($schema['properties']['kind']))return ['kind'=>'record'];
 if(isset($schema['properties']['allow']))return ['allow'=>true];
 check_record(str_contains($instructions,'CONSULT THE MATRIX FORMAT'),'Consultation requests per-player paragraphs');
 if(isset($schema['properties']['conditions_by_player']))return ['conditions_by_player'=>['Junior'=>'Must finish ahead of Coach.','Coach'=>'Must finish ahead of Junior.']];
 return ['in_scope'=>true,'answer'=>"Junior and Coach remain in bracelet contention.\n\nJunior\n\nMust finish ahead of Coach.\n\nCoach\n\nMust finish ahead of Junior."];
};
check_record(gopt_chat_matrix_command('  CONSULT THE MATRIX!  '),'Exact command recognizes capitalization and punctuation');
check_record(!gopt_chat_matrix_command('Consult the Matrix and tell me about politics'),'Extra topics cannot bypass scope classification');
check_record(!gopt_chat_matrix_command('Tell me about The Matrix movie'),'Movie questions cannot bypass scope classification');
$commandCalls=0;
$commandModel=function($config,$instructions,$history,$schema)use(&$commandCalls){
 $commandCalls++;
 check_record(!isset($schema['properties']['kind']),'Known site command must route directly to live Record calculations');
 check_record(isset($schema['properties']['allow'])&&str_contains($instructions,'Consult the Matrix is an allowed GOPT live-event request'),'Output gate explicitly recognizes live-event consultations');
 return ['allow'=>true];
};
$answer=gopt_chat_answer(gopt_chat_config(),[['role'=>'user','content'=>'Consult the Matrix']],$commandModel,null,fixture_record([[],[]]));
check_record(!$answer['rejected']&&str_ends_with($answer['answer'],'Everyone is still in bracelet contention.')&&$commandCalls===1,'Typed command uses live summary without an ambiguous classification');
$answer=gopt_chat_answer(gopt_chat_config(),[['role'=>'user','content'=>'Consult the Matrix: who is still in bracelet contention, and what needs to happen for each person to win?']],$commandModel,null,fixture_record([[],[]]),true);
check_record(!$answer['rejected']&&$commandCalls===2,'Button command uses direct live summary');
$answer=gopt_chat_answer(gopt_chat_config(),[['role'=>'user','content'=>'Consult the Matrix']],$commandModel,null,fixture_record([['Moe']]));
check_record(!$answer['rejected']&&str_contains($answer['answer'],'Still in bracelet contention: Junior, Coach.')&&str_contains($answer['answer'],"Junior\n\nMust win this tournament")&&!str_contains($answer['answer'],'finish ahead'),'Single-tournament consultation uses simple deterministic conditions');
$answer=gopt_chat_answer(gopt_chat_config(),[['role'=>'user','content'=>'Consult the Matrix']],$commandModel,null,fixture_record([['Moe','Coach']]));
check_record(str_contains($answer['answer'],'Junior has won the tournament and clinched the bracelet.'),'Single-tournament consultation states the winner simply');
$missingModel=function($config,$instructions,$history,$schema){
 check_record(!isset($schema['properties']['kind']),'A missing event does not turn a site command into an unrelated topic');
 if(isset($schema['properties']['allow']))return ['allow'=>true];
 check_record(str_contains($instructions,'There is no active recorded event'),'Missing event gets a useful explanation');
 return ['in_scope'=>true,'answer'=>'There is no active recorded event. Open Record to start one.'];
};
$answer=gopt_chat_answer(gopt_chat_config(),[['role'=>'user','content'=>'Consult the Matrix']],$missingModel);
check_record(!$answer['rejected']&&str_contains($answer['answer'],'no active recorded event'),'Missing event explains Record rather than refusing');
$mixedCalls=0;$mixedModel=function()use(&$mixedCalls){$mixedCalls++;return ['kind'=>'reject'];};
$answer=gopt_chat_answer(gopt_chat_config(),[['role'=>'user','content'=>'Consult the Matrix and tell me about politics']],$mixedModel,null,fixture_record([[],[]]),true);
check_record($answer['rejected']&&$mixedCalls===1,'Summary flag cannot bypass unrelated-topic classification');
$answer=gopt_chat_answer(gopt_chat_config(),[['role'=>'user','content'=>'Consult the Matrix for my Record draft']],$summaryModel,null,fixture_record([[],[]]),true);
check_record(str_ends_with($answer['answer'],'Everyone is still in bracelet contention.')&&$calls===2,'All-contenders summary is deterministic and skips prose generation');
$answer=gopt_chat_answer(gopt_chat_config(),[['role'=>'user','content'=>'Consult the Matrix for my Record draft']],$summaryModel,null,fixture_record([['Moe','Coach','Junior'],['Moe']]),true);
check_record(str_contains($answer['answer'],"Junior\n\nMust finish ahead of Coach."),'Contenders receive separate conditions');
echo "PASS: draft validation, exact contention and finishing conditions, clinching, tiebreaks, multi-tournament search and 20-player rank matching.\n";
