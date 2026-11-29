<?php
require __DIR__ . '/../api/chat-lib.php';
function verify($ok, $message) { if (!$ok) throw new RuntimeException($message); }
function invalid_query($rows, $q) { try { gopt_chat_analyze($rows, $q); } catch (GoptHistoryException $e) { return; } throw new RuntimeException('Invalid query was accepted'); }
$q = ['unit' => 'tournaments', 'metric' => 'wins', 'group_by' => ['weekday', 'player'], 'season' => '', 'since' => '', 'until' => '', 'majors' => 'all', 'players' => [], 'weekdays' => [], 'ranking' => 'leaders', 'limit' => 20, 'minimum_sample' => 1];
$row = fn($date, $n, $players, $ordered = 'YES') => ['date' => $date, 'iso_date' => DateTimeImmutable::createFromFormat('!m/d/Y', $date)->format('Y-m-d'), 'season' => '2026', 'tournament_number' => $n, 'finishers' => $players, 'is_ordered' => $ordered, 'is_major' => 'NO', 'major_name' => '', 'points_at_stake' => 20];
$rows = [$row('1/1/2026', 1, ['Coach', 'Moe', 'Siri']), $row('1/1/2026', 2, ['Moe', 'Coach', 'Siri']), $row('1/2/2026', 1, ['Siri', 'Coach', 'Moe'], 'NO'), $row('1/8/2026', 1, ['Coach', 'Moe', 'Siri'])];
$r = gopt_chat_analyze($rows, $q);
verify($r['events_considered'] === 4 && $r['events_by_weekday']['Thursday'] === 3, 'Full history/calendar grouping');
verify(count($r['results']) === 2, 'One tournament leader per weekday');
foreach ($r['results'] as $entry) if ($entry['group']['weekday'] === 'Thursday') verify($entry['group']['player'] === 'Coach' && $entry['value'] === 2.0, 'Tournament wins by weekday');
$q['unit'] = 'nights'; $r = gopt_chat_analyze($rows, $q);
verify($r['events_considered'] === 3 && count($r['results']) === 3, 'Night units and tied weekday leaders');
$thursday = array_values(array_filter($r['results'], fn($x) => $x['group']['weekday'] === 'Thursday'));
verify(array_column($thursday, 'value') === [1.0, 1.0], 'Ties retained');
$q['unit'] = 'tournaments'; $q['metric'] = 'win_rate'; $q['group_by'] = ['player']; $q['players'] = ['Coach'];
$r = gopt_chat_analyze($rows, $q)['results'][0]; verify($r['value'] === 0.5 && $r['sample'] === 4, 'Participation denominator');
$q['metric'] = 'average_finish'; $q['ranking'] = 'bottom';
$r = gopt_chat_analyze($rows, $q)['results'][0]; verify($r['known_samples'] === 3 && $r['unknown_finishes'] === 1 && $r['value'] === 1.333333, 'Unknown legacy finishes excluded');
$q['metric'] = 'event_count'; $q['group_by'] = ['weekday']; $q['players'] = []; $q['ranking'] = 'all';
verify(array_sum(array_column(gopt_chat_analyze($rows, $q)['results'], 'value')) === 4.0, 'Count events once, not per player');
$q['metric'] = 'average_attendees'; $q['group_by'] = [];
verify(gopt_chat_analyze($rows, $q)['results'][0]['value'] === 3.0, 'Average event size');
$q['weekdays'] = ['Sunday']; verify(gopt_chat_analyze($rows, $q)['results'] === [], 'No fabricated empty weekday winners');
$q['weekdays'] = []; $q['minimum_sample'] = 5; verify(gopt_chat_analyze($rows, $q)['results'] === [], 'Minimum sample enforced');
$q['minimum_sample'] = 1; $q['group_by'] = ['date']; $q['limit'] = 1;
verify(gopt_chat_analyze($rows, $q)['truncated'], 'Truncation disclosed');
$bad = $q; $bad['since'] = '2026-02-30'; invalid_query($rows, $bad);
$bad = $q; $bad['group_by'] = ['shell']; invalid_query($rows, $bad);
$bad = $q; $bad['sql'] = 'SELECT 1'; invalid_query($rows, $bad);
$bad = $q; $bad['limit'] = 0; invalid_query($rows, $bad);
$mixed = $rows; $mixed[1]['is_major'] = 'YES'; $mixed[1]['points_at_stake'] = 40;
$q = array_replace($q, ['unit' => 'nights', 'metric' => 'points', 'group_by' => ['player'], 'majors' => 'yes', 'players' => ['Moe'], 'limit' => 20]);
verify(gopt_chat_analyze($mixed, $q)['results'][0]['value'] === 90.0, 'Major filter preserves complete night points');

$all = gopt_chat_rows(file_get_contents(gopt_site_root() . '/data/GOPTdatav2.csv'));
$q = array_replace($q, ['majors' => 'all', 'players' => [], 'ranking' => 'all', 'limit' => 100]);
$actual = [];
foreach (gopt_chat_analyze($all, $q)['results'] as $r) $actual[$r['group']['player']] = $r['value'];
foreach (gopt_chat_stats($all) as $s) verify(abs($actual[$s['player']] - $s['points']) < 0.00001, 'All-time night points parity: ' . $s['player']);

$request = function ($config, $body) use ($q) {
    verify($body['tool_choice'] === 'required', 'Analysis requires tools');
    return ['output' => [['type' => 'function_call', 'name' => 'analyze_gopt_history', 'arguments' => json_encode($q)]]];
};
$evidence = gopt_chat_analysis_evidence([], [['role' => 'user', 'content' => 'GOPT points']], $all, 'GOPT only.', [], $request);
verify(count($evidence['analyses']) === 1 && $evidence['analyses'][0]['events_considered'] === count(gopt_chat_nights($all)), 'Tool calls execute over full snapshot');
$winQuery = array_replace($q, ['metric' => 'wins', 'group_by' => ['weekday', 'player'], 'ranking' => 'leaders']);
$oneUnit = fn() => ['output' => [['type' => 'function_call', 'name' => 'analyze_gopt_history', 'arguments' => json_encode($winQuery)]]];
$both = gopt_chat_analysis_evidence([], [], $all, '', [], $oneUnit, 'both');
verify(array_column(array_column($both['analyses'], 'query'), 'unit') === ['nights', 'tournaments'], 'Explicit requests for both win units retain both');
$display = gopt_chat_render_analysis($both);
verify(str_contains($display, 'Night bracelets') && str_contains($display, 'Tournament wins'), 'Both units reach the displayed answer');
verify(strpos($display, 'Monday') < strpos($display, 'Tuesday') && strpos($display, 'Tuesday') < strpos($display, 'Wednesday'), 'Calendar order in the answer');
try {
    gopt_chat_analysis_evidence([], [], $all, '', [], fn() => ['output' => array_fill(0, 4, ['type' => 'function_call'])]);
    throw new RuntimeException('Excessive tool calls accepted');
} catch (GoptHistoryException $e) {}
echo "PASS: weekday leaders, ties, rates, averages, full-history points, filters, unknown finishes, bounds and actual tool dispatch.\n";
