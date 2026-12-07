<?php
declare(strict_types=1);

namespace MiniLedger;

use PDO;

/**
 * Builds the PDO connection used by the whole application.
 */
final class Db
{
    public static function connect(array $config): PDO
    {
        $db = $config['db'];

        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $db['host'],
            (int) $db['port'],
            $db['name'],
            $db['charset'] ?? 'utf8mb4'
        );

        return new PDO($dsn, $db['user'], $db['password'], [
            // Exceptions instead of silent failures: a failed statement must stop the request.
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            // Real server-side prepared statements, not client-side string interpolation.
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    }
}
