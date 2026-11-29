<?php
// This loader contains no credentials. Keep the actual config outside the web root.
function gopt_chat_config(): array
{
    $path = getenv('GOPT_CHAT_CONFIG_FILE') ?: dirname(gopt_site_root()) . '/gopt-chat-config.php';
    $private = is_file($path) ? require $path : [];
    $defaults = [
        'enabled' => true, 'api_key' => getenv('OPENAI_API_KEY') ?: '',
        'model' => 'gpt-4.1-mini',
        'ip_per_minute' => 0, 'ip_per_day' => 50,
        'daily_tokens' => 0, 'monthly_tokens' => 0, // Zero disables usage quotas.
        'max_output_tokens' => 1600,
        'analysis_max_output_tokens' => 4096,
        'store_dir' => dirname(gopt_site_root()) . '/gopt-chat-store',
    ];
    return array_replace($defaults, is_array($private) ? $private : []);
}
