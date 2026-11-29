<?php

namespace App\Controllers\Tutorias;

use App\Controllers\BaseController;
use App\Libraries\TutoriasAccess;
use App\Models\Tutorias\CanalizacionModel;
use App\Models\Tutorias\IndividualModel;
use App\Models\Tutorias\TutoradoModel;
use App\Entities\Tutorias\Canalizacion as CanalizacionEntity;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\ResponseInterface;

class Canalizacion extends BaseController
{
    private $tutoradoM;
    private $individualM;
    private $canalizacionM;
    private $canalizacionEntity;

    public function __construct()
    {
        $this->tutoradoM = new TutoradoModel();
        $this->individualM = new IndividualModel();
        $this->canalizacionM = new CanalizacionModel();
        $this->canalizacionEntity = new CanalizacionEntity();
    }
    public function index()
    {
        //
    }

    /**
     * Muestra la lista de canalizaciones individuales
     * @param int $id
     * @param int $id_grupo
     * @return ResponseInterface
     */
    public function showIndividuales(int $id, int $id_grupo): ResponseInterface
    {
        $group = (new TutoriasAccess())->group($id_grupo);
        TutoriasAccess::require((int) $group['Id_Tutor'] === $id);
        $canalizaciones = $this->tutoradoM->tutoradosIndividualesRev1($id, $id_grupo);

        $data = [
            'title'          => 'Tutorados',
            'canalizaciones' => $canalizaciones,
            'ID_Grupo'       => $id_grupo,
        ];
        return $this->response
            ->setBody(
                view('templates/header', $data)
                    . view('Tutorias/tutorado/tutorados_canalizacion')
                    . view('templates/footer')
            )
            ->setStatusCode(ResponseInterface::HTTP_OK)
            ->setContentType('text/html');
    }

    /**
     * Muestra la vista para agregar una canalizacion individual
     * @param int $id_grupo
     * @return ResponseInterface
     */
    public function showAddIndividual(int $id_grupo): ResponseInterface
    {
        $access = new TutoriasAccess();
        $group = $access->group($id_grupo, true);
        $tutorado = $access->members($id_grupo)->select('t.Id, a.Nombre, a.Primer_Apellido, a.Segundo_Apellido')
            ->join('alumno a', 'a.Id = t.Id_Alumno')->get()->getResultArray();
        $ntutorado  = [];
        foreach ($tutorado as $t) {
            $ntutorado[$t['Id']] = trim(implode(' ', [$t['Nombre'], $t['Primer_Apellido'], $t['Segundo_Apellido']]));
        }
        $data = [
            'title'        => 'Agregar almuno a tutoría individual',
            'tutorado'     => $ntutorado,
            'grupo'        => $id_grupo,
            'idTutor'      => $group['Id_Tutor'],
        ];

        return $this->response
            ->setBody(
                view('templates/header', $data)
                    . view('Tutorias/tutorado/tutorado_agregarIndividual')
                    . view('templates/footer')
            )
            ->setStatusCode(ResponseInterface::HTTP_OK)
            ->setContentType('text/html');
    }

    /**
     * Agrega una nueva canalizacion individual
     * @param int $id_grupo
     * @return ResponseInterface
     */
    public function addIndividual(int $id_grupo): ResponseInterface
    {
        $access = new TutoriasAccess();
        $group = $access->group($id_grupo, true);
        helper('form');

        $post = $this->request->getPost(['Id_Tutorado', 'Horas', 'Fecha']);

        $sonValidos = $this->validateData($post, [
            'Id_Tutorado'   => 'required|is_natural_no_zero',
            'Horas'         => 'required|decimal|greater_than[0]|less_than_equal_to[9999.99]',
            'Fecha'         => 'required|valid_date[Y-m-d]',
        ]);

        if (!$sonValidos || !$access->dateInGroup($group, $post['Fecha'])
            || !$access->validSelection([$post['Id_Tutorado']], $access->members($id_grupo), 't.Id')) {
            session()->setFlashdata('error', $this->validator->getErrors() ?: ['Revise la fecha y el tutorado.']);
            return $this->response->redirect(url_to('\\' . Canalizacion::class . '::showAddIndividual', $id_grupo));
        }

        $tutoria = $this->canalizacionEntity;
        $tutoria->Id_Tutorado   = $post['Id_Tutorado'];
        $tutoria->Horas         = $post['Horas'];
        $tutoria->Fecha         = $post['Fecha'];

        if (!$this->individualM->insert($tutoria)) {
            return redirect()->back()->withInput()->with('error', ['No se pudo guardar la tutoría individual.']);
        }
        return $this->response->redirect(url_to('\\' . Canalizacion::class . '::showCanalizacion', $group['Id_Tutor'], $id_grupo));
    }

    /**
     * Muestra los grupos de canalizaciones
     * @param int $id ID Tutor
     * @param int $id_grupo
     * @throws PageNotFoundException
     * @return ResponseInterface
     */
    public function showCanalizacion(int $id, int $id_grupo): ResponseInterface
    {
        $group = (new TutoriasAccess())->group($id_grupo);
        TutoriasAccess::require((int) $group['Id_Tutor'] === $id);
        $canalizaciones = $this->tutoradoM->tutoradosIndividualesRev1($id, $id_grupo);

        $data = [
            'title'          => 'Tutoria Individual',
            'canalizaciones' => $canalizaciones,
            'ID_Grupo'       => $id_grupo,
        ];
        return $this->response
            ->setBody(
                view('templates/header', $data)
                    . view('Tutorias/tutorado/tutorados_canalizacion')
                    . view('templates/footer')
            )
            ->setStatusCode(ResponseInterface::HTTP_OK)
            ->setContentType('text/html');
    }

    /**
     * Menu para agregar un tutorado a un grupo de canalizacion
     * @param int $idAlumno
     * @param int $idGrupo
     * @return ResponseInterface
     */
    public function showAddCanalizacion(int $idAlumno, int $idGrupo): ResponseInterface
    {
        $access = new TutoriasAccess();
        $group = $access->group($idGrupo, true);
        TutoriasAccess::require($access->members($idGrupo)->where('t.Id_Alumno', $idAlumno)->countAllResults() > 0);
        $tutoria = $this->tutoradoM->tutoradosTutoria($idAlumno, $idGrupo);
        TutoriasAccess::require($tutoria !== null);

        $departamento   = $this->canalizacionM->findDepartamento();
        $ndepartamento  = [];

        foreach ($departamento as $d) {
            $ndepartamento[$d->Id] = $d->Nombre;
        }

        $data = [
            'title'        => 'Crear un nueva canalización',
            'tutoria'      => $tutoria,
            'Id_Alumno'    => $idAlumno,
            'Id_Grupo'      => $idGrupo,
            'idTutor'       => $group['Id_Tutor'],
            'departamento' => $ndepartamento,
        ];

        return $this->response
            ->setBody(
                view('templates/header', $data)
                    . view('Tutorias/tutorado/tutorado_canalizacion_add')
                    . view('templates/footer')
            )
            ->setStatusCode(ResponseInterface::HTTP_OK)
            ->setContentType('text/html');
    }

    /**
     * Agrega un tutorado a un grupo de canalizacion
     * @param int $idAlumno
     * @param int $idGrupo
     * @return ResponseInterface|string
     */
    public function addCanalizacion(int $idAlumno, int $idGrupo)
    {
        $access = new TutoriasAccess();
        $group = $access->group($idGrupo, true);

        helper('form');
        $post = $this->request->getPost(['Id_Departamento', 'Id_Tutoria', 'Fecha', 'Diagnostico', 'Actividades']);

        $sonValidos = $this->validateData($post, [
            'Id_Departamento'    => 'required|is_natural_no_zero',
            'Id_Tutoria'         => 'required|is_natural_no_zero',
            'Fecha'              => 'required|valid_date[Y-m-d]',
            'Diagnostico'        => 'required|max_length[255]|min_length[3]',
            'Actividades'        => 'required|max_length[255]|min_length[3]',

        ]);

        $individuals = $access->members($idGrupo)->where('t.Id_Alumno', $idAlumno)
            ->join('tutoria_individual i', 'i.Id_Tutorado = t.Id');
        if (!$sonValidos || !$access->dateInGroup($group, $post['Fecha'])
            || !$access->validSelection([$post['Id_Tutoria']], $individuals, 'i.Id')
            || !in_array((int) $post['Id_Departamento'], array_map(static fn ($department) => (int) $department->Id, $this->canalizacionM->findDepartamento()), true)) {
            session()->setFlashdata('error', $this->validator->getErrors() ?: ['Revise la tutoría, el departamento y la fecha.']);
            return $this->response->redirect(url_to('\\' . Canalizacion::class . '::showAddCanalizacion', $idAlumno, $idGrupo));
        }

        $tutoria = $this->canalizacionEntity;
        $tutoria->Id_Departamento   = $post['Id_Departamento'];
        $tutoria->Id_Tutoria        = $post['Id_Tutoria'];
        $tutoria->Fecha             = $post['Fecha'];
        $tutoria->Diagnostico       = $post['Diagnostico'];
        $tutoria->Actividades       = $post['Actividades'];

        if (!$this->canalizacionM->save($tutoria)) {
            session()->setFlashdata('error', 'Error a guardar los datos de la canalizacion.');
            return $this->response->redirect(url_to('\\' . Canalizacion::class . '::showAddCanalizacion', $idAlumno, $idGrupo));
        }

        session()->setFlashdata('mensaje', 'Canalizacion guardada exitosamente.');
        return $this->response->redirect(url_to('\\' . Canalizacion::class . '::alumnoCanalizacion', $idAlumno, $idGrupo));
    }

    /**
     * Muestra los tutorados canalizados por el tutor
     * @param int $idAlumno
     * @param int $idGrupo
     * @return ResponseInterface
     */
    public function alumnoCanalizacion(int $idAlumno, int $idGrupo): ResponseInterface
    {
        $access = new TutoriasAccess();
        $access->group($idGrupo);
        TutoriasAccess::require($access->members($idGrupo)->where('t.Id_Alumno', $idAlumno)->countAllResults() > 0);
        $canalizacion = $this->tutoradoM->canalizacionAlumno($idAlumno, $idGrupo);
        $tutoria = $this->tutoradoM->tutoria($idAlumno, $idGrupo);

        $data = [
            'title'             => 'Canalizaciones del alumno',
            'canalizacion'      => $canalizacion,
            'tutoria'           => $tutoria,
        ];

        return $this->response
            ->setBody(
                view('templates/header', $data)
                    . view('Tutorias/tutorado/tutorado_canalizaciones')
                    . view('templates/footer')
            )
            ->setStatusCode(ResponseInterface::HTTP_OK)
            ->setContentType('text/html');
    }
}
