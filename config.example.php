<?php
/**
 * Mini Ledger configuration.
 *
 * Copy this file to config.php and edit the values for your machine.
 * config.php is git-ignored on purpose: credentials never belong in a repository.
 */

return [
    'app' => [
        'name'     => 'Mini Ledger',
        'timezone' => 'Africa/Cairo',
    ],
    'db' => [
        'host'     => '127.0.0.1',
        'port'     => 3306,
        'name'     => 'mini_ledger',
        'user'     => 'root',
        'password' => '',
        'charset'  => 'utf8mb4',
    ],
];
