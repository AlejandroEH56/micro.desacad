<?php

namespace App\Models\Tutorias;

use App\Database\Schema;
use CodeIgniter\Model;

class TutorModel extends Model
{
    protected $DBGroup       = 'tutorias';  // <<<--Usar otra BD---->>>
    protected $table         = 'tutor';
    protected $primaryKey    = 'Id';
    protected $allowedFields = ['Id', 'Id_Usuario', 'Inicia', 'Termina'];
    protected $returnType    = \App\Entities\Tutorias\Tutor::class;

    /**
     * Devuelve los datos del tutor
     * @param int $id
     * @return array|object|null
     */
    public function get(int $id)
    {
        return $this->where('Id', $id)->first();
    }

    /**
     * Devuelve el id del tutor
     * @param int $id ID Usuario
     * @return array|object|null
     */
    public function getTutorId(int $id)
    {
        $today = date('Y-m-d');

        return $this->select('Id')->where('Id_Usuario', $id)->where('Inicia <=', $today)
            ->groupStart()->where('Termina', null)->orWhere('Termina >=', $today)->groupEnd()
            ->orderBy('Inicia', 'DESC')->orderBy('Id', 'DESC')->first();
    }

    public function findUsuarios()
    {
        $desarrollo = Schema::identifier('default');
        $sql = <<<EOL
        SELECT
        u.Id AS Id_Usuario,
        CONCAT(u.Nombre, " ", u.Primer_Apellido, " ", u.Segundo_Apellido) AS Nombre
        FROM
                {$desarrollo}.usuario AS u
            JOIN {$desarrollo}.usuario_puesto AS up ON up.Id_Usuario = u.Id
            JOIN {$desarrollo}.organigrama AS o ON o.Id = up.Id_Organigrama
        LEFT JOIN tutor AS t ON t.Id_Usuario = u.Id
        WHERE
            (o.Cargo_H = 'Docente' OR o.Cargo_M = 'Docente')
            AND (t.Id_Usuario IS NULL OR t.Termina <= CURDATE())  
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
            u.Id AS Id_Usuario,
            concat( u.Nombre, " ", u.Primer_Apellido, " ", u.Segundo_Apellido) AS Nombre,
            o.Nombre AS Puesto,
            t.Inicia,
            t.Termina,
            t.Id
            FROM 
                    {$desarrollo}.usuario AS u
                JOIN tutor AS t ON t.Id_Usuario = u.Id
                JOIN {$desarrollo}.usuario_puesto AS up ON up.Id_Usuario = u.Id
                JOIN {$desarrollo}.organigrama AS o ON o.Id = up.Id_Organigrama
            WHERE
                o.Cargo_H = 'Docente'
                OR
                o.Cargo_M = 'Docente'  
            EOL;
        $query = $this->db->query($sql);
        $rows = $query->getCustomResultObject(\App\Entities\Tutorias\Tutorado::class);
        return $rows;
    }
}
