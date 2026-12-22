<?php
require_once __DIR__ . '/chat-free.php';
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$config = gopt_chat_config();
$ready = $config['enabled'] && $config['api_key'] !== '' && function_exists('curl_init') && class_exists('DOMDocument');
if ($method === 'GET') { gopt_send_json(200, ['available' => (bool)$ready]); exit; }
if ($method !== 'POST') { gopt_method_not_allowed(['GET', 'POST']); exit; }
$admitted = false;
// REMOTE_ADDR is deliberate: arbitrary client-supplied forwarded headers cannot bypass quotas.
$ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
try {
    if (!$ready) throw new GoptHistoryException('ChatGOPT is not available yet. Please check back soon.', 503);
    if (strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0])) !== 'application/json') throw new GoptHistoryException('Send a JSON question.', 415);
    if (($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') === 'cross-site') throw new GoptHistoryException('Please use ChatGOPT on this site.', 403);
    if (isset($_SERVER['HTTP_ORIGIN'])) {
        $origin = parse_url($_SERVER['HTTP_ORIGIN']);
        $scheme = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http';
        $expected = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? '');
        if (rtrim($_SERVER['HTTP_ORIGIN'], '/') !== $expected) throw new GoptHistoryException('Please use ChatGOPT on this site.', 403);
    }
    $raw = file_get_contents('php://input', false, null, 0, 64001);
    if (strlen($raw) > 64000) throw new GoptHistoryException('That conversation and Record draft are too long. Start a new chat.', 413);
    $body = json_decode($raw, true);
    $history = $body['messages'] ?? null;
    if (!is_array($history) || !array_is_list($history) || count($history) < 1 || count($history) > 9 || count($history) % 2 !== 1) throw new GoptHistoryException('Please send a question.');
    foreach ($history as $i => $message) {
        if (!is_array($message) || ($message['role'] ?? '') !== ($i % 2 === 0 ? 'user' : 'assistant') || !is_string($message['content'] ?? null) || trim($message['content']) === '' || strlen($message['content']) > ($i % 2 === 0 ? 2000 : 7000)) throw new GoptHistoryException('Please keep questions under 2,000 bytes and use a short conversation.');
        $history[$i] = ['role' => $message['role'], 'content' => $message['content']];
    }
    // The server snapshot is authoritative; a visitor cannot replace live results.
    $recordDraft = null;
    gopt_chat_admit($config, $ip); $admitted = true;
    // Consult the Matrix keeps its exact, server-computed answer.
    $summary = ($body['record_summary'] ?? false) === true;
    $classic = ($config['engine'] ?? 'free') === 'classic' || $summary || gopt_chat_matrix_command($history[count($history) - 1]['content']);
    $result = $classic ? gopt_chat_answer($config, $history, null, null, $recordDraft, $summary) : gopt_free_answer($config, $history);
    gopt_send_json(200, $result);
} catch (Throwable $error) {
    $status = $error instanceof GoptHistoryException ? $error->statusCode : 503;
    gopt_send_json($status, ['error' => $error instanceof GoptHistoryException ? $error->getMessage() : 'ChatGOPT is temporarily unavailable. Please try again later.']);
} finally {
    if ($admitted) { try { gopt_chat_release($config, $ip); } catch (Throwable $ignored) {} }
}
