<?php

namespace App\RbacIntegration;

use CodeIgniter\Database\BaseConnection;
use RuntimeException;

final class Catalogo
{
    public const PREFIX = 'phprbac_';

    public const KEYS = [
        'permissions' => ['ID'],
        'roles' => ['ID'],
        'rolepermissions' => ['RoleID', 'PermissionID'],
        'userroles' => ['UserID', 'RoleID'],
    ];

    public static function validarDestino(BaseConnection $db): void
    {
        if (ENVIRONMENT !== 'development' || $db->DBDriver !== 'MySQLi' || $db->getDatabase() !== 'db_desarrollo_test') {
            throw new RuntimeException('La exportación RBAC requiere development y el esquema MySQL db_desarrollo_test.');
        }
    }
}
