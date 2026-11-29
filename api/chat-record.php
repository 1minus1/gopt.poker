<?php
function gopt_chat_record_draft($raw): ?array
{
    if ($raw === null) return null;
    $bad = fn() => new GoptHistoryException('The saved Record draft is invalid. Resume it in the Record tab and check the night details.');
    if (!is_array($raw) || !is_array($raw['details'] ?? null) || !is_array($raw['tournaments'] ?? null)) throw $bad();
    $d = $raw['details']; $roster = $d['roster'] ?? [];
    if (!is_array($roster) || !array_is_list($roster) || count($roster) < 2 || count($roster) > 20) throw $bad();
    foreach ($roster as &$p) { if (!is_string($p) || trim($p) === '' || strlen($p) > 100) throw $bad(); $p = str_replace('Mrs. Clay Matthews', 'Mrs. Clay', trim($p)); } unset($p);
    if (count(array_unique($roster)) !== count($roster)) throw $bad();
    $count = $d['tournamentCount'] ?? null; $points = $d['pointsAtStake'] ?? null;
    if (!is_int($count) || $count < 1 || $count > 10 || count($raw['tournaments']) !== $count || !array_is_list($raw['tournaments']) || !is_numeric($points) || !is_finite((float)$points) || $points <= 0 || $points > 10000 || !is_bool($d['isMajor'] ?? null)) throw $bad();
    $date = $raw['date'] ?? ''; $parsed = is_string($date) ? DateTimeImmutable::createFromFormat('!Y-m-d', $date) : false;
    if (!$parsed || $parsed->format('Y-m-d') !== $date) throw $bad();
    foreach (['season','host','majorName'] as $field) if (!is_string($d[$field] ?? '') || strlen($d[$field] ?? '') > 150) throw $bad();
    if (trim($d['season'] ?? '') === '') throw $bad();
    $tournaments = [];
    foreach ($raw['tournaments'] as $t) {
        $out = $t['outOrder'] ?? null;
        if (!is_array($out) || !array_is_list($out)) throw $bad();
        foreach ($out as &$p) {if (!is_string($p)) throw $bad();$p = str_replace('Mrs. Clay Matthews', 'Mrs. Clay', trim($p));}unset($p);
        if (count(array_unique($out)) !== count($out) || array_diff($out, $roster)) throw $bad();
        $tournaments[] = ['out_order' => $out, 'remaining' => array_values(array_diff($roster, $out))];
    }
    return ['date' => $date, 'season' => trim($d['season']), 'host' => trim($d['host'] ?? ''), 'major_name' => trim($d['majorName'] ?? ''), 'is_major' => $d['isMajor'], 'points_at_stake' => (float)$points, 'roster' => $roster, 'tournaments' => $tournaments,
        'saved_at' => is_string($raw['savedAt'] ?? null) ? substr($raw['savedAt'], 0, 40) : '', 'unpublished' => true];
}

function gopt_chat_record_winning_order(array $draft, array $baseline, array $points, string $target, int $rank, ?string $opponent = null, bool $ahead = true): ?array
{
    $t = $draft['tournaments'][count($draft['tournaments'])-1];$n=count($draft['roster']);$fixed=[];
    foreach($t['out_order'] as $i=>$p)$fixed[$p]=$n-$i;
    if(isset($fixed[$target])&&$fixed[$target]!==$rank)return null;
    if(in_array($rank,array_diff_key($fixed,[$target=>true]),true))return null;
    $fixed[$target]=$rank;$total=round($baseline[$target]+$points[$rank],2);$allowed=[];
    foreach($draft['roster'] as $p){
        if($p===$target)continue;
        $ranks=isset($fixed[$p])?[$fixed[$p]]:array_values(array_diff(range(1,$n),array_values($fixed)));
        $ranks=array_values(array_filter($ranks,function($r)use($p,$target,$rank,$total,$baseline,$points,$opponent,$ahead){
            $other=round($baseline[$p]+$points[$r],2);$beats=$total>$other||($total===$other&&$rank<$r);
            return $beats&&($p!==$opponent||($rank<$r)===$ahead);
        }));
        if(!$ranks)return null;
        if(!isset($fixed[$p]))$allowed[$p]=$ranks;
    }
    $owner=[];
    $assign=function($p,&$seen)use(&$assign,&$owner,$allowed){foreach($allowed[$p]as$r){if(isset($seen[$r]))continue;$seen[$r]=true;if(!isset($owner[$r])||$assign($owner[$r],$seen)){$owner[$r]=$p;return true;}}return false;};
    uasort($allowed,fn($a,$b)=>count($a)<=>count($b));
    foreach(array_keys($allowed)as$p){$seen=[];if(!$assign($p,$seen))return null;}
    foreach($fixed as$p=>$r)$owner[$r]=$p;ksort($owner);return array_values($owner);
}

function gopt_chat_record_final_analysis(array $draft, array $points, array $base): ?array
{
    $prior=[];$baseline=array_fill_keys($draft['roster'],0.0);
    foreach(array_slice($draft['tournaments'],0,-1)as$t){if(count($t['remaining'])>1)return null;$order=array_merge($t['remaining'],array_reverse($t['out_order']));$prior[]=$order;foreach($order as$i=>$p)$baseline[$p]+=$points[$i+1];}
    $last=$draft['tournaments'][count($draft['tournaments'])-1];$known=[];$n=count($draft['roster']);foreach($last['out_order']as$i=>$p)$known[$p]=$n-$i;
    $positions=[];$examples=[];$necessary=[];
    foreach($draft['roster']as$p){$ranks=isset($known[$p])?[$known[$p]]:range(1,count($last['remaining']));foreach($ranks as$r){$order=gopt_chat_record_winning_order($draft,$baseline,$points,$p,$r);if($order!==null){$positions[$p][]=$r;$examples[$p]??=array_merge($prior,[$order]);}}}
    $base['exact']=true;$base['possible_winners']=array_keys($positions);$base['clinched']=count($positions)===1?array_key_first($positions):null;$base['method']='Exact rank matching across every compatible final-tournament finish; not sampled.';$base['example_winning_orders']=$examples;
    if (count($draft['tournaments']) === 1) {
        // One tournament: the last player standing wins the bracelet. There
        // are no cross-tournament points combinations to explain.
        foreach ($positions as $p => $_) {
            $base['conditions'][$p] = $base['clinched'] === $p
                ? ['Has won the tournament and clinched the bracelet.']
                : ['Must win this tournament by being the last player remaining.'];
        }
        return $base;
    }
    foreach($positions as$p=>$ranks){
        if($base['clinched']===$p)continue;
        $base['conditions'][$p]=['Possible final-tournament places in winning completions: '.implode(', ',$ranks).'.'];
        foreach($draft['roster']as$q){if($q===$p)continue;
            // Ignore already fixed comparisons that cannot change in this draft.
            $pMin=min($ranks);$pMax=max($ranks);$qMin=$known[$q]??1;$qMax=$known[$q]??count($last['remaining']);
            if($pMax<$qMin||$pMin>$qMax)continue;
            $canWinBehind=false;foreach($ranks as$r)if(gopt_chat_record_winning_order($draft,$baseline,$points,$p,$r,$q,false)!==null){$canWinBehind=true;break;}
            if(!$canWinBehind)$necessary[$p][$q]=true;
        }
    }
    foreach($necessary as$p=>$others)foreach($others as$q=>$_){
        if(count($positions)===2&&isset($positions[$q])&&isset($necessary[$q][$p]))$base['conditions'][$p][]=$p.' wins the bracelet if and only if they finish ahead of '.$q.' in the final tournament.';
        else $base['conditions'][$p][]=$p.' must finish ahead of '.$q.' in the final tournament. This condition is necessary; other finishing results may also matter.';
    }
    return $base;
}

function gopt_chat_record_analysis(array $draft, int $limit = 100000): array
{
    $roster = $draft['roster']; $n = count($roster); $tournaments = $draft['tournaments'];
    $row = ['is_ordered'=>'YES', 'is_major'=>$draft['is_major']?'YES':'NO', 'points_at_stake'=>$draft['points_at_stake'], 'finishers'=>$roster];
    $points = [];for($rank=1;$rank<=$n;$rank++)$points[$rank]=gopt_chat_points($row,$rank);
    $min = array_fill_keys($roster,0.0);$max=$min;$finalMin=[];$finalMax=[];$combinations=1;
    foreach($tournaments as $index=>$t) {
        $k=count($t['remaining']);$factorial=1;for($i=2;$i<=$k;$i++){ $factorial*=$i;if($factorial>$limit)break; }
        $combinations=min($limit+1,$combinations*$factorial);
        $known=array_flip($t['out_order']);
        foreach($roster as $p){$lo=isset($known[$p])?$n-$known[$p]:1;$hi=isset($known[$p])?$lo:$k;$min[$p]+=$points[$hi];$max[$p]+=$points[$lo];if($index===count($tournaments)-1){$finalMin[$p]=$lo;$finalMax[$p]=$hi;}}
    }
    $possible=[];$clinched=null;
    foreach($roster as $p){$viable=true;foreach($roster as $q)if($q!==$p&&(round($max[$p],2)<round($min[$q],2)||(round($max[$p],2)===round($min[$q],2)&&$finalMin[$p]>$finalMax[$q])))$viable=false;if($viable)$possible[]=$p;}
    if(count($possible)===1)$clinched=$possible[0];
    $base=['draft'=>$draft,'exact'=>$combinations<=$limit,'possible_winners'=>$possible,'clinched'=>$clinched,'point_bounds'=>array_map(fn($p)=>['player'=>$p,'min'=>round($min[$p],2),'max'=>round($max[$p],2)],$roster),'conditions'=>[],'orders_tested'=>0];
    $finalAnalysis=gopt_chat_record_final_analysis($draft,$points,$base);
    if($finalAnalysis!==null)return $finalAnalysis;
    if($combinations>$limit){
        // With no eliminations recorded, each player can win every tournament.
        // This proves all are contenders without a factorial-sized search.
        if(!array_filter($tournaments,fn($t)=>count($t['out_order'])>0)){
            $base['exact']=true;$base['possible_winners']=$roster;$base['clinched']=null;
            $base['method']='Every player has a compatible completion winning every tournament.';
        } else {
            // Construct a legal winning completion for each player. A witness
            // proves possibility; failed construction never proves elimination.
            $witnesses=[];
            foreach($roster as$target){
                $totals=array_fill_keys($roster,0.0);$ranks=[];$orders=[];
                foreach($tournaments as$t){
                    $others=array_values(array_filter($t['remaining'],fn($p)=>$p!==$target));
                    usort($others,fn($a,$b)=>($totals[$a]<=>$totals[$b])?:strcmp($a,$b));
                    $order=array_merge(in_array($target,$t['remaining'],true)?[$target]:[],$others,array_reverse($t['out_order']));
                    foreach($order as$i=>$p){$totals[$p]+=$points[$i+1];$ranks[$p]=$i+1;}$orders[]=$order;
                }
                $winner=$roster;usort($winner,fn($a,$b)=>(round($totals[$b],2)<=>round($totals[$a],2))?:($ranks[$a]<=>$ranks[$b]));
                if($winner[0]===$target)$witnesses[$target]=$orders;
            }
            if(count($witnesses)===count($roster)){
                $base['exact']=true;$base['possible_winners']=$roster;$base['clinched']=null;
                $base['example_winning_orders']=$witnesses;
                $base['method']='Every player has a verified compatible winning completion; no eliminations are inferred from failed witness construction.';
            }
        }
        return $base;
    }
    $wins=array_fill_keys($roster,0);$examples=[];$ahead=[];$winningAhead=[];$positions=[];$winningPositions=[];$tested=0;
    $evaluate=function($orders)use(&$wins,&$examples,&$ahead,&$winningAhead,&$positions,&$winningPositions,&$tested,$points,$roster){
        $totals=array_fill_keys($roster,0.0);$ranks=[];
        foreach($orders as $order)foreach($order as $i=>$p){$totals[$p]+=$points[$i+1];$ranks[$p]=$i+1;}
        $ranking=$roster;usort($ranking,fn($a,$b)=>(round($totals[$b],2)<=>round($totals[$a],2))?:($ranks[$a]<=>$ranks[$b]));$winner=$ranking[0];$wins[$winner]++;$tested++;
        if(!isset($examples[$winner]))$examples[$winner]=$orders;
        foreach($roster as $p){$rank=$ranks[$p];$positions[$p][$rank]=($positions[$p][$rank]??0)+1;if($p===$winner)$winningPositions[$p][$rank]=($winningPositions[$p][$rank]??0)+1;
            foreach($roster as $q)if($q!==$p&&$ranks[$p]<$ranks[$q]){$ahead[$p][$q]=($ahead[$p][$q]??0)+1;if($p===$winner)$winningAhead[$p][$q]=($winningAhead[$p][$q]??0)+1;}}
    };
    $walk=function($index,$orders)use(&$walk,$tournaments,$evaluate){
        if($index===count($tournaments)){$evaluate($orders);return;}
        $t=$tournaments[$index];
        $permute=function($prefix,$remaining)use(&$permute,$index,$orders,$t,&$walk){if(!$remaining){$walk($index+1,array_merge($orders,[array_merge($prefix,array_reverse($t['out_order']))]));return;}foreach($remaining as $i=>$p){$rest=$remaining;unset($rest[$i]);$permute(array_merge($prefix,[$p]),array_values($rest));}};
        $permute([],$t['remaining']);
    };$walk(0,[]);
    $base['possible_winners']=array_values(array_filter($roster,fn($p)=>$wins[$p]>0));$base['clinched']=count($base['possible_winners'])===1?$base['possible_winners'][0]:null;$base['orders_tested']=$tested;$base['winning_completion_counts']=$wins;$base['example_winning_orders']=$examples;
    foreach($base['possible_winners'] as $p){
        if($wins[$p]===$tested)continue;
        $conditions=[];$winningRanks=array_keys($winningPositions[$p]??[]);sort($winningRanks);$conditions[]='Possible final-tournament places in winning completions: '.implode(', ',$winningRanks).'.';
        foreach($roster as $q)if($q!==$p&&($ahead[$p][$q]??0)>0&&$ahead[$p][$q]<$tested){$necessary=($winningAhead[$p][$q]??0)===$wins[$p];$sufficient=($winningAhead[$p][$q]??0)===$ahead[$p][$q];if($necessary&&$sufficient)$conditions[]=$p.' wins the bracelet if and only if they finish ahead of '.$q.' in the final tournament.';elseif($necessary)$conditions[]=$p.' must finish ahead of '.$q.' in the final tournament, but that alone is not sufficient.';elseif($sufficient)$conditions[]='Finishing ahead of '.$q.' in the final tournament guarantees the bracelet for '.$p.' (other winning orders may also exist).';}
        $base['conditions'][$p]=$conditions;
    }
    return $base;
}
