<?php
// Read-only, bounded server calculations. Generated Python runs separately in the hosted sandbox.
function gopt_chat_rows(string $csv): array
{
    $raw = gopt_csv_rows($csv);
    $headers = array_shift($raw);
    $rows = [];
    foreach ($raw as $cells) {
        if (count($cells) < 10) continue;
        $row = array_combine($headers, array_pad(array_slice($cells, 0, count($headers)), count($headers), ''));
        $row['finishers'] = [];
        foreach ($headers as $key) {
            if (preg_match('/^finisher_\d+$/', $key) && trim($row[$key]) !== '') {
                $row['finishers'][] = str_replace('Mrs. Clay Matthews', 'Mrs. Clay', trim($row[$key]));
            }
        }
        $row['iso_date'] = DateTimeImmutable::createFromFormat('!m/d/Y', $row['date'])->format('Y-m-d');
        $rows[] = $row;
    }
    usort($rows, fn($a, $b) => [$a['iso_date'], $a['season'], (int)$a['tournament_number']] <=> [$b['iso_date'], $b['season'], (int)$b['tournament_number']]);
    return $rows;
}

function gopt_chat_points(array $row, int $place): float
{
    if ($row['is_ordered'] === 'NO') return $place === 1 ? ($row['is_major'] === 'YES' ? 80.0 : 40.0) : 0.0;
    $n = count($row['finishers']);
    if ($n < 2) return 0.0;
    return (float)$row['points_at_stake'] * ($n - $place) / (0.5 * $n - 0.5) / ($row['is_major'] === 'YES' ? 1 : 2);
}

function gopt_chat_nights(array $rows): array
{
    $nights = [];
    foreach ($rows as $row) {
        $key = $row['season'] . '|' . $row['iso_date'];
        if (!isset($nights[$key])) $nights[$key] = ['date' => $row['date'], 'season' => $row['season'], 'is_major' => 'NO', 'major_name' => '', 'host' => '', 'players' => [], 'tournaments' => []];
        $night = &$nights[$key];
        if ($night['host'] === '' && trim($row['host'] ?? '') !== '') $night['host'] = str_replace('Mrs. Clay Matthews', 'Mrs. Clay', trim($row['host']));
        if ($row['is_major'] === 'YES') { $night['is_major'] = 'YES'; $night['major_name'] = $row['major_name']; }
        $night['tournaments'][] = ['number' => (int)$row['tournament_number'], 'ordered' => $row['is_ordered'] === 'YES', 'finishers' => $row['finishers']];
        foreach ($row['finishers'] as $index => $player) {
            if (!isset($night['players'][$player])) $night['players'][$player] = ['player' => $player, 'points' => 0.0, 'final_place' => PHP_INT_MAX];
            $night['players'][$player]['points'] += gopt_chat_points($row, $index + 1);
            if ($row['is_ordered'] === 'YES' || $index === 0) $night['players'][$player]['final_place'] = $index + 1;
        }
        unset($night);
    }
    foreach ($nights as &$night) {
        $players = array_values($night['players']);
        usort($players, fn($a, $b) => (round($b['points'], 2) <=> round($a['points'], 2)) ?: ($a['final_place'] <=> $b['final_place']));
        $night['winner'] = $players[0]['player'] ?? '';
    }
    unset($night);
    return array_values($nights);
}

function gopt_chat_stats(array $rows): array
{
    $stats = [];
    foreach (gopt_chat_nights($rows) as $night) {
        foreach ($night['players'] as $player => $result) {
            if (!isset($stats[$player])) $stats[$player] = ['player' => $player, 'points' => 0.0, 'bracelets' => 0, 'major_bracelets' => 0, 'nights_attended' => 0];
            // The public standings sum the displayed (2-decimal) nightly totals.
            $stats[$player]['points'] += round($result['points'], 2);
            $stats[$player]['nights_attended']++;
            if ($night['winner'] === $player) {
                $stats[$player]['bracelets']++;
                if ($night['is_major'] === 'YES') $stats[$player]['major_bracelets']++;
            }
        }
    }
    foreach ($stats as &$s) { $s['points'] = round($s['points'], 6); $s['bracelet_rate'] = $s['bracelets'] / $s['nights_attended']; }
    unset($s);
    $stats = array_values($stats);
    usort($stats, fn($a, $b) => $b['points'] <=> $a['points']);
    return $stats;
}

function gopt_chat_filter(array $rows, array $q): array
{
    foreach (['since', 'until'] as $key) {
        if ($q[$key] !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $q[$key])) throw new GoptHistoryException('Please specify valid dates.');
    }
    return array_values(array_filter($rows, fn($r) =>
        ($q['season'] === '' || $r['season'] === $q['season']) &&
        ($q['since'] === '' || $r['iso_date'] >= $q['since']) &&
        ($q['until'] === '' || $r['iso_date'] <= $q['until']) &&
        ($q['majors'] === 'all' || $r['is_major'] === ($q['majors'] === 'yes' ? 'YES' : 'NO'))));
}

function gopt_chat_calculate(array $rows, array $q): array
{
    $filtered = gopt_chat_filter($rows, $q);
    $stats = gopt_chat_stats($filtered);
    $players = $q['players'];
    $known = array_unique(array_merge(...array_column($rows, 'finishers')));
    foreach ($players as $p) if (!in_array($p, $known, true)) throw new GoptHistoryException('That player is not in the current GOPT record.');
    $base = ['filters' => array_intersect_key($q, array_flip(['season', 'since', 'until', 'majors'])), 'tournaments' => count($filtered), 'nights' => count(gopt_chat_nights($filtered))];
    if ($q['kind'] === 'stats') return $base + ['stats' => array_values(array_filter($stats, fn($s) => !$players || in_array($s['player'], $players, true)))];
    if ($q['kind'] === 'history') {
        $nights = array_values(array_filter(gopt_chat_nights($filtered), fn($n) => !$players || !array_diff($players, array_keys($n['players']))));
        return $base + ['matching_nights' => count($nights), 'latest_nights' => array_slice(array_reverse($nights), 0, 25), 'note' => 'At most 25 latest matching nights; unordered tournament lists identify the winner only, other positions are unknown.'];
    }
    if ($q['kind'] === 'head_to_head') {
        if (count($players) !== 2) throw new GoptHistoryException('Please name two players for a head-to-head comparison.');
        [$a, $b] = $players; $aw = 0; $bw = 0; $ties = 0; $unknown = 0;
        foreach (gopt_chat_nights($filtered) as $night) {
            if (!isset($night['players'][$a], $night['players'][$b])) continue;
            $x = $night['players'][$a]; $y = $night['players'][$b];
            $cmp = (round($x['points'], 2) <=> round($y['points'], 2)) ?: ($y['final_place'] <=> $x['final_place']);
            if ($cmp > 0) $aw++; elseif ($cmp < 0) $bw++; elseif ($x['final_place'] === PHP_INT_MAX && $y['final_place'] === PHP_INT_MAX) $unknown++; else $ties++;
        }
        return $base + ['players' => $players, 'ahead_by_night' => [$a => $aw, $b => $bw], 'ties' => $ties, 'unknown_order' => $unknown, 'method' => 'Compare night points rounded to 2 decimals, then last known tournament place; do not infer unknown legacy finishes.'];
    }
    if (!in_array($q['kind'], ['scenario', 'permutations'], true)) throw new GoptHistoryException('Unsupported calculation.');
    if (count($players) < 2 || count($players) > 8 || count(array_unique($players)) !== count($players)) throw new GoptHistoryException('Scenarios need 2–8 distinct GOPT players.');
    if ($q['points_at_stake'] < 1 || $q['points_at_stake'] > 1000) throw new GoptHistoryException('Please specify points at stake between 1 and 1000.');
    if ($q['kind'] === 'permutations' && !in_array($q['target'], $players, true)) throw new GoptHistoryException('Please name a participating player whose lead to test.');
    $starting = array_column($stats, 'points', 'player');
    $evaluate = function ($order) use ($q, $starting) {
        $row = ['is_ordered' => 'YES', 'is_major' => $q['scenario_major'] ? 'YES' : 'NO', 'points_at_stake' => $q['points_at_stake'], 'finishers' => $order];
        $totals = [];
        // Preserve nonparticipants when deciding who leads the standings.
        foreach ($starting as $p => $points) $totals[$p] = ['player' => $p, 'starting_points' => $points, 'added_points' => 0.0, 'total_points' => $points];
        foreach ($order as $i => $p) {
            $added = gopt_chat_points($row, $i + 1);
            $totals[$p] = ['player' => $p, 'starting_points' => $starting[$p] ?? 0.0, 'added_points' => round($added, 6), 'total_points' => ($starting[$p] ?? 0.0) + $added];
        }
        return $totals;
    };
    if ($q['kind'] === 'scenario') return $base + ['finish_order' => $players, 'totals' => array_values($evaluate($players)), 'assumption' => 'One additional ordered tournament, using the specified filtered starting standings. Points ties remain ties.'];
    $tested = 0; $leads = 0; $ties = 0; $examples = [];
    $walk = function ($order, $remaining) use (&$walk, &$tested, &$leads, &$ties, &$examples, $evaluate, $q) {
        if ($remaining) { foreach ($remaining as $i => $p) { $rest = $remaining; unset($rest[$i]); $walk(array_merge($order, [$p]), array_values($rest)); } return; }
        $tested++; $totals = $evaluate($order); $target = round($totals[$q['target']]['total_points'], 2);
        $best = max(array_map(fn($r) => round($r['total_points'], 2), $totals));
        $leaders = count(array_filter($totals, fn($r) => round($r['total_points'], 2) === $best));
        if ($target === $best) {
            if ($leaders === 1) $leads++; else $ties++;
            if (count($examples) < 8) $examples[] = ['order' => $order, 'tied_lead' => $leaders > 1];
        }
    };
    $walk([], $players);
    return $base + ['target' => $q['target'], 'orders_tested' => $tested, 'outright_lead_orders' => $leads, 'tied_lead_orders' => $ties, 'examples' => $examples, 'assumption' => 'Exhaustive finish orders for one additional tournament; counts are possibilities, not predicted probabilities. All filtered standings players, including nonparticipants, are considered.'];
}
