<?php

namespace App\Controllers\Actualizacion;

use App\Controllers\BaseController;
use Config\Database;
use RuntimeException;
use Throwable;
use App\Models\Actualizacion\UsuarioModel;
use App\Entities\Actualizacion\Usuario as UsuarioEntity;
use App\Models\Actualizacion\GradoModel;
use App\Entities\Actualizacion\Grado as GradoEntity;
use App\Models\Actualizacion\PuestoModel;
use App\Entities\Actualizacion\Puesto as PuestoEntity;
use CodeIgniter\Exceptions\PageNotFoundException;

class Usuario extends BaseController
{
    public function showAll()
    {
        $model = model(UsuarioModel::class);

        $usuarios = $model->userAll();

        $data = [
            'title' => 'Usuarios',
            'usuarios' => $usuarios,
        ];

        return view('templates/header', $data)
            . view('Actualizacion/usuario/usuario_lista', $data)
            . view('templates/footer');
    }

    public function userShow(int $id = 0)
    {
        $data = [
            'title' => 'Usuario',
            'usuario' => $this->findAccount($id),
            'id_usuario' => $id,
        ];
        return view('templates/header', $data)
            . view('Actualizacion/usuario/usuario_show', $data)
            . view('templates/footer');
    }

    private function findAccount(int $id): UsuarioEntity
    {
        $usuario = model(UsuarioModel::class)->userCuenta($id);
        if ($usuario === null) {
            throw PageNotFoundException::forPageNotFound('No se encontró el usuario.');
        }

        return $usuario;
    }

    /**
     * Crea un nuevo usuario con puesto y rol
     * @return string|\CodeIgniter\HTTP\RedirectResponse|\CodeIgniter\HTTP\ResponseInterface
     */
    public function create()
    {
        helper('form');

        $data = [
            'title' => 'Crear un nuevo usuario'
        ];
        $pmodel = model(UsuarioModel::class);
        $puestos = $pmodel->userPuesto();
        $npuestos = [];
        foreach ($puestos as $p) {
            $npuestos[$p->Id] = $p->Nombre;
        }

        $data['puestos'] = $npuestos;
        if ($this->request->is('get')) {
            return view('templates/header', $data)
                . view('Actualizacion/usuario/usuario_crear')
                . view('templates/footer');
        }

        $post = $this->request->getPost(['Id', 'Nombre', 'Primer_Apellido', 'Segundo_Apellido', 'Curp', 'Rfc', 'Sexo', 'Email', 'Id_Organigrama', 'Nivel', 'Carrera', 'Nombre_C', 'Siglas', 'Password', 'pass_confirm']);

        $sonValidos = $this->validateData($post, [
            'Nombre'            => 'required|max_length[255]|min_length[3]',
            'Primer_Apellido'   => 'required|max_length[255]|min_length[3]',
            'Segundo_Apellido'  => 'required|max_length[255]|min_length[3]',
            'Curp'              => 'required|max_length[18]',
            'Rfc'               => 'required|max_length[13]',
            'Sexo'              => 'required|in_list[H,M]',
            'Email'             => 'required|max_length[254]|valid_email|is_unique[usuario.Email]',
            'Id_Organigrama'    => 'required|is_natural_no_zero|is_not_unique[organigrama.Id]',
            'Password'          => 'required|max_length[255]|min_length[10]',
            'pass_confirm'      => 'required|max_length[255]|matches[Password]',
            'Nivel'             => 'required|in_list[Licenciatura,Especialidad,Maestria,Doctorado]',
            'Carrera'           => 'required|max_length[255]|min_length[3]',
            'Nombre_C'          => 'required|max_length[255]|min_length[3]',
            'Siglas'            => 'required|max_length[50]',
        ]);

        if (! $sonValidos) {
            return view('templates/header', $data)
                . view('Actualizacion/usuario/usuario_crear')
                . view('templates/footer');
        }

        $model =  model(UsuarioModel::class);
        $modelg = model(GradoModel::class);
        $modelp = model(PuestoModel::class);

        $usuario = new UsuarioEntity();
        $usuario->Nombre            = $post['Nombre'];
        $usuario->Primer_Apellido   = $post['Primer_Apellido'];
        $usuario->Segundo_Apellido  = $post['Segundo_Apellido'];
        $usuario->Curp              = $post['Curp'];
        $usuario->Rfc               = $post['Rfc'];
        $usuario->Email             = $post['Email'];
        $usuario->Sexo              = $post['Sexo'];
        $usuario->Password          = password_hash($post['Password'], PASSWORD_DEFAULT);
        $grado = [];
        $grado['Nivel']             = $post['Nivel'];
        $grado['Carrera']           = $post['Carrera'];
        $grado['Nombre']          = $post['Nombre_C'];
        $grado['Siglas']            = $post['Siglas'];

        $saved = $this->saveWithPosition((int) $post['Id_Organigrama'], static function () use ($model, $modelg, $usuario, $grado): int {
            $userId = $model->insert($usuario);
            if (!$userId || !$modelg->addGrado((int) $userId, $grado)) {
                throw new RuntimeException('No se pudo guardar el usuario y su grado.');
            }

            return (int) $userId;
        });

        return redirect()->to(url_to('\\' . self::class . '::create'))
            ->with($saved ? 'mensaje' : 'error', $saved ? 'Usuario creado.' : 'No se pudo crear la cuenta con el puesto seleccionado.');
    }

    private function saveWithPosition(int $organigramId, callable $prepareUser): bool
    {
        $db = Database::connect();
        if (!$db->transBegin()) {
            return false;
        }

        $roleId = $this->obtenerOrganigramaRolID($organigramId);
        $positionId = 0;
        $assigned = false;
        $committed = false;

        try {
            $rbac = service('rbac');
            $prefix = $rbac->tablePrefix();
            $role = \Jf::$Db->prepare("SELECT ID FROM {$prefix}roles WHERE ID = ?");
            $role->execute([$roleId]);
            if (!$role->fetchColumn()) {
                throw new RuntimeException('El rol asociado al puesto no existe.');
            }

            $userId = $prepareUser($db);
            $positionId = model(PuestoModel::class)->addPuesto($userId, $organigramId);
            if (!$positionId || !$db->transStatus()) {
                throw new RuntimeException('No se pudo guardar el puesto.');
            }

            $assigned = $rbac->Users->assign($roleId, $positionId);
            if (!$assigned) {
                throw new RuntimeException('No se pudo asignar el rol al puesto.');
            }

            $committed = $db->transCommit();

            return $committed;
        } catch (Throwable $exception) {
            log_message('error', 'No se pudo guardar el puesto y su rol: {message}', ['message' => $exception->getMessage()]);

            return false;
        } finally {
            if (!$committed) {
                $db->transRollback();
                if ($assigned) {
                    try {
                        $rbac->Users->unassign($roleId, $positionId);
                    } catch (Throwable $exception) {
                        log_message('critical', 'No se pudo revertir el rol del puesto {id}.', ['id' => $positionId]);
                    }
                }
            }
        }
    }

    private function obtenerOrganigramaRolID(int $idOrganigrama): int
    {
        /*
        * Nota: En este arreglo sustitiyes los Id que abarcara cada ROL
        * Ejemplo: 'SuperAdmin' => [50, 61, 70] incluye los Id(s) del puesto(s) que podrian considerarse un ADMINISTRADOR
        */
        // Lista de arrays con los IDs del organigrama
        $puestosOrganigrama = [
            'administrador' => [4],
            'docentes'      => [37, 34, 33, 32, 31, 30, 29, 28],
            'instructor'    => [35],
            'empleado'      => [38, 36, 27, 26, 25, 24, 23, 22, 21, 20, 19, 18, 17, 16, 14, 13, 12, 11, 10, 9, 8, 7, 6, 5, 3],
            'direccion'     => [15, 2, 1],
        ];
        foreach ($puestosOrganigrama as $rol => $ids) {
            if (in_array($idOrganigrama, $ids)) {
                // Usar match para retornar un valor basado en el rol encontrado
                return match ($rol) {
                    'docentes'       => 3, // RoleID para docentes
                    'instructor'     => 4,
                    'direccion'      => 6,
                    'administrador'  => 2,
                    default          => 5, // RoleID por defecto (Empleado)
                };
            }
        }
        return 5;
    }

    public function update(int $id = 0)
    {
        $data = [
            'title'  => 'Actualiza el usuario',
            'usuario' => $this->findAccount($id),
            'id_usuario' => $id,
        ];
        $pmodel = model(UsuarioModel::class);
        $puestos = $pmodel->userPuesto();
        $npuestos = [];
        foreach ($puestos as $p) {
            $npuestos[$p->Id] = $p->Nombre;
        }

        $data['puestos'] = $npuestos;
        if ($this->request->is('get')) {
            return view('templates/header', $data)
                . view('Actualizacion/usuario/usuario_update')
                . view('templates/footer');
        }
    }

    public function updateUser()
    {
        $post = $this->request->getPost(['Id', 'Id_Organigrama']);
        if (!$this->validateData($post, [
            'Id' => 'required|is_natural_no_zero',
            'Id_Organigrama' => 'required|is_natural_no_zero|is_not_unique[organigrama.Id]',
        ])) {
            return redirect()->back()->withInput();
        }

        $userId = (int) $post['Id'];
        $organigramId = (int) $post['Id_Organigrama'];
        $this->findAccount($userId);
        $saved = $this->saveWithPosition($organigramId, static function ($db) use ($userId): int {
            $lock = $db->DBDriver === 'MySQLi' ? ' FOR UPDATE' : '';
            $user = $db->query('SELECT Id FROM usuario WHERE Id = ?' . $lock, [$userId]);
            if (!$user || !$user->getRowArray()) {
                throw new RuntimeException('No se encontró el usuario del puesto.');
            }

            $today = date('Y-m-d');
            $position = $db->table('usuario_puesto')->where('Id_Usuario', $userId)
                ->where('Inicia <=', $today)->groupStart()->where('Termina', null)->orWhere('Termina >', $today)->groupEnd();
            if (!$position->update(['Termina' => $today])) {
                throw new RuntimeException('No se pudo cerrar el puesto anterior.');
            }

            return $userId;
        });

        return redirect()->to(url_to('\\' . self::class . '::update', $userId))
            ->with($saved ? 'mensaje' : 'error', $saved ? 'Puesto actualizado.' : 'No se pudo guardar el nuevo puesto.');
    }

    public function updateAccount(int $id = 0)
    {
        $data = [
            'title'  => 'Actualiza la cuenta usuario',
            'usuario' => $this->findAccount($id),
            'id_usuario' => $id,
        ];
        $pmodel = model(UsuarioModel::class);
        $puestos = $pmodel->userPuesto();
        $npuestos = [];
        foreach ($puestos as $p) {
            $npuestos[$p->Id] = $p->Nombre;
        }
        $data['puestos'] = $npuestos;
        if ($this->request->is('get')) {
            return view('templates/header', $data)
                . view('Actualizacion/usuario/usuario_account')
                . view('templates/footer');
        }
    }
    public function actualizar()
    {
        $model = model(UsuarioModel::class);

        $post = $this->request->getPost(['Id', 'Nombre', 'Primer_Apellido', 'Segundo_Apellido', 'Curp', 'Rfc', 'Sexo']);

        $sonValidos = $this->validateData($post, [
            'Id'               => 'required|is_natural_no_zero',
            'Nombre'           => 'required|max_length[255]|min_length[3]',
            'Primer_Apellido'  => 'required|max_length[255]',
            'Segundo_Apellido' => 'permit_empty|max_length[255]',
            'Curp'             => 'permit_empty|max_length[19]',
            'Rfc'              => 'permit_empty|max_length[14]',
            'Sexo'             => 'required|in_list[H,M]',
        ]);

        if (! $sonValidos) {
            return redirect()->back()->withInput();
        }
        $id = (int) $post['Id'];
        if ($model->get($id) === null) {
            throw PageNotFoundException::forPageNotFound('No se encontró el usuario.');
        }
        unset($post['Id']);
        if (!$model->update($id, $post)) {
            return redirect()->back()->withInput();
        }
        return $this->response->redirect(url_to('\\' . Usuario::class . '::showAll'));
    }
    public function updateGrado(int $id = 0)
    {
        helper('form');

        $data = [
            'title' => 'Agregar un grado académico',
            'usuario' => $this->findAccount($id),
            'id_usuario' => $id,
        ];

        if ($this->request->is('get')) {
            return view('templates/header', $data)
                . view('Actualizacion/usuario/usuario_grado')
                . view('templates/footer');
        }

        $post = $this->request->getPost(['Nivel', 'Carrera', 'Nombre_C', 'Siglas']);

        $sonValidos = $this->validateData($post, [
            'Nivel'             => 'required|in_list[Licenciatura,Especialidad,Maestria,Doctorado]',
            'Carrera'           => 'required|max_length[255]|min_length[3]',
            'Nombre_C'          => 'required|max_length[255]|min_length[3]',
            'Siglas'            => 'required|max_length[50]',
        ]);

        if (! $sonValidos) {
            return view('templates/header', $data)
                . view('Actualizacion/usuario/usuario_grado')
                . view('templates/footer');
        }

        $saved = model(GradoModel::class)->addGrado($id, [
            'Nivel' => $post['Nivel'],
            'Carrera' => $post['Carrera'],
            'Nombre' => $post['Nombre_C'],
            'Siglas' => $post['Siglas'],
        ]);

        return redirect()->to(url_to('\\' . self::class . '::updateGrado', $id))
            ->with($saved ? 'mensaje' : 'error', $saved ? 'Grado registrado.' : 'No se pudo guardar el grado.');
    }
}
