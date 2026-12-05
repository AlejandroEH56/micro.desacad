<?php

namespace App\Models\Tutorias;

use App\Database\Schema;
use CodeIgniter\Model;
use App\Entities\Tutorias\Tutorado as TutoradoEntity;


class TutoradoModel extends Model
{
    protected $DBGroup       = 'tutorias';  // <<<--Usar otra BD---->>>
    protected $table         = 'tutorado';
    protected $primaryKey    = 'Id';
    protected $allowedFields = ['Id', 'Id_Alumno', 'Id_Grupo', 'Fecha'];
    protected $returnType    = \App\Entities\Tutorias\Tutorado::class;

    public function get(int $id)
    {
        return $this->where('Id', $id)->first();
    }


    public function guardarTutorados(int $group, array $students): bool
    {
        if ($students === [] || !$this->db->transBegin()) {
            return false;
        }

        $committed = false;
        try {
            $lock = $this->db->DBDriver === 'MySQLi' ? ' FOR UPDATE' : '';
            $row = $this->db->query('SELECT Id FROM grupo WHERE Id = ?' . $lock, [$group]);
            if (!$row || !$row->getRowArray() || $this->builder()->where('Id_Grupo', $group)
                ->whereIn('Id_Alumno', $students)->countAllResults()) {
                return false;
            }
            $rows = array_map(static fn ($student) => ['Id_Alumno' => $student, 'Id_Grupo' => $group], $students);

            $committed = $this->builder()->insertBatch($rows) === count($rows)
                && $this->db->transStatus() && $this->db->transCommit();

            return $committed;
        } finally {
            if (!$committed) {
                $this->db->transRollback();
            }
        }
    }

    public function showTutorados()
    {
        $sql = "SELECT * FROM tutorado";
        $query = $this->db->query($sql);
        return $query->getResultArray();
    }

    public function findTutor()
    {
        $desarrollo = Schema::identifier('default');
        $sql = <<<EOL
            SELECT
            t.Id,   
            g.Id AS Id_Grupo,       
            concat( u.Nombre, " ", u.Primer_Apellido, " ", u.Segundo_Apellido) AS Tutor,
            u.Curp,
            u.Email,
            t.Inicia,
            g.Semestre,
            g.Nombre,
            pre.Nombre AS Carrera,
            pe.Nombre AS Periodo
            FROM
                    tutor AS t
                JOIN {$desarrollo}.usuario AS u ON u.Id = t.Id_Usuario
                JOIN grupo AS g ON g.Id_Tutor = t.Id
                JOIN programa_educativo AS pre ON pre.Id = g.Id_Programa
                JOIN periodo_escolar AS pe ON pe.Id = g.Id_Periodo
            EOL;
        $query = $this->db->query($sql);
        $rows = $query->getCustomResultObject(\App\Entities\Tutorias\Tutorado::class);
        return $rows;
    }

    public function findTutorado(int $idGrupo)
    {
        $desarrollo = Schema::identifier('default');
        $sql = <<<EOL
            SELECT
                t.Id,
                concat( u.Nombre, " ", u.Primer_Apellido, " ", u.Segundo_Apellido) AS Tutor,
                concat( a.Nombre, " ", a.Primer_Apellido, " ", a.Segundo_Apellido) AS Alumno,
                a.Curp,
                a.Nc,
                g.Id AS Id_Grupo,
                pro.Nombre AS Carrera 
            FROM
                tutor AS t                     
                JOIN grupo AS g ON g.Id_Tutor = t.Id
                JOIN tutorado AS tt ON tt.Id_Grupo = g.Id
                JOIN alumno AS a ON a.Id = tt.Id_Alumno
                JOIN {$desarrollo}.usuario AS u ON u.Id = t.Id_Usuario
                JOIN periodo_escolar AS pes ON pes.Id = g.Id_Periodo
                JOIN programa_educativo AS pro ON pro.Id = g.Id_Programa
                                
            WHERE
                g.Id = $idGrupo
            EOL;
        $query = $this->db->query($sql);
        $rows = $query->getCustomResultObject(\App\Entities\Tutorias\Tutorado::class);
        return $rows;
    }

    public function tutoradosIndividuales(int $id, int $idGrupo)
    {
        $desarrollo = Schema::identifier('default');
        $sql = <<<EOL
        SELECT 
            a.Id AS Id_Alumno,
            a.Nc,
            concat( a.Nombre, " ", a.Primer_Apellido, " ", a.Segundo_Apellido) AS Alumno,
            t.Id AS Id_Tutor,
            g.Id AS Id_Grupo,
            ti.Id AS Id_Tutoria
        FROM 
            tutor AS t
            JOIN {$desarrollo}.usuario AS u ON u.Id = t.Id_Usuario
            JOIN grupo AS g ON g.Id_Tutor = t.Id
            JOIN periodo_escolar AS pe ON pe.Id = g.Id_Periodo
            JOIN tutorado AS tt ON tt.Id_Grupo = g.Id
            JOIN alumno AS a ON a.Id = tt.Id_Alumno
            RIGHT JOIN tutoria_individual AS ti ON ti.Id_Tutorado = tt.Id
            
        WHERE
            t.Id = $id
            AND 
            g.Id = $idGrupo
        EOL;
        $query = $this->db->query($sql);
        $rows = $query->getCustomResultObject(\App\Entities\Tutorias\Tutorado::class);
        return $rows;
    }

    public function tutoradosIndividualesRev1(int $id, int $idGrupo)
    {
        $sql = <<<EOL
        SELECT
            a.Id AS Id_Alumno,
            a.Nc,
            concat( a.Nombre, " ", a.Primer_Apellido, " ", a.Segundo_Apellido) AS Alumno,
            GROUP_CONCAT(DISTINCT ti.Id ORDER BY ti.Id SEPARATOR ', ') AS Id_Tutoria,
            GROUP_CONCAT(DISTINCT g.Id SEPARATOR ', ') AS Id_Grupo,
            GROUP_CONCAT(DISTINCT t.Id SEPARATOR ', ') AS Id_Tutor
        FROM
            tutor AS t
            JOIN grupo AS g ON g.Id_Tutor = t.Id
            JOIN tutorado AS tt ON tt.Id_Grupo = g.Id
            JOIN alumno AS a ON a.Id = tt.Id_Alumno
            LEFT JOIN tutoria_individual AS ti ON ti.Id_Tutorado = tt.Id
        WHERE
            t.Id = $id
            AND
            g.Id = $idGrupo
            AND
            ti.Id IS NOT NULL
        GROUP BY a.Id
        EOL;
        $query = $this->db->query($sql);
        $rows = $query->getCustomResultObject(\App\Entities\Tutorias\Tutorado::class);
        return $rows;
    }

    public function tutoradosTutoria(int $idAlumno, int $idGrupo)
    {
        $desarrollo = Schema::identifier('default');
        $sql = <<<EOL
        SELECT
        ti.Id AS Id_Tutoria
        FROM
                tutor AS t
            JOIN {$desarrollo}.usuario AS u ON u.Id = t.Id_Usuario
            JOIN grupo AS g ON g.Id_Tutor = t.Id
            JOIN periodo_escolar AS pe ON pe.Id = g.Id_Periodo
            JOIN tutorado AS tt ON tt.Id_Grupo = g.Id
            JOIN alumno AS a ON a.Id = tt.Id_Alumno
            RIGHT JOIN tutoria_individual AS ti ON ti.Id_Tutorado = tt.Id 
        WHERE
            a.Id = $idAlumno
            AND 
            g.Id = $idGrupo
        EOL;
        $query = $this->db->query($sql);
        $rows = $query->getRow(1, \App\Entities\Tutorias\Tutorado::class);
        return $rows;
    }

    public function dataTutor(int $id)
    {
        $desarrollo = Schema::identifier('default');
        $sql = <<<EOL
            SELECT
            concat( u.Nombre, " ", u.Primer_Apellido, " ", u.Segundo_Apellido) AS Tutor,
            u.Curp,
            u.Email,
            o.Nombre AS Puesto
            FROM
                    {$desarrollo}.usuario AS u
                JOIN tutor AS t ON t.Id_Usuario = u.Id
                JOIN {$desarrollo}.usuario_puesto AS up ON up.Id_Usuario = u.Id
                JOIN {$desarrollo}.organigrama AS o ON o.Id = up.Id_Organigrama
            WHERE
                t.Id = $id
                AND IF(up.Termina IS NOT NULL, up.termina >= NOW(), TRUE);
            EOL;
        $query = $this->db->query($sql);
        $rows = $query->getCustomResultObject(\App\Entities\Tutorias\Tutorado::class);
        return $rows;
    }

    public function showTutoria(int $id)
    {
        $sql = <<<EOL
        SELECT 
            tg.Id
        FROM
                usuario AS u
            JOIN tutor AS t ON t.Id_Usuario = u.Id
            jOIN grupo AS g ON g.Id_ Tutor = t.Id
            JOIN tutoria_grupal AS tg ON tg.Id_Grupo = g.Id
        WHERE
            u.Id = $id
            AND IF(pe.Termina IS NOT NULL, pe.termina >= NOW(), TRUE) 
        EOL;
        $query = $this->db->query($sql);
        $rows = $query->getRow(1, \App\Entities\Tutorias\Tutorado::class);
        return $rows;
    }
    public function findTutorados(int $id)
    {
        $desarrollo = Schema::identifier('default');
        $sql = <<<EOL
            SELECT 
                a.Id AS Id_Alumno,
                concat( a.Nombre, " ", a.Primer_Apellido, " ", a.Segundo_Apellido) AS Alumno,
                t.Id AS Id_Tutor,
                a.Nc,
                pre.Nombre AS Carrera,
                g.Id AS Id_Grupo
            FROM 
                    tutor AS t
                JOIN {$desarrollo}.usuario AS u ON u.Id = t.Id_Usuario
                JOIN grupo AS g ON g.Id_Tutor = t.Id
                JOIN periodo_escolar AS pe ON pe.Id = g.Id_Periodo
                JOIN tutorado AS tt ON tt.Id_Grupo = g.Id
                JOIN alumno AS a ON a.Id = tt.Id_Alumno
                JOIN programa_educativo AS pre ON pre.Id = g.Id_Programa
                
            WHERE
                u.Id = $id
                AND IF(pe.Termina IS NOT NULL, pe.termina >= NOW(), TRUE) 
            EOL;
        $query = $this->db->query($sql);
        $rows = $query->getCustomResultObject(\App\Entities\Tutorias\Tutorado::class);
        return $rows;
    }
    public function userGrupo(int $id)
    {
        $desarrollo = Schema::identifier('default');
        $sql = <<<EOL
            SELECT 
                g.Id AS Id_Grupo
            FROM 
                    tutor AS t
                JOIN {$desarrollo}.usuario AS u ON u.Id = t.Id_Usuario
                JOIN grupo AS g ON g.Id_Tutor = t.Id
                JOIN periodo_escolar AS pe ON pe.Id = g.Id_Periodo
                JOIN tutorado AS tt ON tt.Id_Grupo = g.Id
                JOIN alumno AS a ON a.Id = tt.Id_Alumno
                JOIN programa_educativo AS pre ON pre.Id = g.Id_Programa
                
            WHERE
                u.Id = $id
                AND IF(pe.Termina IS NOT NULL, pe.termina >= NOW(), TRUE) 
            EOL;
        $query = $this->db->query($sql);
        $rows = $query->getRow(1, \App\Entities\Tutorias\Tutorado::class);
        return $rows;
    }
    public function findIndividual(int $id_usuario)
    {
        $desarrollo = Schema::identifier('default');
        $sql = <<<EOL
            SELECT 
                a.Id AS Id_Alumno,
                concat( a.Nombre, " ", a.Primer_Apellido, " ", a.Segundo_Apellido) AS Alumno,
                a.Nc,
                t.Id AS Id_Tutor,
                g.Id AS Id_Grupo,
                ti.Id AS Id_Tutoria
            FROM 
                    tutor AS t
                JOIN {$desarrollo}.usuario AS u ON u.Id = t.Id_Usuario
                JOIN grupo AS g ON g.Id_Tutor = t.Id
                JOIN periodo_escolar AS pe ON pe.Id = g.Id_Periodo
                JOIN tutorado AS tt ON tt.Id_Grupo = g.Id
                JOIN alumno AS a ON a.Id = tt.Id_Alumno
                RIGHT JOIN tutoria_individual AS ti ON ti.Id_Tutorado = tt.Id
            WHERE
                u.Id = $id_usuario
                AND IF(pe.Termina IS NOT NULL, pe.termina >= NOW(), TRUE);
            EOL;
        $query = $this->db->query($sql);
        $rows = $query->getCustomResultObject(\App\Entities\Tutorias\Tutorado::class);
        return $rows;
    }

    public function findCanalizacion(int $idTutor, int $idGrupo)
    {
        $desarrollo = Schema::identifier('default');
        $sql = <<<EOL
            SELECT
            a.Nc,
            g.Id AS idGrupo,
            concat( a.Nombre, " ", a.Primer_Apellido, " ", a.Segundo_Apellido) AS Alumno,
            a.Id AS idAlumno,
            u.Id AS idTutor
            FROM
                tutor AS t
                JOIN {$desarrollo}.usuario AS u ON u.Id = t.Id_Usuario
                JOIN grupo AS g ON g.Id_Tutor = t.Id
                JOIN tutorado AS tt ON tt.Id_Grupo = g.Id
                JOIN alumno AS a ON a.Id = tt.Id_Alumno
                JOIN tutoria_individual AS ti ON ti.Id_Tutorado = tt.Id
                
            WHERE
                t.Id = $idTutor
            AND
                g.Id = $idGrupo
            EOL;
        $query = $this->db->query($sql);
        $rows = $query->getCustomResultObject(\App\Entities\Tutorias\Tutorado::class);
        return $rows;
    }

    public function tutoria(int $idAlumno, int $idGrupo)
    {
        $desarrollo = Schema::identifier('default');
        $sql = <<<EOL
        SELECT
        ti.Id AS Id_Tutoria,
        a.Id AS Id_Alumno,
        g.Id AS Id_Grupo
        FROM
            tutor AS t
            JOIN {$desarrollo}.usuario AS u ON u.Id = t.Id_Usuario
            JOIN grupo AS g ON g.Id_Tutor = t.Id
            JOIN tutorado AS tt ON tt.Id_Grupo = g.Id
            JOIN alumno AS a ON a.Id = tt.Id_Alumno
            JOIN tutoria_individual AS ti ON ti.Id_Tutorado = tt.Id
            
        WHERE
            a.Id = $idAlumno
        AND
            g.Id = $idGrupo
        EOL;
        $query = $this->db->query($sql);
        $rows = $query->getRow(1, \App\Entities\Tutorias\Tutorado::class);
        return $rows;
    }
    public function canalizacionAlumno(int $idAlumno, int $idGrupo)
    {
        $desarrollo = Schema::identifier('default');
        $sql = <<<EOL
                SELECT 
                g.Id AS Id_Grupo,
                a.Id AS Id_Alumno,
                concat( a.Nombre, " ", a.Primer_Apellido, " ", a.Segundo_Apellido) AS Alumno,
                d.Id AS Id_Departamento,
                d.Nombre AS Departamento,
                ca.Diagnostico,
                ca.Actividades,
                ca.Fecha,
                ca.Id,
                ti.Id AS Id_Tutoria
            FROM 
                    tutor AS t
                JOIN {$desarrollo}.usuario AS u ON u.Id = t.Id_Usuario
                JOIN grupo AS g ON g.Id_Tutor = t.Id
                JOIN periodo_escolar AS pe ON pe.Id = g.Id_Periodo
                JOIN tutorado AS tt ON tt.Id_Grupo = g.Id
                JOIN alumno AS a ON a.Id = tt.Id_Alumno
                RIGHT JOIN tutoria_individual AS ti ON ti.Id_Tutorado = tt.Id
                JOIN canalizacion AS ca ON ca.Id_Tutoria = ti.Id
                JOIN departamento AS d ON d.Id = ca.Id_Departamento
                
            WHERE
                a.Id = $idAlumno
            AND
                g.Id = $idGrupo
            EOL;
        $query = $this->db->query($sql);
        $rows = $query->getCustomResultObject(\App\Entities\Tutorias\Tutorado::class);
        return $rows;
    }

    public function findTutores()
    {
        $desarrollo = Schema::identifier('default');
        $sql = <<<EOL
            SELECT 
            concat( u.Nombre, " ", u.Primer_Apellido, " ", u.Segundo_Apellido) AS Tutor,
            t.Id
            FROM 
                    tutor AS t
                JOIN {$desarrollo}.usuario AS u ON u.Id = t.Id_Usuario
            EOL;
        $query = $this->db->query($sql);
        $rows = $query->getCustomResultObject(\App\Entities\Tutorias\Tutorado::class);
        return $rows;
    }

    public function findEducativo()
    {
        $sql = <<<EOL
            SELECT * FROM programa_educativo
            EOL;
        $query = $this->db->query($sql);
        $rows = $query->getCustomResultObject(\App\Entities\Tutorias\Tutorado::class);
        return $rows;
    }

    public function showGrupo(int $idTutor, int $idGrupo)
    {
        $desarrollo = Schema::identifier('default');
        $sql = <<<EOL
            SELECT 
            g.Id AS Id_Grupo
            FROM
                    tutor AS t
                JOIN {$desarrollo}.usuario AS u ON u.Id = t.Id_Usuario
                JOIN grupo AS g ON g.Id_Tutor = t.Id
                JOIN tutorado AS tt ON tt.Id_Grupo = g.Id
                JOIN alumno AS a ON a.Id = tt.Id_Alumno
                JOIN tutoria_individual AS ti ON ti.Id_Tutorado = tt.Id
                    
            WHERE
                t.Id = $idTutor
            AND
                g.Id = $idGrupo
            EOL;
        $query = $this->db->query($sql);
        $rows = $query->getRow(1, \App\Entities\Tutorias\Tutorado::class);
        return $rows;
    }

    public function grupoId(int $idGrupo)
    {
        $sql = <<<EOL
            SELECT 
            g.Id AS Id_Grupo
            FROM
                grupo AS g                  
            WHERE
                g.Id = $idGrupo
            EOL;
        $query = $this->db->query($sql);
        $rows = $query->getRow(1, \App\Entities\Tutorias\Tutorado::class);
        return $rows;
    }

    /**
     * Devuelve el ID de la tutoria grupal
     * @param int $idGrupo
     * @return float|int|string|null
     */
    public function grupoIdTutoria(int $idGrupo)
    {
        $sql = <<<EOL
            SELECT 
            tg.Id AS Id_Grupo
            FROM
                tutoria_grupal AS tg                 
            WHERE
                tg.Id = $idGrupo
            EOL;
        $query = $this->db->query($sql);
        $rows = $query->getRow(1, \App\Entities\Tutorias\Tutorado::class);
        return $rows;
    }

    public function seguimiento(int $id_canalizacion)
    {
        $desarrollo = Schema::identifier('default');
        $sql = <<<EOL
            SELECT
                concat( u.Nombre, " ", u.Primer_Apellido, " ", u.Segundo_Apellido) AS Tutor,
                concat( a.Nombre, " ", a.Primer_Apellido, " ", a.Segundo_Apellido) AS Alumno,
                a.Nc,
                pe.Nombre,
                c.Diagnostico,
                c.Actividades,
                c.Fecha, 
                c.Id_Departamento,
                p.Nombre AS Periodo
            FROM
                    tutor AS t
                JOIN {$desarrollo}.usuario AS u ON u.Id = t.Id_Usuario
                JOIN grupo AS g ON g.Id_Tutor = t.Id
                JOIN programa_educativo AS pe ON pe.Id = g.Id_Programa
                JOIN tutorado AS tu ON tu.Id_Grupo = g.Id
                JOIN alumno AS a ON a.Id = tu.Id_Alumno
                JOIN tutoria_individual AS ti ON ti.Id_Tutorado = tu.Id
                JOIN canalizacion AS c ON c.Id_Tutoria = ti.Id
                JOIN periodo_escolar AS p ON p.Id = g.Id_Periodo                
            WHERE
                c.Id = $id_canalizacion
            EOL;
        $query = $this->db->query($sql);
        $rows = $query->getRow(1, \App\Entities\Tutorias\Tutorado::class);
        return $rows;
    }

    public function grupoAlum(int $id)
    {
        $desarrollo = Schema::identifier('default');
        $sql = <<<EOL
            SELECT 
            g.Id AS Id_Grupo
            FROM
                    grupo AS g
                JOIN tutor AS tu ON tu.Id = g.Id_Tutor
                JOIN {$desarrollo}.usuario AS u ON u.Id = tu.Id_Usuario
                JOIN periodo_escolar AS pe ON pe.Id = g.Id_Periodo
            WHERE
                u.Id = $id
                AND IF(pe.Termina IS NOT NULL, pe.termina >= NOW(), TRUE)
            EOL;
        $query = $this->db->query($sql);
        $rows = $query->getRow(1, \App\Entities\Tutorias\Tutorado::class);
        return $rows;
    }
    public function grupoTutoria(int $id)
    {
        $desarrollo = Schema::identifier('default');
        $sql = <<<EOL
            SELECT
                concat( u.Nombre, " ", u.Primer_Apellido, " ", u.Segundo_Apellido) AS Tutor,
                pe.Nombre,
                p.Nombre AS Periodo
            FROM
                    tutor AS t
                JOIN {$desarrollo}.usuario AS u ON u.Id = t.Id_Usuario
                JOIN grupo AS g ON g.Id_Tutor = t.Id
                JOIN programa_educativo AS pe ON pe.Id = g.Id_Programa
                JOIN periodo_escolar AS p ON p.Id = g.Id_Periodo
            WHERE
                g.Id = $id
            EOL;
        $query = $this->db->query($sql);
        $rows = $query->getRow(1, \App\Entities\Tutorias\Tutorado::class);
        return $rows;
    }
    public function actividad(int $id)
    {
        $sql = <<<EOL
            SELECT 
            a.Descripcion
            FROM 
                    grupo AS g
                JOIN tutoria_grupal AS tg ON tg.Id_Grupo = g.Id
                JOIN actividades AS a ON a.Id = tg.Id_Actividades
            WHERE
                g.Id = $id
            EOL;
        $query = $this->db->query($sql);
        $rows = $query->getCustomResultObject(\App\Entities\Tutorias\Tutorado::class);
        return $rows;
    }
    public function informe(int $id)
    {
        $sql = <<<EOL
            SELECT 
            concat( a.Nombre, " ", a.Primer_Apellido, " ", a.Segundo_Apellido) AS Alumno,
            a.Nc,
            pe.Nombre,
            g.Semestre,
            SUM(ti.Horas) AS Horas_Individual,
            SUM(tg.Horas) AS Horas_Grupal
            #GROUP_CONCAT(d.Nombre) AS Departamento
            FROM
                    tutorado AS tu
                JOIN alumno AS a ON a.Id = tu.Id_Alumno
                JOIN grupo AS g ON g.Id = tu.Id_Grupo
                JOIN programa_educativo AS pe ON pe.Id = g.Id_Programa
                LEFT JOIN tutoria_grupal AS tg ON tg.Id_Grupo = g.Id
                JOIN actividades AS ac ON ac.Id = tg.Id_Actividades
                LEFT JOIN tutoria_individual AS ti ON ti.Id_Tutorado = tu.Id
                #JOIN canalizacion AS c ON c.Id_Tutoria = ti.Id
                #JOIN departamento AS d ON d.Id = c.Id_Departamento
            WHERE
                g.Id = $id
            GROUP BY tu.Id
            EOL;
        $query = $this->db->query($sql);
        $rows = $query->getCustomResultObject(\App\Entities\Tutorias\Tutorado::class);
        return $rows;
    }
    public function contParticipantes(int $id)
    {
        $sql = <<<EOL
            SELECT COUNT(*) AS cantidad FROM tutorado AS t WHERE t.Id_Grupo = $id
            EOL;
        $query = $this->db->query($sql);
        $rows = $query->getRow(1, \App\Entities\Tutorias\Tutorado::class);
        return $rows;
    }
    public function contHombres(int $id)
    {
        $sql = <<<EOL
            SELECT 
            COUNT(*) AS cantidad 
            FROM 
                    tutorado AS t 
                JOIN alumno AS a ON a.Id = t.Id_Alumno 
            WHERE t.Id_Grupo =$id AND a.Sexo = 'H'
            EOL;
        $query = $this->db->query($sql);
        $rows = $query->getRow(1, \App\Entities\Tutorias\Tutorado::class);
        return $rows;
    }
    public function contMujeres(int $id)
    {
        $sql = <<<EOL
        SELECT COUNT(*) AS cantidad FROM tutorado AS t
        JOIN alumno AS a ON a.Id = t.Id_Alumno
        WHERE t.Id_Grupo =$id AND a.Sexo = 'M'
        EOL;
        $query = $this->db->query($sql);
        $rows = $query->getRow(1, \App\Entities\Tutorias\Tutorado::class);
        return $rows;
    }

    /**
     * Busca los grupos del tutor
     * @param int $id ID Tutor
     * @return array
     */
    public function findGrupo(int $id)
    {
        $desarrollo = Schema::identifier('default');
        $sql = <<<EOL
        SELECT 
        g.Id,
        g.Nombre,
        g.Semestre,
        pe.Nombre AS Periodo,
        p.Nombre AS Carrera
        FROM
            {$desarrollo}.usuario AS u
            JOIN tutor AS t ON t.Id_Usuario = u.Id
            JOIN grupo AS g ON g.Id_Tutor = t.Id
            JOIN periodo_escolar AS pe ON pe.Id = g.Id_Periodo
            JOIN programa_educativo AS p ON p.Id =g.Id_Programa
        WHERE
            t.Id = $id  
            AND IF(pe.Termina IS NOT NULL, pe.termina >= NOW(), TRUE)
        EOL;
        $query = $this->db->query($sql);
        $rows = $query->getCustomResultObject(\App\Entities\Tutorias\Tutorado::class);
        return $rows;
    }

    /**
     * Muestra la lista de assistencia de tutorados en el grupo
     * @param int $id ID Grupo Tutoria
     * @return array
     */
    public function showAsistencia(int $id): array
    {
        $sql = <<<EOL
            SELECT 
                    COUNT(asi.Id) AS asistencia,
                    CONCAT(a.Nombre, ' ', a.Primer_Apellido, ' ', a.Segundo_Apellido) AS Nombre,
                    GROUP_CONCAT(t.Id) AS Id_Tutorado,
                    t.Id AS Id_Tutorado, 
                    a.Nc, 
                    a.Curp, 
                    a.Sexo,
                    pe.Nombre AS Programa,
                    GROUP_CONCAT(asi.Fecha) AS Fecha_Asistencia
                FROM tutoria_grupal
                JOIN tutorado AS t ON t.Id_Grupo = tutoria_grupal.Id_Grupo
                JOIN alumno AS a ON a.Id = t.Id_Alumno 
                JOIN grupo ON grupo.Id = tutoria_grupal.Id_Grupo
                JOIN programa_educativo AS pe ON pe.Id = grupo.Id_Programa
                LEFT JOIN asistencia AS asi ON tutoria_grupal.Id = asi.Id_Tutoria AND asi.Id_Tutorado = t.Id
            WHERE tutoria_grupal.Id = $id
            GROUP BY t.Id;
        EOL;
        $query = $this->db->query($sql);
        $rows = $query->getCustomResultObject(\App\Entities\Tutorias\Tutorado::class);
        return $rows;
    }

    /**
     * Muestra la lista de acreditados en el grupo
     * @param int $id ID Grupo Tutoria
     * @return array
     */
    public function showAcreditados(int $id): array
    {
        $sql = <<<'SQL'
            SELECT
                COUNT(DISTINCT acre.Id) AS acreditado,
                CONCAT(a.Nombre, ' ', a.Primer_Apellido, ' ', a.Segundo_Apellido) AS Nombre,
                t.Id AS Id_Tutorado,
                a.Nc,
                pe.Nombre AS Programa,
                COUNT(DISTINCT asi.Id_Tutoria) AS Act_Asist,
                COUNT(DISTINCT tg.Id) AS Num_actividades
            FROM grupo g
            JOIN tutorado t ON t.Id_Grupo = g.Id
            JOIN alumno a ON a.Id = t.Id_Alumno
            JOIN programa_educativo pe ON pe.Id = g.Id_Programa
            LEFT JOIN tutoria_grupal tg ON tg.Id_Grupo = g.Id
            LEFT JOIN acreditado acre ON acre.Id_Tutorado = t.Id
            LEFT JOIN asistencia asi ON asi.Id_Tutoria = tg.Id AND asi.Id_Tutorado = t.Id
            WHERE g.Id = ?
            GROUP BY t.Id, a.Id, pe.Id
            SQL;

        return $this->db->query($sql, [$id])->getCustomResultObject(\App\Entities\Tutorias\Tutorado::class);
    }
}
