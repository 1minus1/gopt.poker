<?php
require_once __DIR__ . '/../../api/chat-free.php';

// OpenAI's standard prices on 2026-12-21, in dollars per million tokens: input, cached input, cache write, output.
const GOPT_COMPARE_PRICES = ['gpt-6-luna' => [0.10, 0.01, 0.125, 0.50], 'gpt-6.1-terra' => [1.00, 0.05, 1.25, 5.00], 'gpt-6.2-sol' => [2.00, 0.10, 2.50, 10.00]];
const GOPT_COMPARE_SANDBOX = 0.03;

function gopt_compare_cost(string $model, array $response): ?float
{
    if (!isset(GOPT_COMPARE_PRICES[$model], $response['usage']['input_tokens'])) return null;
    [$input, $cached, $write, $output] = GOPT_COMPARE_PRICES[$model];
    $u = $response['usage']; $d = $u['input_tokens_details'] ?? [];
    $read = $d['cached_tokens'] ?? 0; $written = $d['cache_write_tokens'] ?? 0;
    $dollars = (($u['input_tokens'] - $read - $written) * $input + $read * $cached + $written * $write + $u['output_tokens'] * $output) / 1e6;
    return $dollars + (in_array('code_interpreter_call', array_column($response['output'] ?? [], 'type'), true) ? GOPT_COMPARE_SANDBOX : 0);
}

/** Run one question through the classic ("old") or conversational ("new") ChatGOPT. */
function gopt_compare_run(string $engine, array $history): array
{
    // Separate counters keep test questions out of the site's own usage records.
    $config = array_replace(gopt_chat_config(), ['store_dir' => sys_get_temp_dir() . '/gopt-chat-compare-' . $engine . '-' . getmypid(), 'daily_tokens' => 0, 'monthly_tokens' => 0]);
    // Optional: GOPT_COMPARE_MODEL_OLD and GOPT_COMPARE_MODEL_NEW pick a model for each version.
    if ($engine === 'new') $config['model'] = $config['free_model'] ?? 'gpt-6.1-terra';
    $config['model'] = $config['free_model'] = getenv('GOPT_COMPARE_MODEL_' . strtoupper($engine)) ?: $config['model'];
    // GOPT_COMPARE_EFFORT_NEW (or _OLD) sets how long a reasoning model thinks: low, medium or high.
    $effort = getenv('GOPT_COMPARE_EFFORT_' . strtoupper($engine));
    if ($effort) $config['reasoning_effort'] = $config['free_reasoning_effort'] = $effort;
    if ($config['api_key'] === '') return ['error' => 'No OpenAI key is installed on this computer. Run tools/setup-chatgopt-key.py first.', 'seconds' => 0, 'tokens' => 0, 'model' => $config['model']];
    $tokens = fn() => gopt_chat_state($config, fn(&$state) => $state['monthly_tokens']);
    // Only the conversational version reports dollars; its web searches are not included.
    $cost = $engine === 'new' ? 0.0 : null;
    $request = function (array $config, array $body) use (&$cost) {
        $response = gopt_chat_response($config, $body);
        $dollars = gopt_compare_cost($config['model'], $response);
        $cost = $cost === null || $dollars === null ? null : $cost + $dollars;
        return $response;
    };
    $before = $tokens(); $start = microtime(true);
    try { $result = $engine === 'new' ? gopt_free_answer($config, $history, $request) : gopt_chat_answer($config, $history); }
    catch (Throwable $e) { $result = ['error' => $e instanceof GoptHistoryException ? $e->getMessage() : 'The request failed (' . get_class($e) . ').']; }
    return $result + ['seconds' => round(microtime(true) - $start, 1), 'tokens' => $tokens() - $before, 'model' => $config['model'] . ($effort ? " $effort" : ''), 'cost' => $cost];
}
