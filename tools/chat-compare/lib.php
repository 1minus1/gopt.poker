<?php
require_once __DIR__ . '/engine.php';

/** Run one question through the current ("old") or test ("new") ChatGOPT. */
function gopt_compare_run(string $engine, array $history): array
{
    // Separate counters keep test questions out of the site's own usage records.
    $config = array_replace(gopt_chat_config(), ['store_dir' => sys_get_temp_dir() . '/gopt-chat-compare-' . $engine, 'daily_tokens' => 0, 'monthly_tokens' => 0]);
    // Optional: GOPT_COMPARE_MODEL_OLD and GOPT_COMPARE_MODEL_NEW pick a model for each version.
    $config['model'] = getenv('GOPT_COMPARE_MODEL_' . strtoupper($engine)) ?: $config['model'];
    if ($config['api_key'] === '') return ['error' => 'No OpenAI key is installed on this computer. Run tools/setup-chatgopt-key.py first.', 'seconds' => 0, 'tokens' => 0, 'model' => $config['model']];
    $tokens = fn() => gopt_chat_state($config, fn(&$state) => $state['monthly_tokens']);
    $before = $tokens(); $start = microtime(true);
    try { $result = $engine === 'new' ? gopt_free_answer($config, $history) : gopt_chat_answer($config, $history); }
    catch (Throwable $e) { $result = ['error' => $e instanceof GoptHistoryException ? $e->getMessage() : 'The request failed (' . get_class($e) . ').']; }
    return $result + ['seconds' => round(microtime(true) - $start, 1), 'tokens' => $tokens() - $before, 'model' => $config['model']];
}
