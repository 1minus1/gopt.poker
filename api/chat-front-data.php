<?php
require_once __DIR__ . '/matrix-lib.php';

// Public front-page data only. No matrix management fields or credentials.
function gopt_chat_front_data(array $rows, array $nights, ?array $matrices = null): array
{
    $available = true;
    if ($matrices === null) {
        try { $matrices = gopt_with_matrix_lock(false, fn() => gopt_sort_matrices(gopt_read_matrix_store()))['matrices']; }
        catch (Throwable $e) { $matrices = []; $available = false; }
    }
    $projections = [];
    foreach ($matrices as $matrix) {
        $date = gopt_get_delta_locked_date_id($matrix);
        if (!$date) continue;
        $updated = $matrix['updatedAt'] ?: ($matrix['createdAt'] ?? '');
        if (isset($projections[$date]) && strcmp($updated, $projections[$date]['updated_at']) <= 0) continue;
        $statuses = [];
        foreach ($matrix['responses'] ?? [] as $player => $dates) {
            $status = gopt_normalize_matrix_status(trim((string)($dates[$date] ?? '')));
            if ($status !== '' && gopt_status_is_valid($status)) $statuses[$player] = $status;
        }
        $projections[$date] = ['matrix_name' => $matrix['name'] ?? 'Matrix', 'updated_at' => $updated, 'responses' => (object)$statuses];
    }
    $stats = [];
    foreach (gopt_chat_stats($rows) as $s) $stats[$s['player']] = $s + ['major_nights_attended' => 0, 'season_championships' => 0, 'hosted_nights' => 0, 'won_as_host' => 0, 'last_hosted' => null, 'events_since_hosting' => count($nights), 'projection_checks' => 0, 'accurate_projections' => 0];
    $majorSummary = []; $seasons = []; $latest = [];
    foreach ($nights as $index => $night) {
        $date = DateTimeImmutable::createFromFormat('!m/d/Y', $night['date'])->format('Y-m-d');
        $season = $night['season'];
        foreach ($night['players'] as $player => $result) {
            if ($night['is_major'] === 'YES') $stats[$player]['major_nights_attended']++;
            if (!isset($seasons[$season][$player])) $seasons[$season][$player] = ['player' => $player, 'points' => 0.0, 'bracelets' => 0, 'major_bracelets' => 0, 'nights_attended' => 0, 'major_nights_attended' => 0, 'last_event_rank' => PHP_INT_MAX];
            $seasons[$season][$player]['points'] += round($result['points'], 2);
            $seasons[$season][$player]['nights_attended']++;
            if ($night['is_major'] === 'YES') $seasons[$season][$player]['major_nights_attended']++;
            if ($night['winner'] === $player) {
                $seasons[$season][$player]['bracelets']++;
                if ($night['is_major'] === 'YES') $seasons[$season][$player]['major_bracelets']++;
            }
        }
        $latest[$season] = $night;
        $host = str_replace('Mrs. Clay Matthews', 'Mrs. Clay', trim($night['host'] ?? ''));
        if (isset($stats[$host])) {
            $stats[$host]['hosted_nights']++;
            if ($night['winner'] === $host) $stats[$host]['won_as_host']++;
            $stats[$host]['last_hosted'] = $date;
            $stats[$host]['events_since_hosting'] = count($nights) - ($index + 1);
        }
        if ($night['is_major'] === 'YES' && $night['major_name'] !== '') {
            $name = $night['major_name'];
            if (!isset($majorSummary[$name])) $majorSummary[$name] = ['major_name' => $name, 'nights' => 0, 'wins_by_player' => []];
            $majorSummary[$name]['nights']++;
            $majorSummary[$name]['wins_by_player'][$night['winner']] = ($majorSummary[$name]['wins_by_player'][$night['winner']] ?? 0) + 1;
        }
        foreach ((array)($projections[$date]['responses'] ?? []) as $player => $status) {
            $attended = isset($night['players'][$player]);
            if (!isset($stats[$player])) $stats[$player] = ['player' => $player, 'projection_checks' => 0, 'accurate_projections' => 0];
            $stats[$player]['projection_checks']++;
            if (in_array($status, $attended ? ['DOUBTFUL', 'PROBABLE'] : ['OUT', 'QUESTIONABLE', 'DOUBTFUL'], true)) $stats[$player]['accurate_projections']++;
        }
    }
    $champions = []; $seasonStandings = [];
    foreach ($seasons as $season => $players) {
        foreach ($latest[$season]['players'] as $player => $result) $players[$player]['last_event_rank'] = $result['final_place'];
        $ranking = array_values($players);
        usort($ranking, fn($a, $b) => (round($b['points'], 2) <=> round($a['points'], 2)) ?: ($b['bracelets'] <=> $a['bracelets']) ?: ($a['last_event_rank'] <=> $b['last_event_rank']) ?: strcasecmp($a['player'], $b['player']));
        foreach ($ranking as &$entry) {
            $entry['points'] = round($entry['points'], 2);
            $entry['bracelet_rate'] = $entry['bracelets'] / $entry['nights_attended'];
        }
        unset($entry);
        $seasonStandings[(string)$season] = $ranking;
        if ((string)$season !== date('Y')) {
            $champions[(string)$season] = $ranking[0]['player'];
            $stats[$ranking[0]['player']]['season_championships']++;
        }
    }
    foreach ($stats as &$s) {
        $s['projection_accuracy'] = $s['projection_checks'] ? $s['accurate_projections'] / $s['projection_checks'] : null;
        if (!isset($s['points'])) continue; // Projection-only participants appear only in attendance.
        $s['non_major_bracelets'] = $s['bracelets'] - $s['major_bracelets'];
        $s['balance_stat'] = $s['non_major_bracelets'] + 2 * $s['major_bracelets'] + 2 * $s['season_championships'];
        $s['host_win_rate'] = $s['hosted_nights'] ? $s['won_as_host'] / $s['hosted_nights'] : null;
    }
    unset($s);
    return ['player_stats' => array_values($stats), 'season_standings' => (object)$seasonStandings, 'season_champions' => (object)$champions, 'major_summary' => array_values($majorSummary), 'attendance_projections' => (object)$projections, 'projections_available' => $available,
        'hosting_drought_display_exclusions' => ['Norman', 'Princess Peach', 'Stinky Pete']];
}
