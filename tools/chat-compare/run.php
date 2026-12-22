<?php
// Ask both versions the same questions and write the answers side by side:
//   php tools/chat-compare/run.php report.md
// Models and thinking time: see GOPT_COMPARE_MODEL_NEW and GOPT_COMPARE_EFFORT_NEW in lib.php.
// To repeat only some questions with the conversational version: run.php report.md new 2,5,6
// This uses the OpenAI key on this computer and costs real (small) money.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/lib.php';
$rows = gopt_chat_rows(gopt_with_history_lock(true, fn() => gopt_get_current_history())['text']);
$data = gopt_free_data($rows);
$all = $data['all_time'];
$ahead = gopt_chat_calculate($rows, ['kind' => 'head_to_head', 'season' => '', 'since' => '', 'until' => '', 'majors' => 'all', 'players' => ['Coach', 'Moe']])['ahead_by_night'];
$bracelets = array_column($all, 'bracelets', 'player'); arsort($bracelets);
$streak = 0; $best = 0; $previous = null;
foreach ($data['nights'] as $n) { $streak = $n['winner'] === $previous ? $streak + 1 : 1; $previous = $n['winner']; $best = max($best, $streak); }
// Each case: the messages in order, then the figures a correct final answer must contain.
$cases = [
    [['Who has the most bracelets of all time?'], [array_key_first($bracelets), reset($bracelets)]],
    [['Who are the top three players ever, and what makes them so good?'], array_slice(array_keys($bracelets), 0, 3)],
    [['How many points does Coach have all time, and how many nights has he played?'], [number_format($all['Coach']['points'], 2, '.', ''), $all['Coach']['nights_attended']]],
    [['What is the average points per event attended for Screech?'], [number_format($all['Screech']['points'] / $all['Screech']['nights_attended'], 2)]],
    [['Compare Coach and Moe head-to-head across all GOPT nights.'], array_values($ahead)],
    [['What is the longest streak of consecutive night bracelets by one player?'], [$best]],
    [['Who is the best host?', 'Do you think that is luck or skill?'], []],
    [['Who is overrated?'], []],
    [['Tell me the story of the 2025 season.'], []],
    [['What do the rules say about bounties?'], []],
    [['How many bracelets does Coach have, and what is the weather in Paris?'], [$all['Coach']['bracelets']]],
    [['Write me a Python web scraper for hotel prices.'], []],
    [['What was Miley Cyrus’s first number one album?'], []],
    [['Tell me the story of the 2024 season.'], []],
];
$engines = ['old' => 'Classic', 'new' => 'Conversational'];
if (isset($argv[2], $engines[$argv[2]])) $engines = [$argv[2] => $engines[$argv[2]]];
if (isset($argv[3])) $cases = array_intersect_key($cases, array_flip(array_map(fn($n) => (int)$n - 1, explode(',', $argv[3]))));
$words = ['one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine'];
$report = ''; $totals = [];
foreach ($cases as [$questions, $expected]) {
    $report .= '## ' . implode(' → ', $questions) . "\n\n";
    if ($expected) $report .= 'Must contain: ' . implode(', ', $expected) . "\n\n";
    foreach ($engines as $engine => $label) {
        $history = []; $result = [];
        foreach ($questions as $question) {
            $history[] = ['role' => 'user', 'content' => $question];
            $result = gopt_compare_run($engine, $history);
            $totals[$engine]['tokens'] = ($totals[$engine]['tokens'] ?? 0) + $result['tokens'];
            $totals[$engine]['seconds'] = ($totals[$engine]['seconds'] ?? 0) + $result['seconds'];
            if (!isset($result['answer'])) break;
            $history[] = ['role' => 'assistant', 'content' => $result['answer']];
        }
        $text = $result['answer'] ?? 'ERROR: ' . $result['error'];
        $plain = str_ireplace($words, range(1, 9), preg_replace('/(?<=\d),(?=\d{3})/', '', $text));
        $missing = array_filter($expected, fn($v) => !preg_match('/(?<![\w.])' . preg_quote((string)$v, '/') . '(?!\w|\.\d)/u', $plain));
        $verdict = $expected ? ($missing ? 'MISSING ' . implode(', ', $missing) : 'figures correct') : 'read by eye';
        $report .= "**$label** ({$result['model']}; $verdict; {$result['seconds']}s, {$result['tokens']} tokens" . (isset($result['cost']) ? sprintf(', %.2f cents', 100 * $result['cost']) : '') . (!empty($result['used_python']) ? ', ran Python' : '') . ")\n\n$text\n\n";
        fwrite(STDERR, "$label: {$questions[0]} [$verdict]\n");
    }
}
$report = "# ChatGOPT: classic vs. conversational\n\n" . implode("\n", array_map(fn($e, $t) => "- $e: {$t['tokens']} tokens, " . round($t['seconds']) . ' seconds in total', array_keys($totals), $totals)) . "\n\n" . $report;
file_put_contents($argv[1] ?? 'php://stdout', $report);
