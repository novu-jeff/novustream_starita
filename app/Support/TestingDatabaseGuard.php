<?php

namespace App\Support;

use RuntimeException;

/**
 * Stops the test suite when it is pointed at a development or production database.
 */
class TestingDatabaseGuard
{
    /**
     * @param  list<string>  $forbiddenNames
     */
    public static function assertIsolated(string $connection, ?string $database, array $forbiddenNames = []): void
    {
        $database = (string) $database;
        $forbiddenNames = $forbiddenNames !== []
            ? $forbiddenNames
            : ['bacolor', 'starita', 'novupay_starita', 'mysql', 'production', 'prod', 'forge'];

        $normalized = strtolower($database);
        $sqliteFile = $normalized !== ':memory:' && str_ends_with($normalized, 'testing.sqlite');
        $isolated = $connection === 'sqlite' && ($normalized === ':memory:' || $sqliteFile);

        if (in_array($normalized, $forbiddenNames, true) || ! $isolated) {
            throw new RuntimeException(
                'Refusing to run tests against database connection ['.$connection.'] database ['.$database.']. '
                .'PHPUnit must use sqlite :memory: or a file ending in testing.sqlite.'
            );
        }
    }
}
