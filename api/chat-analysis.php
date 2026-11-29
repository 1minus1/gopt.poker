<?php
// Composable, read-only history aggregation. No generated SQL or executable code.
function gopt_chat_analysis_schema(): array
{
    $enum = fn($values) => ['type' => 'string', 'enum' => $values];
    return gopt_chat_object([
        'unit' => $enum(['tournaments', 'nights']),
        'metric' => $enum(['wins', 'attendance', 'points', 'win_rate', 'average_points', 'average_finish', 'top_three', 'top_three_rate', 'event_count', 'average_attendees']),
        'group_by' => ['type' => 'array', 'items' => $enum(['player', 'weekday', 'season', 'year', 'month', 'month_of_year', 'date', 'major'])],
        'season' => ['type' => 'string'], 'since' => ['type' => 'string'], 'until' => ['type' => 'string'],
        'majors' => $enum(['all', 'yes', 'no']),
        'players' => ['type' => 'array', 'items' => ['type' => 'string']],
        'weekdays' => ['type' => 'array', 'items' => $enum(['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'])],
        'ranking' => $enum(['all', 'leaders', 'top', 'bottom']),
        'limit' => ['type' => 'integer'], 'minimum_sample' => ['type' => 'integer'],
    ]);
}

function gopt_chat_analyze(array $rows, array $q): array
{
    $schema = gopt_chat_analysis_schema();
    if (array_diff(array_keys($q), array_keys($schema['properties'])) || array_diff($schema['required'], array_keys($q))) throw new GoptHistoryException('Unsupported history analysis parameters.');
    foreach ($schema['properties'] as $key => $property) {
        $value = $q[$key];
        $valid = match ($property['type']) {
            'string' => is_string($value) && (!isset($property['enum']) || in_array($value, $property['enum'], true)),
            'integer' => is_int($value),
            'array' => is_array($value) && array_is_list($value) && count($value) <= 100,
            default => false,
        };
        if ($valid && $property['type'] === 'array') foreach ($value as $item) {
            if (!is_string($item) || (isset($property['items']['enum']) && !in_array($item, $property['items']['enum'], true))) $valid = false;
        }
        if (!$valid) throw new GoptHistoryException('Unsupported history analysis parameters.');
    }
    if (count($q['group_by']) > 3 || count(array_unique($q['group_by'])) !== count($q['group_by']) || $q['limit'] < 1 || $q['limit'] > 100 || $q['minimum_sample'] < 1 || $q['minimum_sample'] > 10000) throw new GoptHistoryException('Please narrow that history analysis.');
    foreach (['since', 'until'] as $key) if ($q[$key] !== '') {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $q[$key]);
        if (!$date || $date->format('Y-m-d') !== $q[$key]) throw new GoptHistoryException('Please specify valid dates.');
    }
    if ($q['since'] !== '' && $q['until'] !== '' && $q['since'] > $q['until']) throw new GoptHistoryException('The start date must precede the end date.');
    $known = array_unique(array_merge([], ...array_column($rows, 'finishers')));
    foreach ($q['players'] as $p) if (!in_array($p, $known, true)) throw new GoptHistoryException('That player is not in the current GOPT record.');
    $seasons = array_unique(array_column($rows, 'season'));
    if ($q['season'] !== '' && !in_array($q['season'], $seasons, true)) throw new GoptHistoryException('That season is not in the current GOPT record.');

    // Build complete nights before filtering majors; otherwise an event filter can change its winner.
    $events = $q['unit'] === 'nights' ? gopt_chat_nights($rows) : $rows;
    $groups = []; $eventCount = 0; $unknown = 0; $weekdays = [];
    foreach ($events as $event) {
        $date = $event['iso_date'] ?? DateTimeImmutable::createFromFormat('!m/d/Y', $event['date'])->format('Y-m-d');
        $dt = new DateTimeImmutable($date); $weekday = $dt->format('l');
        if (($q['season'] !== '' && $event['season'] !== $q['season']) || ($q['since'] !== '' && $date < $q['since']) || ($q['until'] !== '' && $date > $q['until']) || ($q['majors'] !== 'all' && $event['is_major'] !== ($q['majors'] === 'yes' ? 'YES' : 'NO')) || ($q['weekdays'] && !in_array($weekday, $q['weekdays'], true))) continue;
        $participants = $q['unit'] === 'nights' ? array_keys($event['players']) : $event['finishers'];
        if ($q['players'] && !array_intersect($q['players'], $participants)) continue;
        $eventCount++; $weekdays[$weekday] = ($weekdays[$weekday] ?? 0) + 1;
        $results = [];
        if ($q['unit'] === 'tournaments') foreach ($participants as $index => $player) {
            $results[] = ['player' => $player, 'points' => gopt_chat_points($event, $index + 1), 'win' => $index === 0, 'place' => $event['is_ordered'] === 'YES' || $index === 0 ? $index + 1 : null];
        }
        else {
            $ranked = array_values($event['players']);
            usort($ranked, fn($a, $b) => (round($b['points'], 2) <=> round($a['points'], 2)) ?: ($a['final_place'] <=> $b['final_place']));
            foreach ($ranked as $index => $result) {
                // Equal unresolved scores share a rank. Legacy nonwinner ordering stays unknown.
                $place = 1;
                if ($result['final_place'] === PHP_INT_MAX && $result['points'] === 0.0) $place = null;
                else foreach ($ranked as $other) if (round($other['points'], 2) > round($result['points'], 2) || (round($other['points'], 2) === round($result['points'], 2) && $other['final_place'] < $result['final_place'])) $place++;
                $results[] = ['player' => $result['player'], 'points' => round($result['points'], 2), 'win' => $event['winner'] === $result['player'], 'place' => $place];
            }
        }
        $eventMetric = in_array($q['metric'], ['event_count', 'average_attendees'], true) && !in_array('player', $q['group_by'], true);
        if ($eventMetric) $results = [['player' => '', 'points' => 0, 'win' => false, 'place' => null]];
        foreach ($results as $result) {
            if (!$eventMetric && $q['players'] && !in_array($result['player'], $q['players'], true)) continue;
            $dimensions = [];
            foreach ($q['group_by'] as $key) $dimensions[$key] = match ($key) {
                'player' => $result['player'], 'weekday' => $weekday, 'season' => $event['season'],
                'year' => $dt->format('Y'), 'month' => $dt->format('Y-m'), 'month_of_year' => $dt->format('m'),
                'date' => $date, 'major' => $event['is_major'] === 'YES' ? 'major' : 'standard',
            };
            $key = json_encode($dimensions);
            if (!isset($groups[$key])) $groups[$key] = ['group' => $dimensions, 'sample' => 0, 'sum' => 0.0, 'denominator' => 0, 'unknown_finishes' => 0];
            $g = &$groups[$key]; $g['sample']++;
            if (in_array($q['metric'], ['average_finish', 'top_three', 'top_three_rate'], true) && $result['place'] === null) { $g['unknown_finishes']++; $unknown++; unset($g); continue; }
            $g['denominator']++;
            $g['sum'] += match ($q['metric']) {
                'wins', 'win_rate' => $result['win'] ? 1 : 0,
                'points', 'average_points' => $result['points'],
                'average_finish' => $result['place'],
                'top_three', 'top_three_rate' => $result['place'] <= 3 ? 1 : 0,
                'average_attendees' => count($participants), default => 1,
            };
            unset($g);
        }
    }
    $entries = [];
    foreach ($groups as $g) {
        if ($g['sample'] < $q['minimum_sample'] || $g['denominator'] === 0) continue;
        $value = $g['sum'];
        if (in_array($q['metric'], ['win_rate', 'average_points', 'average_finish', 'top_three_rate', 'average_attendees'], true)) $value /= $g['denominator'];
        $entries[] = ['group' => $g['group'], 'value' => round($value, 6), 'sample' => $g['sample'], 'known_samples' => $g['denominator'], 'unknown_finishes' => $g['unknown_finishes']];
    }
    $buckets = [];
    foreach ($entries as $entry) {
        $partition = $entry['group']; if ($q['ranking'] !== 'all' && count($partition)) array_pop($partition);
        $buckets[json_encode($partition)][] = $entry;
    }
    ksort($buckets); $selected = [];
    foreach ($buckets as $bucket) {
        usort($bucket, fn($a, $b) => (($q['ranking'] === 'bottom' ? 1 : -1) * ($a['value'] <=> $b['value'])) ?: (json_encode($a['group']) <=> json_encode($b['group'])));
        if ($q['ranking'] === 'leaders') $bucket = array_values(array_filter($bucket, fn($e) => $e['value'] === $bucket[0]['value']));
        elseif ($q['ranking'] !== 'all' && count($bucket) > $q['limit']) {
            $cut = $bucket[$q['limit'] - 1]['value'];
            $bucket = array_values(array_filter($bucket, fn($e) => $q['ranking'] === 'bottom' ? $e['value'] <= $cut : $e['value'] >= $cut));
        }
        $selected = array_merge($selected, $bucket);
    }
    $available = count($selected); $cap = $q['ranking'] === 'all' ? $q['limit'] : 200;
    return ['query' => $q, 'events_considered' => $eventCount, 'events_by_weekday' => $weekdays, 'results' => array_slice($selected, 0, $cap), 'matching_groups' => count($entries), 'returned_groups' => min($available, $cap), 'truncated' => $available > $cap,
        'method' => 'Complete filtered history; tournament wins are first finishers, night wins are bracelets using official night scoring and tie breaking. Ranking is within each prefix of group_by, comparing its final dimension; ties are retained. Rates are fractions from 0 to 1. Unknown finishes are excluded only from finish-based metrics; known_samples gives their denominator. Nights are assembled before major filtering. No result is inferred for a weekday with no events.'];
}

function gopt_chat_render_analysis(array $evidence): string
{
    $sections = []; $bytes = 0;
    foreach ($evidence['analyses'] as $analysis) {
        $q = $analysis['query']; $night = $q['unit'] === 'nights';
        $label = match ($q['metric']) {
            'wins' => $night ? 'Night bracelets' : 'Tournament wins',
            'win_rate' => $night ? 'Night bracelet rate' : 'Tournament win rate',
            'points' => $night ? 'Night points' : 'Tournament points',
            'average_points' => 'Average points per ' . ($night ? 'night' : 'tournament'),
            'average_finish' => 'Average known ' . ($night ? 'night rank' : 'tournament finish'),
            'attendance' => 'Attendance (' . $q['unit'] . ')',
            'top_three' => 'Top-three finishes (' . $q['unit'] . ')',
            'top_three_rate' => 'Top-three rate (' . $q['unit'] . ')',
            'event_count' => 'Number of ' . $q['unit'],
            'average_attendees' => 'Average attendees per ' . ($night ? 'night' : 'tournament'),
        };
        $filters = [$q['season'] !== '' ? 'season ' . $q['season'] : 'all seasons'];
        if ($q['since'] !== '') $filters[] = 'since ' . $q['since'];
        if ($q['until'] !== '') $filters[] = 'through ' . $q['until'];
        if ($q['majors'] !== 'all') $filters[] = $q['majors'] === 'yes' ? 'major events' : 'standard events';
        if ($q['weekdays']) $filters[] = implode('/', $q['weekdays']);
        if ($q['players']) $filters[] = 'players: ' . implode(', ', $q['players']);
        $lines = [$label . ' — ' . implode(', ', $filters), 'Complete history scan: ' . $analysis['events_considered'] . ' ' . $q['unit'] . ' considered.'];
        if ($q['minimum_sample'] > 1) $lines[] = 'Minimum sample: ' . $q['minimum_sample'] . ' appearances.';
        $results = $analysis['results']; $weekdayOrder = array_flip(['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday']);
        if (in_array('weekday', $q['group_by'], true)) usort($results, fn($a, $b) => $weekdayOrder[$a['group']['weekday']] <=> $weekdayOrder[$b['group']['weekday']]);
        $omitted = false;
        foreach ($results as $r) {
            $name = implode(' — ', array_values($r['group'])) ?: 'Total';
            $rate = in_array($q['metric'], ['win_rate', 'top_three_rate'], true);
            $value = $rate ? number_format($r['value'] * 100, 2) . '%' : rtrim(rtrim(number_format($r['value'], 2, '.', ''), '0'), '.');
            $sample = in_array($q['metric'], ['event_count', 'average_attendees'], true) && !in_array('player', $q['group_by'], true) ? 'events' : 'appearances';
            $line = $name . ': ' . $value . ' (' . $r['known_samples'] . ' ' . $sample;
            if ($r['unknown_finishes']) $line .= '; ' . $r['unknown_finishes'] . ' unknown finishes excluded';
            $line .= ')';
            if ($bytes + strlen(implode("\n", $lines)) + strlen($line) > 5500) { $omitted = true; break; }
            $lines[] = $line;
        }
        if (!$results) $lines[] = 'No results match these filters and the minimum sample.';
        if (in_array('weekday', $q['group_by'], true) && !$q['weekdays']) {
            $empty = array_diff(array_keys($weekdayOrder), array_keys($analysis['events_by_weekday']));
            if ($empty) $lines[] = 'No recorded events on: ' . implode(', ', $empty) . '.';
        }
        if ($q['ranking'] !== 'all') $lines[] = 'Ranked within each group; all ties at the cutoff are included.';
        if ($omitted || $analysis['truncated']) $lines[] = 'The displayed list is shortened; narrow the question for the remaining results.';
        if (in_array($q['metric'], ['win_rate', 'top_three_rate'], true)) $lines[] = 'Rates use the displayed participation/known-finish denominator.';
        $section = implode("\n", $lines); $sections[] = $section; $bytes += strlen($section) + 2;
    }
    return implode("\n\n", $sections);
}
