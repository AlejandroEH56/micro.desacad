<?php

namespace App\Database\Seeds;

use App\RbacIntegration\Catalogo;
use CodeIgniter\CLI\CLI;
use CodeIgniter\Database\Seeder;
use PDO;
use RuntimeException;

final class ImportarRbacMysql extends Seeder
{
    public function run(): void
    {
        Catalogo::validarDestino($this->db);
        foreach (array_keys(Catalogo::KEYS) as $name) {
            if (!$this->db->tableExists(Catalogo::PREFIX . $name)) {
                throw new RuntimeException('Aplica primero la migración del catálogo RBAC en MySQL.');
            }
        }

        $origen = $this->leerSqlite();
        $this->db->transException(true);
        if (!$this->db->transBegin()) {
            throw new RuntimeException('No se pudo iniciar la importación del catálogo RBAC.');
        }

        $committed = false;
        $counts = [];
        try {
            $this->validarAsignaciones($origen);

            foreach (Catalogo::KEYS as $name => $key) {
                $table = Catalogo::PREFIX . $name;
                $columns = implode(', ', $this->columnas($key));
                $destino = $this->indexar($this->db->query("SELECT {$columns} FROM {$table} FOR UPDATE")->getResultArray(), $key);
                foreach ($destino as $id => $row) {
                    if ($row !== ($origen[$name][$id] ?? null)) {
                        throw new RuntimeException("{$table} contiene datos distintos al origen. La importación se revirtió.");
                    }
                }

                $missing = array_values(array_diff_key($origen[$name], $destino));
                if ($missing !== [] && $this->db->table($table)->insertBatch($missing) !== count($missing)) {
                    throw new RuntimeException("No se pudo copiar {$table}.");
                }
                $counts[$table] = count($missing);
            }

            $committed = $this->db->transStatus() && $this->db->transCommit();
            if (!$committed) {
                throw new RuntimeException('No se pudo confirmar la importación del catálogo RBAC.');
            }
        } finally {
            if (!$committed) {
                $this->db->transRollback();
            }
        }

        foreach ($counts as $table => $count) {
            CLI::write("{$table} recibió {$count} filas.");
        }
    }

    private function leerSqlite(): array
    {
        $rbac = service('rbac');
        $sqlite = \Jf::$Db;
        $prefix = $rbac->tablePrefix();
        if (!$sqlite instanceof PDO || $sqlite->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'sqlite'
            || !preg_match('/\A[A-Za-z0-9_]*\z/', $prefix)) {
            throw new RuntimeException('El origen de la exportación debe ser el SQLite configurado en PHP-RBAC.');
        }
        if (!$sqlite->beginTransaction()) {
            throw new RuntimeException('No se pudo leer una instantánea del catálogo SQLite.');
        }

        try {
            $tables = [];
            foreach (Catalogo::KEYS as $name => $key) {
                $columns = implode(', ', $this->columnas($key));
                $rows = $sqlite->query("SELECT {$columns} FROM {$prefix}{$name}")->fetchAll(PDO::FETCH_ASSOC);
                $tables[$name] = $this->indexar($rows, $key);
            }

            return $tables;
        } finally {
            $sqlite->rollBack();
        }
    }

    private function columnas(array $key): array
    {
        return $key === ['ID'] ? ['ID', 'Lft', 'Rght', 'Title', 'Description'] : [...$key, 'AssignmentDate'];
    }

    private function indexar(array $rows, array $key): array
    {
        $indexed = [];
        foreach ($rows as $row) {
            $id = implode(':', array_map(static fn (string $column) => $row[$column], $key));
            $indexed[$id] = array_map('strval', $row);
        }

        return $indexed;
    }

    private function validarAsignaciones(array $tables): void
    {
        foreach ($tables['rolepermissions'] as $assignment) {
            if (!isset($tables['roles'][$assignment['RoleID']], $tables['permissions'][$assignment['PermissionID']])) {
                throw new RuntimeException('SQLite contiene una asignación a un rol o permiso inexistente.');
            }
        }
        foreach ($tables['userroles'] as $assignment) {
            if (!isset($tables['roles'][$assignment['RoleID']])) {
                throw new RuntimeException('SQLite contiene una asignación de puesto a un rol inexistente.');
            }
        }

        $positions = array_unique(array_column($tables['userroles'], 'UserID'));
        if ($positions !== [] && $this->db->table('usuario_puesto')->whereIn('Id', $positions)->countAllResults() !== count($positions)) {
            throw new RuntimeException('Hay asignaciones sin puesto equivalente en db_desarrollo_test.');
        }
    }
}
