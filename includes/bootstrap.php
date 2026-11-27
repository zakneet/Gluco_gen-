<?php
declare(strict_types=1);

define('GG_ROOT', dirname(__DIR__));
define('GG_STORAGE', GG_ROOT . '/storage');

$GLOBALS['gg_config'] = require GG_ROOT . '/config/config.php';
date_default_timezone_set($GLOBALS['gg_config']['app']['timezone']);
mb_internal_encoding('UTF-8');

// Class autoloader: GlucoGen\Services\Foo => services/Foo.php
spl_autoload_register(static function (string $class): void {
    $prefix = 'GlucoGen\\Services\\';
    if (strncmp($class, $prefix, strlen($prefix)) === 0) {
        $file = GG_ROOT . '/services/' . substr($class, strlen($prefix)) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});
if (is_file(GG_ROOT . '/vendor/autoload.php')) {
    require GG_ROOT . '/vendor/autoload.php';
}

require GG_ROOT . '/includes/helpers.php';

// Safe error handling: details go to the log, users get a neutral page.
ini_set('display_errors', $GLOBALS['gg_config']['app']['debug'] ? '1' : '0');
ini_set('log_errors', '1');
if (!is_dir(GG_STORAGE . '/logs')) {
    @mkdir(GG_STORAGE . '/logs', 0770, true);
}
ini_set('error_log', GG_STORAGE . '/logs/php-error.log');
error_reporting(E_ALL);

set_exception_handler(static function (Throwable $e): void {
    error_log('[GlucoGen] ' . get_class($e) . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine() . "\n" . $e->getTraceAsString());
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, $e->getMessage() . PHP_EOL);
        exit(1);
    }
    if (!headers_sent()) {
        http_response_code(500);
    }
    if (is_api_request()) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => 'Erreur interne. L’incident a été journalisé.']);
        return;
    }
    $debug = $GLOBALS['gg_config']['app']['debug'] ? $e->getMessage() : null;
    render_error_page(500, 'Une erreur est survenue', 'L’opération n’a pas pu aboutir. L’incident a été enregistré dans le journal technique.', $debug);
});

if (PHP_SAPI !== 'cli') {
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_name('GLUCOGENSESSID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_start();

    // Idle timeout: 2 hours
    if (isset($_SESSION['last_seen']) && time() - $_SESSION['last_seen'] > 7200) {
        $_SESSION = [];
        session_regenerate_id(true);
    }
    $_SESSION['last_seen'] = time();

    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
}
