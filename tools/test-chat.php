<?php
require __DIR__ . '/../api/chat-lib.php';
function check($ok, $message) { if (!$ok) throw new RuntimeException($message); }
function throws(callable $fn, int $status) { try { $fn(); } catch (GoptHistoryException $e) { check($e->statusCode === $status, 'Wrong error status'); return; } throw new RuntimeException('Expected rejection'); }
$root = sys_get_temp_dir() . '/gopt-chat-test-' . bin2hex(random_bytes(8));
mkdir($root, 0700);
putenv('GOPT_HISTORY_STORE_DIR=' . $root . '/history');
$config = array_replace(gopt_chat_config(), ['store_dir' => $root . '/chat', 'daily_tokens' => 100, 'monthly_tokens' => 150, 'ip_per_minute' => 2, 'ip_per_day' => 3]);
try {
    $rows = gopt_chat_rows(file_get_contents(gopt_site_root() . '/data/GOPTdatav2.csv'));
    check($rows[0]['iso_date'] === '2007-11-08', 'CSV dates parsed incorrectly');
    $q = ['kind' => 'stats', 'clarification' => '', 'season' => '', 'since' => '', 'until' => '', 'majors' => 'all', 'players' => [], 'target' => '', 'points_at_stake' => 20, 'scenario_major' => false];
    $stats = gopt_chat_calculate($rows, $q);
    check($stats['nights'] === 199, 'Expected canonical nights');
    $legacy = $rows[0]; check(gopt_chat_points($legacy, 1) === 40.0 && gopt_chat_points($legacy, 2) === 0.0, 'Legacy winner-only scoring');
    $ordered = ['is_ordered' => 'YES', 'is_major' => 'NO', 'points_at_stake' => 20, 'finishers' => ['Coach', 'Moe', 'Siri']];
    check(gopt_chat_points($ordered, 1) === 20.0 && gopt_chat_points($ordered, 2) === 10.0, 'Standard scoring');
    $ordered['is_major'] = 'YES'; $ordered['points_at_stake'] = 40;
    check(gopt_chat_points($ordered, 1) === 80.0, 'Major scoring');
    $q['kind'] = 'permutations'; $q['players'] = ['Coach', 'Moe', 'Siri']; $q['target'] = 'Coach'; $q['season'] = 'no-such-season';
    $perms = gopt_chat_calculate($rows, $q);
    check($perms['orders_tested'] === 6 && $perms['outright_lead_orders'] === 2, 'Exhaustive 3-player permutations');
    // A nonparticipant with a higher starting score must still block a lead.
    $fixture = [$ordered]; $fixture[0]['finishers'] = ['Andre', 'Coach', 'Moe', 'Siri']; $fixture[0]['season'] = 'test'; $fixture[0]['date'] = '1/1/2026'; $fixture[0]['iso_date'] = '2026-01-01'; $fixture[0]['tournament_number'] = 1; $fixture[0]['major_name'] = 'Test';
    $q['season'] = 'test'; $q['points_at_stake'] = 1;
    check(gopt_chat_calculate($fixture, $q)['outright_lead_orders'] === 0, 'Nonparticipants retained in scenario standings');
    $q['players'] = array_slice(array_values(array_unique(array_merge(...array_column($rows, 'finishers')))), 0, 9);
    throws(fn() => gopt_chat_calculate($rows, $q), 400);
    $q['kind'] = 'head_to_head'; $q['season'] = ''; $q['players'] = ['Coach', 'Moe'];
    $h = gopt_chat_calculate($rows, $q); check($h['unknown_order'] > 0, 'Unknown legacy places not invented');
    check(strpos(gopt_chat_rules(), 'not an adopted rule') !== false, 'Pending rules must remain marked');
    gopt_chat_admit($config, '127.0.0.1'); throws(fn() => gopt_chat_admit($config, '127.0.0.1'), 429);
    gopt_chat_release($config, '127.0.0.1'); gopt_chat_admit($config, '127.0.0.1'); gopt_chat_release($config, '127.0.0.1');
    throws(fn() => gopt_chat_admit($config, '127.0.0.1'), 429);
    $r = gopt_chat_reserve($config, 80); throws(fn() => gopt_chat_reserve($config, 30), 429);
    gopt_chat_reconcile($config, $r, 20); gopt_chat_reserve($config, 70);
    check(gopt_chat_state($config, fn(&$s) => $s['daily_tokens']) === 90, 'Actual usage reconciliation');
    check(strpos(file_get_contents($root . '/chat/state.json'), '127.0.0.1') === false, 'Raw IPs not logged');
    $unlimited = array_replace($config, ['daily_tokens'=>0, 'monthly_tokens'=>0, 'ip_per_minute'=>0, 'ip_per_day'=>0]);
    for ($i=0;$i<10;$i++) {gopt_chat_admit($unlimited,'127.0.0.2');gopt_chat_release($unlimited,'127.0.0.2');}
    gopt_chat_reserve($unlimited, 2000000); // Disabled caps must accept both previously exhausted counters and large reservations.
    $dailyLimited = array_replace($unlimited, ['ip_per_day'=>50]);
    for ($i=0;$i<50;$i++) {gopt_chat_admit($dailyLimited,'127.0.0.25');gopt_chat_release($dailyLimited,'127.0.0.25');}
    throws(fn()=>gopt_chat_admit($dailyLimited,'127.0.0.25'),429);
    gopt_chat_admit($dailyLimited,'127.0.0.26');gopt_chat_release($dailyLimited,'127.0.0.26');
    foreach ([
        'What is the average points per event attended for screech',
        'What are Screech points per night?',
        'Who has the highest mean points per event?',
        'What is the median points earned by Coach?',
    ] as $question) check(gopt_chat_standings_needs_analysis($question, []), 'Derived point statistic must not become a points lookup');
    foreach (['Who has the most points?', 'What is Junior host win rate?', 'Screech attendance projection accuracy', 'Coach night win percentage'] as $question)
        check(!gopt_chat_standings_needs_analysis($question, []), 'Published column remains a direct lookup');
    check(gopt_chat_standings_needs_analysis('What is their combined total?', ['requires_calculation'=>true]), 'Planner calculations cannot fall through to a single column');
    $calls = 0;
    $reject = function () use (&$calls) { $calls++; return ['kind' => 'reject']; };
    $result = gopt_chat_answer($config, [['role' => 'user', 'content' => 'Tell me about politics']], $reject);
    check($result['rejected'] && $calls === 1 && $result['answer'] === GOPT_CHAT_REFUSAL, 'Out-of-scope stops before answer generation');
    $calls=0;$mixed=function()use(&$calls){$calls++;return ['kind'=>'standings','out_of_scope_topics'=>['Paris weather']];};
    $result=gopt_chat_answer($config,[['role'=>'user','content'=>'Coach bracelets and Paris weather']],$mixed);
    check($result['rejected']&&$calls===1,'Any unrelated requested topic blocks a mixed request even if a GOPT route was selected');
    $q['kind'] = 'stats'; $q['players'] = []; $q['points_at_stake'] = 20;
    $calls = 0;
    $blocked = function () use (&$calls, $q) { $calls++; return $calls === 1 ? $q : ($calls === 2 ? ['in_scope' => true, 'answer' => 'Unrelated content'] : ['allow' => false]); };
    $result = gopt_chat_answer($config, [['role' => 'user', 'content' => 'Who has the most bracelets?']], $blocked);
    check($result['rejected'] && $calls === 3, 'Output gate must run before exposing draft');
    $calls = 0;
    $accepted = function () use (&$calls, $q) { $calls++; return $calls === 1 ? $q : ($calls === 2 ? ['in_scope' => true, 'answer' => 'Siri has 35 night bracelets.'] : ['allow' => true]); };
    $result = gopt_chat_answer($config, [['role' => 'user', 'content' => 'Who has the most bracelets?']], $accepted);
    check(!$result['rejected'] && $result['sources'][0]['url'] === 'data.html', 'Accepted response cites history');
    echo "PASS: scoring, dates, scenarios, exhaustive permutations, legacy uncertainty, quotas, scope routing, output gate.\n";
} finally {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) { if ($f->isDir()) rmdir($f->getPathname()); else unlink($f->getPathname()); } rmdir($root);
}
