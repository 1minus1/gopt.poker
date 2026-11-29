<?php
require __DIR__.'/../api/chat-lib.php';
function check_standings($ok,$label){if(!$ok)throw new RuntimeException($label);}
$csv=file_get_contents($argv[1]??gopt_site_root().'/data/GOPTdatav2.csv');$rows=gopt_chat_rows($csv);
$q=['table'=>'standings','season'=>'2023','players'=>[],'sort_by'=>'','descending'=>true,'limit'=>3,'include_ties'=>false,'columns'=>array_map(fn($f)=>['field'=>$f,'key'=>$f],['player','points','bracelets','major_bracelets']),'format'=>'json_array'];
$r=gopt_chat_standings_query($rows,$q,[]);check_standings($r['rows'][0]===['player'=>'Coach','points'=>284.47,'bracelets'=>1,'major_bracelets'=>1],'2023 official leader and nightly point sums');
$q['season']='2024';$r=gopt_chat_standings_query($rows,$q,[]);check_standings($r['rows'][0]['player']==='Coach'&&$r['rows'][0]['points']===321.05,'Known 2024 season cannot disappear');
$guessed=$q;$guessed['players']=['Coach','Andre','Masta Pu$$y',''];
$guessed=gopt_chat_standings_filters($guessed,[['role'=>'user','content'=>'Who are the top three in the 2024 point standings?']]);
check_standings($guessed['players']===[],'Model cannot preselect guessed leaderboard winners or a blank name');
$named=$q;$named['players']=['Coach','Moe','Siri'];$named=gopt_chat_standings_filters($named,[['role'=>'user','content'=>'Compare Coach and Moe.']]);
check_standings($named['players']===['Coach','Moe'],'Only explicitly named comparison participants may filter the data');
$alias=$q;$alias['players']=['Mrs. Clay'];$alias=gopt_chat_standings_filters($alias,[['role'=>'user','content'=>'How many bracelets does Mrs Clay have?']]);
check_standings($alias['players']===['Mrs. Clay'],'Optional name punctuation does not silently drop a player filter');
$followup=$q;$followup['players']=['Coach'];$followup=gopt_chat_standings_filters($followup,[['role'=>'user','content'=>'How many points does Coach have?'],['role'=>'assistant','content'=>'Coach has points.'],['role'=>'user','content'=>'How many bracelets does he have?']]);
check_standings($followup['players']===['Coach'],'Pronoun follow-ups retain a named participant from conversation context');
$q['season']='2007-2009';$r=gopt_chat_standings_query($rows,$q,[]);check_standings(count($r['rows'])===3,'Exact multi-year season labels');
$q['season']='';$q['sort_by']='crowns';$q['columns']=[['field'=>'player','key'=>'player'],['field'=>'crowns','key'=>'crowns']];$q['include_ties']=true;
$r=gopt_chat_standings_query($rows,$q,[]);check_standings(count($r['rows'])===4&&array_column($r['rows'],'crowns')===[5,4,3,3],'Crown leaderboard preserves cutoff ties');
$q['table']='host_stats';$q['sort_by']='rate';$q['limit']=1;$q['columns']=array_map(fn($f)=>['field'=>$f,'key'=>$f],['player','hosted','won','rate']);
$allTies=$q;$allTies['limit']=0;$allTies=gopt_chat_standings_filters($allTies,[['role'=>'user','content'=>'Who has the highest host win rate? Include all ties. Return a JSON array.']]);
check_standings($allTies['limit']===1&&$allTies['include_ties'],'All winning ties do not accidentally return the entire leaderboard');
$r=gopt_chat_standings_query($rows,$q,[]);check_standings($r['rows'][0]===['player'=>'Junior','hosted'=>11,'won'=>3,'rate'=>27.3],'Host identity, numerator, denominator and display rounding');
$q['players']=['Norman'];$q['limit']=0;$r=gopt_chat_standings_query($rows,$q,[]);check_standings($r['rows'][0]['rate']===null,'Never hosted is undefined, not 0 percent');
$q['players']=['Darth Vader'];$r=gopt_chat_standings_query($rows,$q,[]);check_standings($r['rows']===[],'Unknown player gets no fabricated zero row');
$q['players']=[];$q['table']='hosting_drought';$q['sort_by']='events_since_hosting';$q['limit']=5;$q['include_ties']=false;$q['columns']=array_map(fn($f)=>['field'=>$f,'key'=>$f],['player','events_since_hosting']);
$r=gopt_chat_standings_query($rows,$q,[]);check_standings(array_column($r['rows'],'player')===['Masta Pu$$y','Screech','No Limit','Flo Rida','Siri'],'Displayed drought exclusions and event-unit counts');
$q['table']='standings';$q['sort_by']='';$q['season']='missing';try{gopt_chat_standings_query($rows,$q,[]);throw new RuntimeException('Unknown season accepted');}catch(GoptHistoryException$e){}
$q['season']='2023';$q['columns']=[['field'=>'crowns','key'=>'crowns']];try{gopt_chat_standings_query($rows,$q,[]);throw new RuntimeException('Season crowns fabricated');}catch(GoptHistoryException$e){}
$testRoot=sys_get_temp_dir().'/gopt-standings-test-'.bin2hex(random_bytes(8));mkdir($testRoot,0700);
putenv('GOPT_HISTORY_STORE_DIR='.$testRoot.'/history');putenv('GOPT_LIVE_RECORD_STORE_DIR='.$testRoot.'/record');
try {
 $calls=0;$model=function($config,$instructions,$history,$schema)use(&$calls){
  $calls++;
  if(isset($schema['properties']['kind']))return ['kind'=>'standings'];
  check_standings(!isset($schema['properties']['allow']),'Deterministic standings must not pass through a redundant probabilistic output gate');
  check_standings(!in_array('crowns',$schema['properties']['columns']['items']['properties']['field']['enum'],true),'Unrequested crowns are not offered as a substitute for bracelets');
  return ['table'=>'standings','season'=>'2023','players'=>['Coach'],'sort_by'=>'','descending'=>true,'limit'=>0,'include_ties'=>false,'columns'=>[['field'=>'points','key'=>'points']],'format'=>'json_object'];
 };
 $answer=gopt_chat_answer(gopt_chat_config(),[['role'=>'user','content'=>'How many points does Coach have in 2023? Return a JSON object.']],$model);
 check_standings(!$answer['rejected']&&json_decode($answer['answer'],true)['points']===284.47&&$calls===2,'Classified query and deterministic server-rendered result only');
} finally {
 $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($testRoot,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
 foreach($it as$f)$f->isDir()?rmdir($f->getPathname()):unlink($f->getPathname());rmdir($testRoot);
}
$profileRows=[['season'=>'2099','date'=>'1/1/2099','iso_date'=>'2099-01-01','is_ordered'=>'YES','is_major'=>'NO','points_at_stake'=>20,'finishers'=>['Coach','Stinky Pete'],'host'=>'Coach','major_name'=>'','tournament_number'=>1]];
$profileQuery=['table'=>'standings','season'=>'','players'=>['Stinky Pete'],'sort_by'=>'','descending'=>false,'limit'=>1,'include_ties'=>false,'columns'=>[['field'=>'points','key'=>'points'],['field'=>'hosted','key'=>'hosted']],'format'=>'text'];
$profileQuery=gopt_chat_standings_filters($profileQuery,[['role'=>'user','content'=>'Give Stinky Pete points and hosted nights.']]);
check_standings($profileQuery['table']==='player_stats','Combined performance and hosting query uses a complete player row');
$profileResult=gopt_chat_standings_query($profileRows,$profileQuery,[]);
check_standings($profileResult['rows']===[['points'=>0.0,'hosted'=>0]],'Combined columns preserve true zero values');
$profileModel=fn()=>['table'=>'standings','season'=>'','players'=>['Stinky Pete'],'sort_by'=>'','descending'=>false,'limit'=>1,'include_ties'=>false,'columns'=>[['field'=>'points','key'=>'points'],['field'=>'hosted','key'=>'hosted']],'format'=>'text'];
$profileAnswer=gopt_chat_standings(gopt_chat_config(),[['role'=>'user','content'=>'How good is Stinky Pete?']],$profileRows,'',$profileModel);
check_standings(str_contains($profileAnswer['answer'],'Stinky Pete')&&str_contains($profileAnswer['answer'],'1 attended night')&&str_contains($profileAnswer['answer'],'too little recorded history'),'Player assessment includes sample size rather than inventing playing strength');
$comparisonRows=$profileRows;
$comparisonRows[0]['finishers']=['Coach','Junior','Stinky Pete'];
$comparisonRows[]=$profileRows[0];$comparisonRows[1]['date']='1/2/2099';$comparisonRows[1]['iso_date']='2099-01-02';$comparisonRows[1]['finishers']=['Coach','Junior'];
$comparison=gopt_chat_player_assessment($comparisonRows,['season'=>'2099','players'=>['Stinky Pete']]);
check_standings(str_contains($comparison,'field (3 players)')&&str_contains($comparison,'tied #2 of 3')&&str_contains($comparison,'#3 of 3'),'Assessment compares ranks with the entire selected field and retains ties');
check_standings(str_contains($comparison,'versus 40.0% across the field')&&str_contains($comparison,'0.00 versus 10.00 across the field'),'Field averages are weighted by attendance, not an unweighted average of player rates');
$comparison=gopt_chat_player_assessment($comparisonRows,['season'=>'2099','players'=>['Coach']]);
check_standings(str_contains($comparison,'100.0% (2 wins in 2 attended nights)')&&str_contains($comparison,'20.00 versus 10.00'),'Assessment normalizes both player and field by attended nights');
echo "PASS: exact seasons, known-season data, host identity/rates, null denominators, missing names, cutoff ties, drought definitions and invalid columns.\n";
