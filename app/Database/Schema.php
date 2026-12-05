<?php

namespace App\Database;

use Config\Database;
use RuntimeException;

final class Schema
{
    public static function identifier(string $group): string
    {
        $connection = Database::connect($group);
        $database = $connection->getDatabase();
        if ($database === '') {
            throw new RuntimeException("El grupo de base de datos {$group} requiere un esquema.");
        }

        return $connection->escapeIdentifier($database);
    }
}
