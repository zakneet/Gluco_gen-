<?php
declare(strict_types=1);

/**
 * Central configuration. Values can be overridden by environment variables
 * or by config/local.php (not shipped, see config/local.example.php).
 * Never put real credentials in this file.
 */
$env = static function (string $key, $default = null) {
    $v = getenv($key);
    return ($v === false || $v === '') ? $default : $v;
};

$config = [
    'app' => [
        'name' => 'GlucoGen',
        'base_url' => $env('GLUCOGEN_BASE_URL', null), // auto detected when null
        'timezone' => 'Africa/Tunis',
        'debug' => (bool) $env('GLUCOGEN_DEBUG', false),
    ],
    'db' => [
        'host' => $env('GLUCOGEN_DB_HOST', '127.0.0.1'),
        'port' => (int) $env('GLUCOGEN_DB_PORT', 3306),
        'name' => $env('GLUCOGEN_DB_NAME', 'glucogen'),
        'user' => $env('GLUCOGEN_DB_USER', 'root'),
        'pass' => $env('GLUCOGEN_DB_PASS', ''),
    ],
    'ai' => [
        'url' => $env('GLUCOGEN_AI_URL', 'http://127.0.0.1:5055'),
        'token' => $env('GLUCOGEN_AI_TOKEN', 'glucogen-local-dev-token'),
        'timeout' => 60,
    ],
    'smtp' => [
        'host' => $env('GLUCOGEN_SMTP_HOST', ''),
        'port' => (int) $env('GLUCOGEN_SMTP_PORT', 587),
        'encryption' => $env('GLUCOGEN_SMTP_ENCRYPTION', 'tls'), // tls | ssl | none
        'username' => $env('GLUCOGEN_SMTP_USER', ''),
        'password' => $env('GLUCOGEN_SMTP_PASS', ''),
        'from_email' => $env('GLUCOGEN_SMTP_FROM', 'no-reply@glucogen.local'),
        'from_name' => 'GlucoGen',
    ],
    'calendar' => [
        // Future Google Calendar API integration. Manual Meet links work without it.
        'google_enabled' => false,
        'google_credentials_path' => '',
        'google_calendar_id' => 'primary',
    ],
    'uploads' => [
        'max_fasta_bytes' => 2 * 1024 * 1024,
        'max_sequence_length' => 100000,
    ],
];

$local = __DIR__ . '/local.php';
if (is_file($local)) {
    $override = require $local;
    if (is_array($override)) {
        $config = array_replace_recursive($config, $override);
    }
}

return $config;
