<?php
require_once __DIR__.'/chat-front-data.php';

function gopt_chat_standings_fields(): array {
    return ['player','points','crowns','bracelets','major_bracelets','balance','nights','majors','win_rate','hosted','won','rate','last_hosted','events_since_hosting','checks','accurate','accuracy','major_name','frequent_winners','date','event','host','season','champion'];
}
function gopt_chat_standings_schema(?array $fields=null): array {
    $str=['type'=>'string'];
    return gopt_chat_object([
        'table'=>['type'=>'string','enum'=>['standings','player_stats','host_stats','hosting_drought','attendance','major_summary','recent_hosts','season_champions']],
        'season'=>$str,'major_name'=>$str,'players'=>['type'=>'array','items'=>$str,'maxItems'=>20,'description'=>'Only players explicitly named in the question or a referenced follow-up. Empty array for a leaderboard. NEVER guess winning names before querying.'],
        'sort_by'=>['type'=>'string','enum'=>array_merge([''],gopt_chat_standings_fields())],
        'descending'=>['type'=>'boolean'],'limit'=>['type'=>'integer','description'=>'Highest/most/best/lowest requests: 1, even when including all ties. Top three: 3. Only a request for every row: 0. include_ties extends the cutoff, NEVER set 0 just to include ties.'],'include_ties'=>['type'=>'boolean'],
        'format'=>['type'=>'string','enum'=>['text','json_array','json_object']],
        // Keep columns last: gpt-6-luna can pad with endless whitespace after a mid-object array.
        'columns'=>['type'=>'array','minItems'=>1,'maxItems'=>12,'items'=>gopt_chat_object(['field'=>['type'=>'string','enum'=>$fields??gopt_chat_standings_fields(), 'description'=>'bracelets = night wins; major_bracelets = major night wins; crowns = completed season championships, NEVER night bracelets; points = official rounded point totals'],'key'=>['type'=>'string','minLength'=>1,'maxLength'=>41]])],
    ]);
}
function gopt_chat_standings_query(array $rows,array $q,?array $matrices=null): array {
    $nights=gopt_chat_nights($rows);$front=gopt_chat_front_data($rows,$nights,$matrices);
    $season=$q['season'];$all=$season===''||$season==='All Time';
    if(!$all&&!isset(((array)$front['season_standings'])[$season]))throw new GoptHistoryException('That season is not in the published history. Use the exact season label from Standings.');
    if(!is_int($q['limit'])||$q['limit']<0||$q['limit']>50||!count($q['columns'])||count($q['columns'])>12)throw new GoptHistoryException('Please request at most 50 standings rows and 12 columns.');
    if(!$all&&in_array($q['table'],['major_summary','hosting_drought','season_champions'],true))throw new GoptHistoryException('That table is an All Time table. For a custom season calculation, ask for an analysis.');
    $percent=fn($v)=>$v===null?null:round(100*$v,1);
    $results=[];
    if($q['table']==='player_stats') {
        $source=$all?$front['player_stats']:gopt_chat_front_data(array_values(array_filter($rows,fn($r)=>$r['season']===$season)),array_values(array_filter($nights,fn($n)=>$n['season']===$season)),$matrices)['player_stats'];
        foreach($source as$s)if(isset($s['points'])) {
            $entry=['player'=>$s['player'],'points'=>round($s['points'],2),'bracelets'=>$s['bracelets'],'major_bracelets'=>$s['major_bracelets'],'nights'=>$s['nights_attended'],'majors'=>$s['major_nights_attended'],'win_rate'=>$percent($s['bracelet_rate']),'win_rate_raw'=>$s['bracelet_rate'],
                'hosted'=>$s['hosted_nights'],'won'=>$s['won_as_host'],'rate'=>$percent($s['host_win_rate']),'rate_raw'=>$s['host_win_rate'],'last_hosted'=>$s['last_hosted'],'events_since_hosting'=>$s['events_since_hosting'],
                'checks'=>$s['projection_checks'],'accurate'=>$s['accurate_projections'],'accuracy'=>$percent($s['projection_accuracy']),'accuracy_raw'=>$s['projection_accuracy']];
            if($all)$entry+=['crowns'=>$s['season_championships'],'balance'=>$s['balance_stat']];
            $results[]=$entry;
        }
    } elseif($q['table']==='standings') {
        $source=$all?$front['player_stats']:((array)$front['season_standings'])[$season];
        foreach($source as$s)if(isset($s['points'])) {
            $entry=['player'=>$s['player'],'points'=>round($s['points'],2),'bracelets'=>$s['bracelets'],'major_bracelets'=>$s['major_bracelets'],'nights'=>$s['nights_attended'],'majors'=>$s['major_nights_attended'],'win_rate'=>$percent($s['bracelet_rate']),'win_rate_raw'=>$s['bracelet_rate']];
            if($all)$entry+=['crowns'=>$s['season_championships'],'balance'=>$s['balance_stat']];
            $results[]=$entry;
        }
        if($all)usort($results,fn($a,$b)=>($b['bracelets']<=>$a['bracelets'])?:strcasecmp($a['player'],$b['player']));
    } elseif(in_array($q['table'],['host_stats','hosting_drought','attendance'],true)) {
        $source=$all?$front['player_stats']:gopt_chat_front_data(array_values(array_filter($rows,fn($r)=>$r['season']===$season)),array_values(array_filter($nights,fn($n)=>$n['season']===$season)),$matrices)['player_stats'];
        foreach($source as$s) {
            if($q['table']==='attendance')$results[]=['player'=>$s['player'],'nights'=>$s['nights_attended']??0,'majors'=>$s['major_nights_attended']??0,'checks'=>$s['projection_checks'],'accurate'=>$s['accurate_projections'],'accuracy'=>$percent($s['projection_accuracy']),'accuracy_raw'=>$s['projection_accuracy']];
            elseif(isset($s['points'])&&($q['table']!=='hosting_drought'||!in_array($s['player'],$front['hosting_drought_display_exclusions'],true)))$results[]=['player'=>$s['player'],'hosted'=>$s['hosted_nights'],'won'=>$s['won_as_host'],'rate'=>$percent($s['host_win_rate']),'rate_raw'=>$s['host_win_rate'],'last_hosted'=>$s['last_hosted'],'events_since_hosting'=>$s['events_since_hosting']];
        }
    } elseif($q['table']==='major_summary') {
        foreach($front['major_summary'] as$m){$w=$m['wins_by_player'];uksort($w,fn($a,$b)=>($w[$b]<=>$w[$a])?:strcasecmp($a,$b));$frequent=[];foreach(array_slice($w,0,3,true)as$p=>$n)$frequent[]="$p ($n)";$results[]=['major_name'=>$m['major_name'],'nights'=>$m['nights'],'frequent_winners'=>implode(', ',$frequent)];}
    } elseif($q['table']==='recent_hosts') {
        foreach(array_reverse($nights) as$n)if($all||$n['season']===$season)$results[]=['date'=>DateTimeImmutable::createFromFormat('!m/d/Y',$n['date'])->format('Y-m-d'),'event'=>$n['is_major']==='YES'?($n['major_name']?:'Major Poker Night'):'Standard Poker Night','host'=>$n['host']===''?'—':str_replace('Mrs. Clay Matthews','Mrs. Clay',$n['host'])];
    } elseif($q['table']==='season_champions') {
        foreach((array)$front['season_champions'] as$s=>$p)$results[]=['season'=>(string)$s,'champion'=>$p];
    } else throw new GoptHistoryException('Unsupported standings table.');
    $requested=$q['players'];
    if(($q['major_name']??'')!=='') {
        if($q['table']!=='major_summary')throw new GoptHistoryException('Named-major filters on player statistics require a custom analysis.');
        $results=array_values(array_filter($results,fn($r)=>strcasecmp($r['major_name'],$q['major_name'])===0));
    }
    if($requested)$results=array_values(array_filter($results,fn($r)=>in_array($r['player']??$r['champion']??'',$requested,true)));
    $sort=$q['sort_by'];
    if($sort==='')$sort=match($q['table']){'host_stats'=>'hosted','hosting_drought'=>'events_since_hosting','attendance'=>'nights','major_summary'=>'major_name',default=>''};
    if($sort!=='') {
        if($results&&!array_key_exists($sort,$results[0]))throw new GoptHistoryException('That statistic does not belong to the selected standings table.');
        usort($results,function($a,$b)use($sort,$q){$x=$a[$sort.'_raw']??$a[$sort];$y=$b[$sort.'_raw']??$b[$sort];if($x===null||$y===null)return $x===$y?strcasecmp($a['player']??'',$b['player']??''):($x===null?1:-1);$cmp=is_numeric($x)&&is_numeric($y)?($x<=>$y):strcasecmp((string)$x,(string)$y);return ($q['descending']?-$cmp:$cmp)?:strcasecmp($a['player']??$a['major_name']??'',$b['player']??$b['major_name']??'');});
    } elseif($requested)usort($results,fn($a,$b)=>array_search($a['player']??$a['champion'],$requested,true)<=>array_search($b['player']??$b['champion'],$requested,true));
    $total=count($results);$limit=$q['limit'];
    if($limit&&$total>$limit){$end=$limit;if($q['include_ties']&&$sort!=='')while($end<$total&&($results[$end][$sort.'_raw']??$results[$end][$sort])===($results[$limit-1][$sort.'_raw']??$results[$limit-1][$sort]))$end++;$results=array_slice($results,0,$end);}
    $selected=[];
    foreach($results as$r){$entry=[];foreach($q['columns']as$c){if(in_array($c['key'],gopt_chat_standings_fields(),true)&&$c['key']!==$c['field'])throw new GoptHistoryException('A named statistic output key must use its matching source field.');if(!in_array($c['field'],gopt_chat_standings_fields(),true)||!array_key_exists($c['field'],$r)||!preg_match('/^[a-zA-Z][a-zA-Z0-9_ %()\/-]{0,40}$/',$c['key'])||isset($entry[$c['key']]))throw new GoptHistoryException('Unsupported standings output column.');$entry[$c['key']]=$r[$c['field']];}$selected[]=$entry;}
    return ['rows'=>$selected,'total_matching_rows'=>$total,'table'=>$q['table'],'season'=>$all?'All Time':$season,'projections_available'=>$front['projections_available']];
}
function gopt_chat_standings_filters(array $q,array $history): array {
    $latest=$history[count($history)-1]['content'];
    $context=preg_match('/\b(them|their|those|these|same players|him|her|his|hers|they|he|she)\b/i',$latest)?implode(' ',array_column($history,'content')):$latest;
    $context=str_replace('Mrs. Clay Matthews','Mrs. Clay',$context);
    $normalize=fn($text)=>trim(preg_replace('/[^\pL\pN$]+/u',' ',$text));
    $context=$normalize($context);
    $q['players']=array_values(array_filter(array_map('trim',$q['players']),fn($name)=>$name!==''&&preg_match('/(?<![\pL\pN])'.preg_quote($normalize($name),'/').'(?![\pL\pN])/iu',$context)));
    // A player question can legitimately combine published performance,
    // hosting and attendance columns; fetch them from one canonical profile.
    $profileFields=['player','points','crowns','bracelets','major_bracelets','balance','nights','majors','win_rate','hosted','won','rate','last_hosted','events_since_hosting','checks','accurate','accuracy'];
    $tableFields=['standings'=>['player','points','crowns','bracelets','major_bracelets','balance','nights','majors','win_rate'], 'host_stats'=>['player','hosted','won','rate','last_hosted','events_since_hosting'], 'attendance'=>['player','nights','majors','checks','accurate','accuracy']];
    $selected=array_column($q['columns'],'field');
    if(isset($tableFields[$q['table']])&&array_diff($selected,$tableFields[$q['table']])&&!array_diff($selected,$profileFields))$q['table']='player_stats';
    $assessment=preg_match('/\bhow good (?:is|are)\b|\b(?:assess|evaluate|assessment of)\b/i',$latest);
    if($assessment&&count($q['players'])===1&&$q['format']==='text') {
        $q['table']='player_stats';$q['sort_by']='';$q['limit']=1;
        $q['columns']=array_map(fn($field)=>['field'=>$field,'key'=>str_replace('_',' ',$field)],['player','points','bracelets','major_bracelets','nights','win_rate']);
    }
    // "Include all ties" extends the winning rank, not the entire table.
    if($q['limit']===0&&in_array($q['sort_by'],['points','crowns','bracelets','major_bracelets','balance','rate','hosted','won','win_rate','nights','majors','accuracy','checks','accurate','events_since_hosting'],true)
        &&preg_match('/\b(highest|lowest|most|least|best|worst|fewest)\b/i',$latest)
        &&!preg_match('/\b(list|show|give)\s+(all|every|each)\b/i',$latest)) {
        $q['limit']=1;$q['include_ties']=true;
    }
    $formatRequest='';
    foreach($history as$message)if($message['role']==='user'&&preg_match('/\bjson\b/i',$message['content']))$formatRequest=$message['content'];
    if($formatRequest==='')$q['format']='text';
    elseif(preg_match('/\bjson\s+array\b/i',$formatRequest))$q['format']='json_array';
    elseif(preg_match('/\bjson\s+object\b/i',$formatRequest))$q['format']='json_object';
    if($q['format']==='text') {
        $fields=array_column($q['columns'],'field');
        $denominators=[];
        if(in_array('rate',$fields,true))$denominators=['hosted'=>'hosted nights','won'=>'nights won as host'];
        if(in_array('win_rate',$fields,true))$denominators=['nights'=>'nights attended','bracelets'=>'night bracelets'];
        if(in_array('accuracy',$fields,true))$denominators=['checks'=>'projection checks','accurate'=>'accurate projections'];
        foreach($denominators as$field=>$key)if(!in_array($field,$fields,true))$q['columns'][]=['field'=>$field,'key'=>$key];
    }
    return $q;
}
function gopt_chat_player_assessment(array $rows, array $q): string {
    $query=['table'=>'standings','season'=>$q['season'],'major_name'=>'','players'=>[],'sort_by'=>'','descending'=>false,'limit'=>0,'include_ties'=>false,
        'columns'=>array_map(fn($f)=>['field'=>$f,'key'=>$f],['player','points','bracelets','major_bracelets','nights']),'format'=>'text'];
    $field=gopt_chat_standings_query($rows,$query)['rows'];
    $matches=array_values(array_filter($field,fn($r)=>$r['player']===$q['players'][0]));
    if(!$matches)return 'No published standings records match that player or season.';
    $p=$matches[0];$count=count($field);$attendances=array_sum(array_column($field,'nights'));
    $rate=$p['nights']?100*$p['bracelets']/$p['nights']:0;
    $fieldRate=$attendances?100*array_sum(array_column($field,'bracelets'))/$attendances:0;
    $average=$p['nights']?$p['points']/$p['nights']:0;
    $fieldAverage=$attendances?array_sum(array_column($field,'points'))/$attendances:0;
    $rank=function($metric)use($field,$p){
        $higher=count(array_filter($field,fn($r)=>$r[$metric]>$p[$metric]));
        $tied=count(array_filter($field,fn($r)=>$r[$metric]===$p[$metric]))>1;
        return ($tied?'tied ':'').'#'.($higher+1);
    };
    $scope=$q['season']===''||$q['season']==='All Time'?'All Time':$q['season'];
    $comparison=abs($rate-$fieldRate)<0.000001?'matches':($rate>$fieldRate?'is above':'is below');
    $text=$p['player'].' compared with the '.$scope.' field ('.$count.' players):';
    $text.="\n\n".$p['bracelets'].' night bracelets, including '.$p['major_bracelets'].' major night bracelets: '.$rank('bracelets').' of '.$count.'. '.number_format($p['points'],2).' total points: '.$rank('points').' of '.$count.'.';
    $text.="\n\nBracelet win rate: ".number_format($rate,1).'% ('.$p['bracelets'].' wins in '.$p['nights'].' attended '.($p['nights']===1?'night':'nights').'), versus '.number_format($fieldRate,1).'% across the field. Their win rate '.$comparison.' the league benchmark.';
    $text.="\n\nPoints per attended night: ".number_format($average,2).' versus '.number_format($fieldAverage,2).' across the field. Attendance: '.$p['nights'].' '.($p['nights']===1?'night':'nights').', '.$rank('nights').' of '.$count.'.';
    if($p['nights']<5)$text.="\n\nThere is too little recorded history to make a reliable assessment of their playing strength. Treat the rates as a small-sample result, not an established level of performance.";
    else $text.="\n\nOn recorded results, ".($rate>$fieldRate?'they have won bracelets more often per appearance than the field':($rate<$fieldRate?'they have won bracelets less often per appearance than the field':'their bracelet wins per appearance match the field')).'. Total points and bracelets also reward attendance.';
    $text.="\n\nField benchmarks are weighted by player appearances (total bracelets or points divided by total attended player-nights). Points per night also depend on major attendance and historical scoring rules; this is a results comparison, not a definitive skill rating.";
    return $text;
}

function gopt_chat_standings(array $config,array $history,array $rows,string $policy,callable $model): array {
    $catalog=['players'=>array_values(array_unique(array_merge(...array_column($rows,'finishers')))),'seasons'=>array_values(array_unique(array_column($rows,'season')))];
    $instructions=$policy."\nSelect a read-only standings table query to answer the latest question. All numbers will be fetched and rendered by the server; do not calculate or answer. These tables exactly match the public pages. Catalog: ".json_encode($catalog).<<<'TEXT'

For a broad player assessment such as "How good is Stinky Pete?", use player_stats with the named player and performance columns player, points, bracelets, major_bracelets, nights, win_rate. Do not interpret a league player handle as a movie character. player_stats combines all published player performance, hosting and projection columns in one row; use it whenever a request mixes those groups. Use standings for points, night bracelets, major bracelets, crowns, balance and night win rates; season empty means All Time. Named seasons use EXACT catalog strings. For season point standings use sort_by="" to preserve official points/bracelets/last-event tiebreak order. All Time default order is bracelets descending. For a named statistic leaderboard use that statistic as sort_by and descending=true. For explicit player comparisons preserve requested player order with sort_by="". Wins default to night bracelets. Never select individual tournament wins here; those require analysis.
Host counts and host win percentages use host_stats (hosted,won,rate). Hosting drought uses hosting_drought, the exact displayed eligible players; default limit 5, sort events_since_hosting descending. Attendance/projection checks use attendance (nights,majors,checks,accurate,accuracy). Major Summary uses major_summary (major_name,nights,frequent_winners), alphabetical major_name ascending. major_name is an optional exact name filter ONLY for Major Summary; use empty string otherwise. frequent_winners is the page's text with its top three named winners and counts. Recent hosts use recent_hosts, empty sort to preserve newest-first date order, default limit 10. season_champions lists completed seasons with season/champion and excludes the current season; to count crowns use standings.crowns. Current season leaders are not yet crowned.
columns selects the requested fields ONLY, typically including player. Each column has field (from these documented names) and key (output field label). For text use clear descriptive labels such as "night bracelets", "major bracelets", "hosted nights", "host win %"; for requested JSON copy the user's key names exactly. All percentage fields (win_rate,rate,accuracy) are already rounded PERCENTAGE NUMBERS to one decimal as displayed, not fractions. A null rate means no qualifying denominator; do not substitute 0. Points are two-decimal nightly sums. crowns/balance exist only for All Time. For totals of an entire table, complex calculations, arbitrary filters, correlations or tournament-level questions use analysis instead of this table lookup route.
Limit 1 for highest/most even if the user says include all ties (include_ties extends that one winning rank). Never return the whole leaderboard for a highest/most question. Limit 3 for top three, 0 ONLY when every row is requested; max 50. include_ties=true for an unspecified highest/leader request or explicit ties. "Top three ranks including ties" means limit=3 and include_ties=true. When user requests exactly three rows use include_ties=false. Sort tied host counts by player name. For player questions with multiple statistics select all requested columns without a limit. Return format=text normally, json_array when user explicitly requests a JSON array, json_object when explicitly requesting one object (must return one row). JSON is an allowed data representation, not source code. Never change the topic because JSON was requested. Use empty players for no player filter; unknown player names can be retained so the server can explain absent records.
TEXT;
    $fields=gopt_chat_standings_fields();
    $conversation=implode(' ',array_column($history,'content'));
    // Do not offer a different win unit unless the conversation requests it.
    if(!preg_match('/crown|champion|balance|scales|👑|⚖/iu',$conversation))$fields=array_values(array_diff($fields,['crowns','balance','champion']));
    $schema=gopt_chat_standings_schema($fields);
    $queryConfig=array_replace($config,['model_temperature'=>0]);
    try {$q=$model($queryConfig,$instructions,$history,$schema,1400);}
    catch (JsonException|GoptHistoryException $e) {$q=$model($queryConfig,$instructions.'\nReturn only the bounded query object. Do not enumerate names for an unfiltered leaderboard.',$history,$schema,1400);}
    $q=gopt_chat_standings_filters($q,$history);
    try {$evidence=gopt_chat_standings_query($rows,$q);}
    catch(GoptHistoryException $e){
        // One bounded repair for an invalid table/column choice; never fabricate a value.
        $q=$model($queryConfig,$instructions.'\nThe server rejected your previous query: '.$e->getMessage().'. Correct the table/columns using the original question. Previous query: '.json_encode($q),$history,$schema,1400);
        $q=gopt_chat_standings_filters($q,$history);
        $evidence=gopt_chat_standings_query($rows,$q);
    }
    if(!$evidence['rows'])return ['in_scope'=>true,'answer'=>'No published standings records match that player or season. Please check the name or exact season label.'];
    if(in_array($q['table'],['attendance','player_stats'],true)&&!$evidence['projections_available']&&array_intersect(array_column($q['columns'],'field'),['checks','accurate','accuracy']))return ['in_scope'=>true,'answer'=>'The attendance projection source is temporarily unavailable; I cannot verify those projection statistics.'];
    if($q['format']==='json_object'&&count($evidence['rows'])!==1)throw new GoptHistoryException('Please request an array for multiple standings rows.');
    if($q['format']!=='text')$text=json_encode($q['format']==='json_object'?$evidence['rows'][0]:$evidence['rows'],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
    else {
        $paragraphs=[];
        foreach($evidence['rows']as$r){$parts=[];foreach($r as$label=>$value)$parts[]=$label.': '.($value===null?'unavailable (no qualifying records)':(is_float($value)?(in_array($label,['points','Points'],true)?number_format($value,2,'.',''):(string)$value):(string)$value));$paragraphs[]=implode(' · ',$parts);}
        $text=$evidence['season']." published standings\n\n".implode("\n\n",$paragraphs);
        if(count($evidence['rows'])<$evidence['total_matching_rows'])$text.="\n\nShowing ".count($evidence['rows']).' of '.$evidence['total_matching_rows'].' matching rows.';
    }
    if($q['format']==='text'&&count($q['players'])===1&&preg_match('/\bhow good (?:is|are)\b|\b(?:assess|evaluate|assessment of)\b/i',$history[count($history)-1]['content'])) {
        $text=gopt_chat_player_assessment($rows,$q);
    }
    if(strlen($text)>7000)throw new GoptHistoryException('Please request fewer standings rows or columns.');
    return ['in_scope'=>true,'answer'=>$text];
}
