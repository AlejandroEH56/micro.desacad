<?php

namespace App\Models\Tutorias;

use App\Database\Schema;
use CodeIgniter\Model;

class TutoriaModel extends Model
{
    protected $DBGroup       = 'tutorias';  // <<<--Usar otra BD---->>>
    protected $table         = 'tutoria_grupal';
    protected $primaryKey    = 'Id';
    protected $allowedFields = ['Id', 'Id_Grupo', 'Id_Actividades', 'Horas', 'Fecha'];
    protected $returnType    = \App\Entities\Tutorias\Tutoria::class;

    public function get(int $id)
    {
        return $this->where('Id', $id)->first();
    }

    public function findTutoria(int $id)
    {
        $sql = <<<EOL
            SELECT * FROM tutoria_grupal AS tg 
            WHERE tg.Id = $id
        EOL;
        $query = $this->db->query($sql);
        $rows = $query->getRow(1, \App\Entities\Tutorias\Tutorado::class);
        return $rows;
    }

    /**
     * Guarda las asistencias de los alumnos tutorados
     * @param int $id_tutoria
     * @param array $alumnos
     * @param string $fecha
     * @return bool
     */
    public function guardarTutorados(int $id_tutoria, array $alumnos, string $fecha): bool
    {
        $data = [];
        foreach ($alumnos as $alumno) {
            $data[] = [
                'Id_Tutorado' => $alumno,
                'Id_Tutoria'  => $id_tutoria,
                'Fecha'       => $fecha,
            ];
        }

        return $this->insertUniqueBatch('asistencia', $data, ['Id_Tutoria' => $id_tutoria], 'tutoria_grupal', $id_tutoria);
    }

    /**
     * Guarda la acreditacion de los alumnos tutorados
     * @param array $alumnos
     * @param string $fecha
     * @return bool
     */
    public function guardarAcreditados(array $alumnos, string $fecha, ?int $group = null): bool
    {
        $data = [];
        foreach ($alumnos as $alumno) {
            $data[] = [
                'Id_Tutorado' => $alumno,
                'Acreditado'  => 'acreditado',
                'Fecha'       => $fecha,
            ];
        }

        return $this->insertUniqueBatch('acreditado', $data, [], 'grupo', $group);
    }

    private function insertUniqueBatch(string $table, array $rows, array $scope, string $lockTable, ?int $lockId): bool
    {
        $ids = array_column($rows, 'Id_Tutorado');
        if ($ids === [] || count($ids) !== count(array_unique($ids)) || !$this->db->transBegin()) {
            return false;
        }

        $committed = false;
        try {
            if ($this->db->DBDriver === 'MySQLi') {
                $lock = $this->db->query("SELECT Id FROM $lockTable WHERE Id = ? FOR UPDATE", [$lockId]);
                if (!$lock || !$lock->getRowArray()) {
                    return false;
                }
            }

            $builder = $this->db->table($table);
            if ($builder->where($scope)->whereIn('Id_Tutorado', $ids)->countAllResults()) {
                return false;
            }

            $committed = $builder->insertBatch($rows) === count($rows)
                && $this->db->transStatus() && $this->db->transCommit();

            return $committed;
        } finally {
            if (!$committed) {
                $this->db->transRollback();
            }
        }
    }

    public function findTutorias(int $id_grupo)
    {
        $desarrollo = Schema::identifier('default');
        $sql = <<<EOL
            SELECT 
                tg.Id AS Id_Tutoria,
                g.Id AS Id_Grupo,
                t.Id AS Id_Tutor,
                tg.Id_Actividades,
                ac.Descripcion,
                tg.Horas,
                tg.Fecha
            FROM 
                    {$desarrollo}.usuario AS u
                JOIN tutor AS t ON t.Id_Usuario = u.Id
                JOIN grupo AS g ON g.Id_Tutor = t.Id
                JOIN tutoria_grupal AS tg ON tg.Id_Grupo = g.Id
                JOIN actividades AS ac ON ac.Id = tg.Id_Actividades
                JOIN periodo_escolar AS pe ON pe.Id = g.Id_Periodo
                
            WHERE
                g.Id = $id_grupo

                AND IF(pe.Termina IS NOT NULL, pe.termina >= NOW(), TRUE) 
            EOL;
        $query = $this->db->query($sql);
        $rows = $query->getCustomResultObject(\App\Entities\Tutorias\Tutorado::class);
        return $rows;
    }

    public function showTutorias(int $idGrupo)
    {
        $sql = <<<EOL
            SELECT 
            g.Id AS Id_Grupo,
            tg.Id,
            tg.Horas,
            tg.Fecha,
            a.Descripcion AS Actividades
            FROM
                    grupo AS g
                JOIN tutoria_grupal AS tg ON tg.Id_Grupo = g.Id
                JOIN actividades AS a ON a.Id = tg.Id_Actividades
            WHERE
                tg.Id_Grupo = $idGrupo
            EOL;
        $query = $this->db->query($sql);
        $rows = $query->getCustomResultObject(\App\Entities\Tutorias\Tutorado::class);
        return $rows;
    }
    public function showGrupo(int $id)
    {
        $sql = <<<EOL
            SELECT
            g.Id AS Id_Grupo
            FROM
                grupo AS g
            WHERE
                g.Id = $id
        EOL;
        $query = $this->db->query($sql);
        $rows = $query->getRow(1, \App\Entities\Tutorias\Tutoria::class);
        return $rows;
    }
    public function tutoriaGrupal(int $id)
    {
        $sql = <<<EOL
            SELECT
            tg.Id AS Id_Tutoria
            FROM
                tutoria_grupal AS tg
            WHERE
                tg.Id = $id
        EOL;
        $query = $this->db->query($sql);
        $rows = $query->getRow(1, \App\Entities\Tutorias\Tutoria::class);
        return $rows;
    }
}
