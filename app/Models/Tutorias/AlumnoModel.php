<?php

namespace App\Models\Tutorias;

use CodeIgniter\Model;
use App\Entities\Tutorias\Alumno;

class AlumnoModel extends Model
{
    protected $DBGroup       = 'tutorias';  // <<<--Usar otra BD---->>>
    protected $table         = 'alumno';
    protected $primaryKey    = 'Id';
    protected $allowedFields = ['Id', 'Nombre', 'Primer_Apellido', 'Segundo_Apellido', 'Curp', 'Nc', 'Sexo'];
    protected $returnType    = Alumno::class;

    public function get(int $id)
    {
        return $this->where('Id', $id)->first();
    }

    public function findAlumn(?int $tutorUser = null, ?int $excludeGroup = null): array
    {
        $students = $this->db->table('alumno a')->select("a.Id, CONCAT(a.Nombre, ' ', a.Primer_Apellido, ' ', a.Segundo_Apellido) AS Nombre, a.Nc, a.Curp, a.Sexo", false);
        if ($tutorUser !== null) {
            $today = date('Y-m-d');
            $members = $this->db->table('tutorado t')->select('t.Id_Alumno')
                ->join('grupo g', 'g.Id = t.Id_Grupo')->join('tutor tu', 'tu.Id = g.Id_Tutor')
                ->where('tu.Id_Usuario', $tutorUser)->where('tu.Inicia <=', $today)
                ->groupStart()->where('tu.Termina', null)->orWhere('tu.Termina >=', $today)->groupEnd();
            $students->whereIn('a.Id', $members);
        }
        if ($excludeGroup !== null) {
            $members = $this->db->table('tutorado t')->select('t.Id_Alumno')->where('t.Id_Grupo', $excludeGroup);
            $students->whereNotIn('a.Id', $members);
        }

        return $students->get()->getCustomResultObject(Alumno::class);
    }

    public function findCarrera()
    {
        $sql = <<<EOL
            SELECT * FROM programa_educativo
            EOL;
        $query = $this->db->query($sql);
        $rows = $query->getCustomResultObject(Alumno::class);
        return $rows;
    }

    public function findTutorados(int $id)
    {
        $sql = <<<EOL
            SELECT 
            CONCAT(a.Nombre, ' ', a.Primer_Apellido, ' ', a.Segundo_Apellido) AS Nombre,
            a.Id,
            a.Nc,
            a.Curp,
            a.Sexo
            FROM
                tutorias.tutorado AS t
                JOIN grupo AS g ON g.Id = t.Id_Grupo
                JOIN alumno AS a ON a.Id = t.Id_Alumno
            WHERE
                g.Id = $id
            EOL;
        $query = $this->db->query($sql);
        $rows = $query->getCustomResultObject(Alumno::class);
        return $rows;
    }

    public function findListaTutorados(int $id)
    {
        $sql = <<<EOL
        SELECT CONCAT(a.Nombre, ' ', a.Primer_Apellido, ' ', a.Segundo_Apellido) AS Nombre, a.Id, a.Nc, a.Curp, a.Sexo
        FROM
            tutorias.tutoria_grupal
            JOIN tutorias.tutorado AS t ON t.Id_Grupo = tutoria_grupal.Id_Grupo
            JOIN alumno AS a ON a.Id = t.Id_Alumno
            JOIN tutorias.grupo ON grupo.Id = tutoria_grupal.Id_Grupo
        WHERE tutoria_grupal.Id = $id
        EOL;

        $query = $this->db->query($sql);
        $rows = $query->getCustomResultObject(Alumno::class);
        return $rows;
    }
}
