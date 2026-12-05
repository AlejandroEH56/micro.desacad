<?php

declare(strict_types=1);

use CodeIgniter\Config\DotEnv;

$app = isset($argv[1]) ? realpath($argv[1]) : false;
if (!$app || $app === realpath(__DIR__ . '/..') || !is_file($app . '/.env')) {
    throw new RuntimeException('Indica una copia del proyecto con su propio .env para las pruebas.');
}

$vendor = $app . '/vendor/owasp/phprbac/PhpRbac/database';
if (realpath($vendor . '/database.config') !== $vendor . '/database.config' || realpath($app . '/writable') !== $app . '/writable') {
    throw new RuntimeException('La copia requiere su propio vendor de PHP-RBAC y directorio writable.');
}

require $app . '/vendor/codeigniter4/framework/system/Config/DotEnv.php';
$settings = (new DotEnv($app))->parse();
if (($settings['CI_ENVIRONMENT'] ?? null) !== 'development'
    || ($settings['database.default.database'] ?? null) !== 'db_desarrollo_test'
    || ($settings['database.tutorias.database'] ?? null) !== 'db_tutorias_test') {
    throw new RuntimeException('Configura la copia en development con los dos esquemas MySQL de prueba.');
}

$configFile = $vendor . '/database.config';
$config = file_get_contents($configFile);
if ($config === false || !preg_match('/^\h*\$adapter\h*=\h*[\'"]pdo_sqlite[\'"]\h*;/m', $config)) {
    throw new RuntimeException('La configuración de PHP-RBAC de la copia debe usar PDO SQLite.');
}
$updatedConfig = preg_replace_callback(
    '/^\h*\$dbname\h*=.*?;(?=\r?$)/m',
    static fn (): string => '$dbname = dirname(__DIR__, 5) . "/writable/rbac-pruebas.sqlite3";',
    $config,
    -1,
    $replacements,
);
if ($updatedConfig === null || $replacements !== 1) {
    throw new RuntimeException('No se pudo identificar el archivo SQLite de PHP-RBAC en la copia.');
}

$database = $app . '/writable/rbac-pruebas.sqlite3';
if (!file_exists($database)) {
    $schema = file_get_contents($vendor . '/sqlite.sql');
    if ($schema === false) {
        throw new RuntimeException('Falta el esquema SQLite de PHP-RBAC.');
    }
    $previousUmask = umask(0077);
    try {
        $handle = fopen($database, 'x');
        if ($handle === false) {
            throw new RuntimeException('No se pudo crear el SQLite de pruebas.');
        }
        fclose($handle);
    } finally {
        umask($previousUmask);
    }

    $pdo = new PDO('sqlite:' . $database);
    $pdo->beginTransaction();
    try {
        $pdo->exec(str_replace('PREFIX_', 'phprbac_', $schema));
        // El esquema de la librería asigna root al ID 1. En QA se prueba el permiso administrativo explícito.
        $pdo->exec('DELETE FROM phprbac_userroles WHERE UserID = 1 AND RoleID = 1');
        $pdo->commit();
    } catch (Throwable $error) {
        $pdo = null;
        unlink($database);
        throw $error;
    }
} elseif (realpath($database) !== $database) {
    throw new RuntimeException('El SQLite debe estar dentro de writable de la copia.');
}

if ($updatedConfig !== $config && file_put_contents($configFile, $updatedConfig, LOCK_EX) === false) {
    throw new RuntimeException('No se pudo configurar PHP-RBAC en la copia.');
}

echo "SQLite de RBAC preparado en writable/rbac-pruebas.sqlite3.\n";
