<?php

declare(strict_types=1);

namespace App\Database\Seeds;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Seeder;
use Config\Database;
use PDO;
use RuntimeException;
use Throwable;

final class CatalogoRbacPruebas extends Seeder
{
    public function run(): void
    {
        $sqlite = self::conexion($this->db);
        $rbac = service('rbac');
        $prefix = $rbac->tablePrefix();

        $sqlite->beginTransaction();
        try {
            $findRole = $sqlite->prepare("SELECT ID, Title FROM {$prefix}roles WHERE ID = ? OR Title = ?");
            $addRole = $sqlite->prepare("INSERT INTO {$prefix}roles (ID, Lft, Rght, Title, Description) VALUES (?, ?, ?, ?, ?)");
            $grant = $sqlite->prepare("INSERT OR IGNORE INTO {$prefix}rolepermissions (RoleID, PermissionID, AssignmentDate) VALUES (?, ?, ?)");
            $findRole->execute([2, 'AdministradorLocal']);
            $admin = $findRole->fetchAll(PDO::FETCH_ASSOC);
            if (count($admin) !== 1 || (int) $admin[0]['ID'] !== 2 || $admin[0]['Title'] !== 'AdministradorLocal') {
                throw new RuntimeException('Ejecuta DesarrolloLocal en la copia de pruebas para preparar AdministradorLocal.');
            }

            foreach ([3 => ['Docente QA', 'Docente'], 4 => ['Instructor QA', 'Invitado'], 5 => ['Empleado QA', null], 6 => ['Dirección QA', null]] as $id => [$title, $permission]) {
                $findRole->execute([$id, $title]);
                $existing = $findRole->fetchAll(PDO::FETCH_ASSOC);
                if ($existing === []) {
                    $right = $sqlite->query("SELECT Rght FROM {$prefix}roles WHERE ID = 1")->fetchColumn();
                    if ($right === false) {
                        throw new RuntimeException('El catálogo SQLite de pruebas requiere el rol raíz del esquema inicial.');
                    }
                    $sqlite->exec("UPDATE {$prefix}roles SET Rght = Rght + 2 WHERE ID = 1");
                    $addRole->execute([$id, $right, $right + 1, $title, 'Perfil ficticio para pruebas']);
                } elseif (count($existing) !== 1 || (int) $existing[0]['ID'] !== $id || $existing[0]['Title'] !== $title) {
                    throw new RuntimeException("El identificador o título de {$title} ya pertenece a otro rol.");
                }

                if ($permission !== null) {
                    $permissionId = (int) $rbac->Permissions->titleId($permission);
                    if ($permissionId < 1) {
                        throw new RuntimeException("Falta el permiso {$permission} de DesarrolloLocal.");
                    }
                    $grant->execute([$id, $permissionId, time()]);
                }
            }
            $sqlite->commit();
        } catch (Throwable $error) {
            $sqlite->rollBack();
            throw $error;
        }
    }

    public static function conexion(BaseConnection $db): PDO
    {
        if (ENVIRONMENT !== 'development' || $db->DBDriver !== 'MySQLi' || $db->getDatabase() !== 'db_desarrollo_test'
            || Database::connect('tutorias')->getDatabase() !== 'db_tutorias_test') {
            throw new RuntimeException('Usa development con db_desarrollo_test y db_tutorias_test para cargar las pruebas de RBAC.');
        }

        $expected = WRITEPATH . 'rbac-pruebas.sqlite3';
        if (realpath($expected) !== $expected) {
            throw new RuntimeException('Inicializa writable/rbac-pruebas.sqlite3 en la copia de pruebas.');
        }

        $rbac = service('rbac');
        $sqlite = \Jf::$Db;
        if (!$sqlite instanceof PDO || $sqlite->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'sqlite'
            || $sqlite->query("SELECT file FROM pragma_database_list WHERE name = 'main'")->fetchColumn() !== $expected
            || $rbac->tablePrefix() !== 'phprbac_') {
            throw new RuntimeException('PHP-RBAC debe usar el archivo SQLite de la copia de pruebas.');
        }

        return $sqlite;
    }
}
