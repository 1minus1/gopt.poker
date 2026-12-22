<?php
// Side-by-side test page for this computer only; it is never deployed. From the site folder:
//   PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8018 tools/chat-compare/server.php
// Then open http://127.0.0.1:8018/
if (PHP_SAPI !== 'cli-server' || !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) { http_response_code(404); exit; }
require __DIR__ . '/lib.php';
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($path === '/') { header('Content-Type: text/html; charset=UTF-8'); readfile(__DIR__ . '/page.html'); return true; }
if (in_array($path, ['/styles.css', '/chat.css'], true)) { header('Content-Type: text/css'); readfile(gopt_site_root() . $path); return true; }
if ($path !== '/ask' || $_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(404); return true; }
// A JSON body cannot be sent here by another website without permission.
if (strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0])) !== 'application/json') { http_response_code(415); return true; }
set_time_limit(300);
$body = json_decode(file_get_contents('php://input'), true);
$messages = $body['messages'] ?? null;
if (!in_array($body['engine'] ?? '', ['old', 'new'], true) || !is_array($messages) || !array_is_list($messages) || count($messages) % 2 !== 1) { gopt_send_json(400, ['error' => 'Please send a question.']); return true; }
foreach ($messages as $i => $m) if (($m['role'] ?? '') !== ($i % 2 ? 'assistant' : 'user') || !is_string($m['content'] ?? null) || strlen($m['content']) > 7000) { gopt_send_json(400, ['error' => 'Please send a shorter question.']); return true; }
gopt_send_json(200, gopt_compare_run($body['engine'], $messages));
return true;
