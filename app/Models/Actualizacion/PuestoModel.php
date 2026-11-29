<?php

namespace App\Models\Actualizacion;

use CodeIgniter\Model;


class PuestoModel extends Model
{
    protected $table      = 'usuario_puesto';
    protected $primaryKey = 'Id';

    protected $useAutoIncrement = true;

    protected $returnType     = 'array';
    protected $useSoftDeletes = false;

    protected $allowedFields = [ 'Id_Usuario', 'Id_Organigrama', 'Inicia', 'Termina'];

    protected $useTimestamps = false;
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';
    protected $deletedField  = 'deleted_at';

    protected $validationRules    = [];
    protected $validationMessages = [];
    protected $skipValidation     = false;

    public function addPuesto(int $userId, int $organigramId): int
    {
        return (int) $this->insert([
            'Id_Usuario' => $userId,
            'Id_Organigrama' => $organigramId,
            'Inicia' => date('Y-m-d'),
        ]);
    }
}
