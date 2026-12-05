<?php

declare(strict_types=1);

use CodeIgniter\Boot;
use Config\Paths;
use PhpRbac\Rbac;

$app = isset($argv[1]) ? realpath($argv[1]) : false;
if (!$app || !str_starts_with($app, '/tmp/desacad-') || !is_file($app . '/app/Config/Paths.php')) {
    fwrite(STDERR, "Usa la copia desechable app/ de un laboratorio /tmp/desacad-*.\n");
    exit(2);
}

define('ENVIRONMENT', 'development');
define('FCPATH', $app . '/public/');
require $app . '/app/Config/Paths.php';
$paths = new Paths();
require $paths->systemDirectory . '/Boot.php';
Boot::bootConsole($paths);

function comprobar(bool $resultado, string $descripcion): void
{
    if (!$resultado) {
        throw new RuntimeException($descripcion);
    }
}

$rbac = service('rbac');
comprobar($rbac instanceof Rbac && $rbac === service('rbac'), 'El servicio comparte una instancia de PHP-RBAC.');
$sqlite = \Jf::$Db;
comprobar($sqlite instanceof PDO && $sqlite->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite', 'PHP-RBAC usa PDO SQLite.');
$sqliteFile = $sqlite->query("SELECT file FROM pragma_database_list WHERE name = 'main'")->fetchColumn();
$expectedFile = $app . '/vendor/owasp/phprbac/PhpRbac/database/phprbac.sqlite3';
comprobar(realpath($expectedFile) === $expectedFile && $sqliteFile === $expectedFile, 'PHP-RBAC usa el archivo SQLite de la copia.');

$permissions = ['SuperUsuario', 'Docente', 'Invitado', 'asesor'];
$profiles = [
    301 => ['Docente QA', 'Docente'],
    303 => ['Instructor QA', 'Invitado'],
];
foreach ($profiles as $positionId => [$role, $granted]) {
    comprobar($rbac->Users->hasRole($role, $positionId), "El puesto ficticio {$positionId} tiene el rol {$role}.");
    foreach ($permissions as $permission) {
        comprobar($rbac->check($permission, $positionId) === ($permission === $granted), "Permiso {$permission} para {$role}.");
    }
}
echo "PHP-RBAC: matriz de permisos de Docente e Instructor verificada.\n";

// El ID aislado permite comprobar el rol administrativo sin el rol raíz de la instalación.
$positionId = 90000;
$sqlite->beginTransaction();
try {
    comprobar(!$rbac->check('SuperUsuario', $positionId), 'Un puesto sin rol no tiene permiso administrativo.');
    comprobar($rbac->Users->assign('AdministradorLocal', $positionId), 'Se asigna el rol administrativo.');
    foreach ($permissions as $permission) {
        comprobar($rbac->check($permission, $positionId) === ($permission === 'SuperUsuario'), "Permiso {$permission} para AdministradorLocal.");
    }
    comprobar($rbac->Users->unassign('AdministradorLocal', $positionId), 'Se retira el rol administrativo.');
    comprobar(!$rbac->check('SuperUsuario', $positionId), 'Se pierde el permiso al retirar el rol.');

    comprobar($rbac->Users->assign('Empleado QA', $positionId), 'Se asigna el rol de empleado.');
    comprobar(!$rbac->check('asesor', $positionId), 'El permiso nuevo todavía no pertenece al rol.');
    comprobar($rbac->assign('Empleado QA', 'asesor'), 'Se vincula el permiso al rol.');
    comprobar($rbac->check('asesor', $positionId), 'El puesto recibe el permiso de su rol.');
    comprobar($rbac->Roles->unassign('Empleado QA', 'asesor'), 'Se retira el permiso del rol.');
    comprobar(!$rbac->check('asesor', $positionId), 'El puesto pierde el permiso y conserva su rol.');
    comprobar($rbac->Users->hasRole('Empleado QA', $positionId), 'El puesto conserva el rol de empleado.');
} finally {
    $sqlite->rollBack();
}

echo "PHP-RBAC: asignación y revocación entre puesto, rol y permiso verificadas.\n";
