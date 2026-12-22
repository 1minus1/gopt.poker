<?php
// Free check of the test version's data and tool flow; makes no AI calls.
require __DIR__ . '/chat-compare/lib.php';
function check($ok, $message) { if (!$ok) throw new RuntimeException($message); }
$root = sys_get_temp_dir() . '/gopt-compare-test-' . bin2hex(random_bytes(8));
mkdir($root, 0700);
putenv("GOPT_HISTORY_STORE_DIR=$root/history"); putenv("GOPT_MATRIX_STORE_DIR=$root/matrix"); putenv("GOPT_LIVE_RECORD_STORE_DIR=$root/live");
try {
    $rows = gopt_chat_rows(file_get_contents(gopt_site_root() . '/data/GOPTdatav2.csv'));
    $data = gopt_free_data($rows, []);
    $book = gopt_free_record_book($data, gopt_chat_rules());
    check(count($data['nights']) === count(gopt_chat_nights($rows)) && count($data['tournaments']) === count($rows), 'Complete history');
    foreach (gopt_chat_stats($rows) as $rank => $s) { // Sorted by points.
        check(str_contains($book, "\n{$s['player']} | " . number_format($s['points'], 2, '.', '') . ' | #' . ($rank + 1) . " | {$s['bracelets']} | {$s['major_bracelets']} | "), 'Official totals for ' . $s['player']);
        $won = count(array_filter($data['nights'], fn($n) => $n['winner'] === $s['player']));
        $points = array_sum(array_map(fn($n) => $n['points'][$s['player']] ?? 0, $data['nights']));
        check($won === $s['bracelets'] && abs($points - $s['points']) < 0.001, 'Night records add up to the totals for ' . $s['player']);
    }
    foreach (array_keys($data['season_standings']) as $season) check(str_contains($book, "SEASON $season OFFICIAL"), "Season $season");
    check(str_contains($book, 'order unknown'), 'Unknown legacy finishes stay unknown');

    $ask = fn($text) => [['role' => 'user', 'content' => $text]];
    $say = fn($text) => ['output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => $text]]]]];
    $call = fn($name) => ['output' => [['type' => 'function_call', 'name' => $name, 'arguments' => '{}']]];
    $config = array_replace(gopt_chat_config(), ['model' => 'gpt-6-luna']);
    $requests = [];
    $play = function (array $replies) use (&$requests) { $requests = []; return function ($c, $r) use (&$requests, &$replies) { $requests[] = $r; return array_shift($replies); }; };

    $result = gopt_free_answer($config, $ask('Who is best?'), $play([$say('**Siri**, for me.')]));
    check($result['answer'] === 'Siri, for me.' && !$result['used_python'] && count($requests) === 1, 'Simple answers take one call');
    check($requests[0]['reasoning'] === ['effort' => 'medium'] && !in_array('code_interpreter', array_column($requests[0]['tools'], 'type'), true), 'No sandbox unless asked for');

    $result = gopt_free_answer($config, $ask('Longest streak?'), $play([$call('run_python'), $say('Four.')]));
    check($result['used_python'] && $requests[1]['tools'][0]['type'] === 'code_interpreter' && $requests[0]['instructions'] === $requests[1]['instructions'], 'Python on request');
    $file = end($requests[1]['input'])['content'][0]['file_data'];
    [, $payload] = explode('zlib-base64,', base64_decode(explode('base64,', $file)[1]));
    check(count(json_decode(gzuncompress(base64_decode($payload)), true)['nights']) === count($data['nights']), 'Sandbox gets the complete history');

    $miley = fn() => ['answer' => 'A fact [1].', 'sources' => [['label' => '[1] Site', 'url' => 'https://example.com', 'external' => true, 'citation' => 1]]];
    $result = gopt_free_answer($config, $ask('Miley?'), $play([$call('search_miley'), $say('A fact [1].')]), $miley);
    check($result['sources'][0]['citation'] === 1 && count($requests) === 2, 'Miley Cyrus sources are kept');

    $broken = function () { throw new GoptHistoryException('No sources', 503); };
    $result = gopt_free_answer($config, $ask('Bracelets and weather?'), $play([$call('search_miley'), $say('31.')]), $broken);
    check($result['answer'] === '31.', 'A failed web search does not lose the answer');

    $result = gopt_free_answer(array_replace($config, ['model' => 'gpt-4.1-mini']), $ask('Long'), $play([$say(str_repeat('é', 5000))]));
    check(!isset($requests[0]['reasoning']) && strlen($result['answer']) <= 7000 && mb_check_encoding($result['answer'], 'UTF-8'), 'Older models and long answers');
    $usage = ['usage' => ['input_tokens' => 100000, 'output_tokens' => 1000, 'input_tokens_details' => ['cached_tokens' => 90000]], 'output' => [['type' => 'code_interpreter_call']]];
    check(abs(gopt_compare_cost('gpt-6-luna', $usage) - 0.0324) < 1e-9, 'Cost of a cached question that ran Python');
    echo 'PASS: record book matches official totals, tool flow, answer limits. Record book is ' . number_format(strlen($book)) . " bytes.\n";
} finally {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) { if ($f->isDir()) rmdir($f->getPathname()); else unlink($f->getPathname()); } rmdir($root);
}
