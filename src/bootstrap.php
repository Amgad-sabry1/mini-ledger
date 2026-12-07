<?php
declare(strict_types=1);

/**
 * Bootstraps the application: constants, autoloading, config and shared helpers.
 * Every entry point (pages and CLI scripts) starts by requiring this file.
 */

define('APP_ROOT', dirname(__DIR__));

spl_autoload_register(static function (string $class): void {
    $prefix = 'MiniLedger\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $file = __DIR__ . '/' . substr($class, strlen($prefix)) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

/**
 * Returns the application configuration, loading config.php once.
 */
function app_config(): array
{
    static $config = null;

    if ($config === null) {
        $path = APP_ROOT . '/config.php';
        if (!is_file($path)) {
            http_response_code(500);
            exit('config.php is missing. Copy config.example.php to config.php and set your database credentials.');
        }
        $config = require $path;
    }

    return $config;
}

/**
 * Shared PDO connection (one per request).
 */
function db(): PDO
{
    static $pdo = null;

    if ($pdo === null) {
        $pdo = MiniLedger\Db::connect(app_config());
    }

    return $pdo;
}

/**
 * HTML-escape a value for output.
 */
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Queue a one-shot message shown on the next page.
 */
function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

/**
 * Pull and clear queued flash messages.
 */
function flash_messages(): array
{
    $messages = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);

    return $messages;
}

/**
 * Redirect and stop.
 */
function redirect(string $location): void
{
    header('Location: ' . $location);
    exit;
}

date_default_timezone_set(app_config()['app']['timezone'] ?? 'UTC');
