<?php

namespace App\RbacIntegration\Database\Migrations;

use App\RbacIntegration\Catalogo;
use CodeIgniter\Database\Migration;
use RuntimeException;
use Throwable;

final class CrearCatalogoRbacMysql extends Migration
{
    public function up(): void
    {
        Catalogo::validarDestino($this->db);

        $tables = array_map(static fn (string $name): string => Catalogo::PREFIX . $name, array_keys(Catalogo::KEYS));
        $existing = array_intersect($tables, $this->db->listTables());
        if ($existing !== []) {
            throw new RuntimeException('Ya existen tablas RBAC en el destino. Revísalas antes de ejecutar esta migración.');
        }

        $attributes = ['ENGINE' => 'InnoDB', 'CHARSET' => 'utf8mb4', 'COLLATE' => 'utf8mb4_bin'];
        $integer = ['type' => 'INT'];
        $created = [];

        try {
            foreach (Catalogo::KEYS as $name => $key) {
                $table = Catalogo::PREFIX . $name;
                if ($key === ['ID']) {
                    $this->forge->addField([
                        'ID' => $integer + ['auto_increment' => true],
                        'Lft' => $integer,
                        'Rght' => $integer,
                        'Title' => ['type' => $name === 'permissions' ? 'CHAR' : 'VARCHAR', 'constraint' => $name === 'permissions' ? 64 : 128],
                        'Description' => ['type' => 'TEXT'],
                    ]);
                    $this->forge->addKey('Title')->addKey('Lft')->addKey('Rght');
                } else {
                    $this->forge->addField(array_fill_keys([...$key, 'AssignmentDate'], $integer));
                }

                if (!$this->forge->addKey($key, true)->createTable($table, false, $attributes)) {
                    throw new RuntimeException("No se pudo crear {$table}.");
                }
                $created[] = $table;
            }
        } catch (Throwable $error) {
            foreach (array_reverse($created) as $table) {
                $this->forge->dropTable($table, true);
            }
            throw $error;
        }
    }

    public function down(): void
    {
        Catalogo::validarDestino($this->db);

        foreach (array_reverse(array_keys(Catalogo::KEYS)) as $name) {
            $this->forge->dropTable(Catalogo::PREFIX . $name, true);
        }
    }
}
