<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

final class ConsecutivoAnual extends Migration
{
    private const INDEX = 'uq_constancias_anio_consecutivo';

    public function up(): void
    {
        $duplicates = $this->db->table('constancias')
            ->select('Anio, Consecutivo')
            ->groupBy(['Anio', 'Consecutivo'])
            ->having('COUNT(*) >', 1, false)
            ->get()->getRowArray();
        if ($duplicates) {
            throw new RuntimeException('Revise los consecutivos duplicados de las constancias antes de migrar.');
        }

        if (!$this->forge->addUniqueKey(['Anio', 'Consecutivo'], self::INDEX)->processIndexes('constancias')) {
            throw new RuntimeException('No se pudo crear la clave única de consecutivos de constancias.');
        }
    }

    public function down(): void
    {
        $this->forge->dropKey('constancias', self::INDEX);
    }
}
