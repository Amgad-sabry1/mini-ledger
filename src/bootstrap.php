<?php
declare(strict_types=1);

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

function db(): PDO
{
    static $pdo = null;

    if ($pdo === null) {
        $pdo = MiniLedger\Db::connect(app_config());
    }

    return $pdo;
}

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function flash_messages(): array
{
    $messages = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);

    return $messages;
}

function redirect(string $location): void
{
    header('Location: ' . $location);
    exit;
}

date_default_timezone_set(app_config()['app']['timezone'] ?? 'UTC');
