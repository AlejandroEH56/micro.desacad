<?php

namespace App\Controllers\Tutorias;

use App\Controllers\BaseController;
use App\Libraries\DateRange;
use App\Libraries\TutoriasAccess;

use App\Models\Tutorias\TutoradoModel;
use App\Entities\Tutorias\Tutorado as TutoradoEntity;
use App\Models\Tutorias\ActividadModel;
use App\Models\Tutorias\AlumnoModel;
use App\Models\Tutorias\TutorModel;
use App\Models\Tutorias\TutoriaModel;
use App\Entities\Tutorias\Tutoria as TutoriaEntity;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\ResponseInterface;

class Tutorado extends BaseController
{
    private $tutoradoM;
    public function __construct()
    {
        $this->tutoradoM = new TutoradoModel();
    }

    public function showTutores(): ResponseInterface
    {
        $tutorados = $this->tutoradoM->findTutor();

        $data = [
            'title' => 'Lista de Grupos',
            'tutorados' => $tutorados,
        ];

        return $this->response
            ->setBody(
                view('templates/headerTutoria', $data)
                    . view('Tutorias/tutorado/tutorado_lista')
                    . view('templates/footer')
            )
            ->setStatusCode(ResponseInterface::HTTP_OK)
            ->setContentType('text/html');
    }

    /**
     * Vista del formulario para actualizar los datos del tutor
     * @param int $id ID del tutor
     * @return ResponseInterface
     */
    public function showUpdateTutor(int $id = 0): ResponseInterface
    {
        $model = model(TutorModel::class);

        $data = [
            'title'  => 'Actualiza las fechas',
            'tutor'  => $model->get($id),
        ];
        return $this->response
            ->setBody(
                view('templates/Tutoria', $data)
                    . view('Tutorias/tutorado/tutor_editar')
                    . view('templates/footer')
            )
            ->setStatusCode(ResponseInterface::HTTP_OK)
            ->setContentType('text/html');
    }

    /**
     * Actualiza los datos del tutor
     * @param int $id ID del tutor
     * @return ResponseInterface
     */
    public function updateTutor(int $id = 0): ResponseInterface
    {

        $model = model(TutorModel::class);

        TutoriasAccess::require($model->get($id) !== null);
        $data = $this->request->getPost(['Id_Usuario', 'Inicia', 'Termina']);

        $sonValidos = $this->validateData($data, [
            'Id_Usuario'  => 'required|is_natural_no_zero',
            'Inicia'      => 'required|valid_date[Y-m-d]',
            'Termina'     => DateRange::END_RULES,
        ]);

        if (! $sonValidos) {
            session()->setFlashdata('error', $this->validator->getErrors());
            return $this->response->redirect(url_to('\\' . Tutorado::class . '::showUpdateTutor', $id));
        }

        $data['Termina'] = $data['Termina'] ?: null;
        if (!$model->update($id, $data)) {
            session()->setFlashdata('error', 'Error en el proceso de actualizar los datos del tutor.');
            return $this->response->redirect(url_to('\\' . Tutorado::class . '::showUpdateTutor', $id));
        }

        session()->setFlashdata('mensaje', 'Datos actualizados correctamente.');
        return $this->response->redirect(url_to('\\' . Tutor::class . '::showListaTutores'));
    }

    /**
     * Muestra las tutorias del asesor
     * @param int $id_grupo ID grupo asesor
     * @return ResponseInterface
     */
    public function showTutorias(int $id_grupo): ResponseInterface
    {
        (new TutoriasAccess())->group($id_grupo);
        $grupo = $this->tutoradoM->grupoId($id_grupo);
        if ($grupo === null) {
            throw PageNotFoundException::forPageNotFound('No se encontró el grupo de tutorías.');
        }

        $model = model(TutoriaModel::class);
        $tutorias = $model->findTutorias($id_grupo);

        $data = [
            'title' => 'Tutorias del Grupo',
            'tutorias' => $tutorias,
            'grupo'     => $grupo,
            'ID_Grupo_A' => $id_grupo, //Grupo del asesor
        ];

        return $this->response
            ->setBody(
                view('templates/headerTutoria', $data)
                    . view('Tutorias/tutorado/tutoria_mostrar')
                    . view('templates/footer')
            )
            ->setStatusCode(ResponseInterface::HTTP_OK)
            ->setContentType('text/html');
    }

    /**
     * MUestra el formulario para crear una nueva tutoria
     * @param int $idGrupo
     * @return ResponseInterface
     */
    public function showCreateTutoria(int $idGrupo): ResponseInterface
    {
        (new TutoriasAccess())->group($idGrupo, true);
        $grupo = $this->tutoradoM->grupoId($idGrupo);

        $amodel       = model(ActividadModel::class);
        $actividad    = $amodel->findActividad();
        $nactividad = [];
        foreach ($actividad as $a) {
            $nactividad[$a->Id] = $a->Descripcion;
        }

        $data = [
            'title'        => 'Crear una nueva tutoría',
            'actividad'    => $nactividad,
            'grupo'        => $grupo,
        ];

        return $this->response
            ->setBody(
                view('templates/headerTutoria', $data)
                    . view('Tutorias/tutorado/tutoria_crear')
                    . view('templates/footer')
            )
            ->setStatusCode(ResponseInterface::HTTP_OK)
            ->setContentType('text/html');
    }

    /**
     * Crea una nueva tutoria
     * @param int $idGrupo
     * @return ResponseInterface|string
     */
    public function createTutoria(int $idGrupo)
    {
        $access = new TutoriasAccess();
        $group = $access->group($idGrupo, true);

        helper('form');
        $post = $this->request->getPost(['Id_Grupo', 'Id_Actividades', 'Horas', 'Fecha']);

        $sonValidos = $this->validateData($post, [
            'Id_Grupo'       => 'required|is_natural_no_zero',
            'Id_Actividades' => 'required|is_natural_no_zero',
            'Horas'          => 'required|decimal|greater_than[0]|less_than_equal_to[9999.99]',
            'Fecha'          => 'required|valid_date[Y-m-d]',
        ]);

        if (!$sonValidos || (int) $post['Id_Grupo'] !== $idGrupo
            || !$access->dateInGroup($group, $post['Fecha'])
            || !model(ActividadModel::class)->find((int) $post['Id_Actividades'])) {
            return redirect()->to(url_to('\\' . self::class . '::showCreateTutoria', $idGrupo))
                ->withInput()->with('error', $this->validator->getErrors() ?: ['Revise el grupo, la actividad y la fecha del periodo.']);
        }

        $model =  model(TutoriaModel::class);

        $tutoria = new TutoriaEntity();
        $tutoria->Id_Grupo        = $idGrupo;
        $tutoria->Id_Actividades  = $post['Id_Actividades'];
        $tutoria->Horas           = $post['Horas'];
        $tutoria->Fecha           = $post['Fecha'];

        if (!$model->save($tutoria)) {
            session()->setFlashdata('error', ['error' => 'Error en el proceso de crear la tutoria.']);
            return $this->response->redirect(url_to('\\' . Tutorado::class . '::showCreateTutoria', $idGrupo));
        }
        session()->setFlashdata('mensaje', 'Tutoria creada exitosmente.');
        return $this->response->redirect(url_to('\\' . Tutorado::class . '::showTutorias', $idGrupo));
    }

    public function showAddTutorados(int $idGrupo): ResponseInterface
    {
        (new TutoriasAccess())->group($idGrupo, true);
        $grupo = $this->tutoradoM->grupoId($idGrupo);

        $amodel  = model(AlumnoModel::class);
        $alumnos = $amodel->findAlumn(excludeGroup: $idGrupo);

        $data = [
            'title' => 'Agregar Alumnos',
            'alumnos'   => $alumnos,
            'grupo'     => $grupo,
        ];
        return $this->response
            ->setBody(
                view('templates/headerTutoria', $data)
                    . view('Tutorias/tutorado/tutorado_addTutorados')
                    . view('templates/footer')
            )
            ->setStatusCode(ResponseInterface::HTTP_OK)
            ->setContentType('text/html');
    }

    public function addTutorados(int $idGrupo): ResponseInterface
    {
        $access = new TutoriasAccess();
        $access->group($idGrupo, true);
        helper('form');

        $post   = $this->request->getPost(['Id_Grupo', 'alumnos']);

        $alumnos = $post['alumnos'];
        $eligible = model(AlumnoModel::class)->builder()->whereNotIn(
            'Id',
            $access->members($idGrupo)->select('t.Id_Alumno')
        );
        if (!is_scalar($post['Id_Grupo']) || (string) $post['Id_Grupo'] !== (string) $idGrupo
            || !$access->validSelection($alumnos, $eligible)
            || !$this->tutoradoM->guardarTutorados($idGrupo, $alumnos)) {
            return redirect()->to(url_to('\\' . self::class . '::showAddTutorados', $idGrupo))
                ->with('error', ['Seleccione alumnos válidos que aún no pertenecen al grupo.']);
        }

        return redirect()->to(url_to('\\' . self::class . '::showTutorados', $idGrupo))
            ->with('mensaje', 'Alumnos agregados correctamente.');
    }

    public function showTutorados(int $id_grupo): ResponseInterface
    {
        (new TutoriasAccess())->group($id_grupo);
        $tutorados = $this->tutoradoM->findTutorado($id_grupo);
        $grupo     = $this->tutoradoM->grupoId($id_grupo);

        $amodel = model(AlumnoModel::class);
        $alumno = $amodel->findAlumn(excludeGroup: $id_grupo);
        $nalumno = [];
        foreach ($alumno as $a) {
            $nalumno[$a->Id] = $a->Nombre;
        }

        $data = [
            'title' => 'Lista de Tutorados',
            'tutorados' => $tutorados,
            'grupo'     => $grupo,
            'alumno'    => $nalumno,
        ];
        return $this->response
            ->setBody(
                view('templates/headerTutoria', $data)
                    . view('Tutorias/tutorado/tutorado_tutorados')
                    . view('templates/footer')
            )
            ->setStatusCode(ResponseInterface::HTTP_OK)
            ->setContentType('text/html');
    }

    public function addTutorado(): ResponseInterface
    {
        $group = $this->request->getPost('Id_Grupo');
        $student = $this->request->getPost('Id_Alumno');
        if ((!is_int($group) && !is_string($group)) || !filter_var($group, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])) {
            return redirect()->back()->with('error', ['Grupo inválido.']);
        }

        $access = new TutoriasAccess();
        $access->group((int) $group, true);
        $eligible = model(AlumnoModel::class)->builder()->whereNotIn(
            'Id',
            $access->members((int) $group)->select('t.Id_Alumno')
        );
        $saved = $access->validSelection([$student], $eligible)
            && $this->tutoradoM->guardarTutorados((int) $group, [$student]);

        return redirect()->to(url_to('\\' . self::class . '::showTutorados', $group))
            ->with($saved ? 'mensaje' : 'error', $saved ? 'Alumno agregado correctamente.' : ['Alumno inválido o ya registrado.']);
    }

    public function dataTutor(int $id)
    {
        (new TutoriasAccess())->tutor($id);
        $tutor = $this->tutoradoM->dataTutor($id);

        $data = [
            'title' => 'Tutorados',
            'tutor' => $tutor,
        ];

        return $this->response
            ->setBody(
                view('templates/headerTutoria', $data)
                    . view('Tutorias/tutorado/tutorado_tutor')
                    . view('templates/footer')
            )
            ->setStatusCode(ResponseInterface::HTTP_OK)
            ->setContentType('text/html');
    }

    public function findTutorados(int $id): ResponseInterface
    {
        (new TutoriasAccess())->user($id);
        $tutorados = $this->tutoradoM->findTutorados($id);
        $grupo     = $this->tutoradoM->grupoAlum($id);

        if (empty($tutorados)) {
            throw new PageNotFoundException('No se encontro un grupo' . $id);
        }

        $data = [
            'title' => 'Tutorados',
            'grupo'     => $grupo,
            'tutorados' => $tutorados,
        ];
        return $this->response
            ->setBody(
                view('templates/headerTutoria', $data)
                    . view('Tutorias/tutorado/tutorado_participantes')
                    . view('templates/footer')
            )
            ->setStatusCode(ResponseInterface::HTTP_OK)
            ->setContentType('text/html');
    }

    ///ELIMINAR
    public function findTutoria(int $idGrupo): ResponseInterface
    {
        $model     = model(TutoriaModel::class);
        $tutoria = $model->showTutorias($idGrupo);

        $data = [
            'title'   => 'Tutorias',
            'tutoria' =>  $tutoria,
        ];

        return $this->response
            ->setBody(
                view('templates/headerTutoria', $data)
                    . view('Tutorias/tutorado/tutoria_tutorias')
                    . view('templates/footer')
            )
            ->setStatusCode(ResponseInterface::HTTP_OK)
            ->setContentType('text/html');
    }

    public function tutoradosTutor(int $id, int $id_grupo): ResponseInterface
    {
        $tutorados = $this->tutoradoM->grupoId($id_grupo);

        $amodel     = model(AlumnoModel::class);
        $alumno     = $amodel->findAlumn();
        $nalumno    = [];
        foreach ($alumno as $a) {
            $nalumno[$a->Id] = $a->Nombre;
        }

        $data = [
            'title'     => 'Tutorados',
            'tutorados' => $tutorados,
            'alumno'    => $nalumno,
        ];
        return $this->response
            ->setBody(
                view('templates/headerTutoria', $data)
                    . view('Tutorias/tutorado/tutorado_tutorados')
                    . view('templates/footer')
            )
            ->setStatusCode(ResponseInterface::HTTP_OK)
            ->setContentType('text/html');
    }

    /**
     * Muestra las asistencias del grupo
     * @param int $id ID Tutoria Grupal
     * @return ResponseInterface
     */
    public function showTutoriaAsistencia(int $id): ResponseInterface
    {
        (new TutoriasAccess())->tutorial($id);
        $model = model(TutoriaModel::class);

        $tutoria = $model->findTutoria($id);
        $tgrupal = $model->tutoriaGrupal($id);


        $asistencia = $this->tutoradoM->showAsistencia($id);

        $data = [
            'title' => 'Asistencia Alumnos',
            'tutoria'   => $tutoria,
            'tgrupal'   => $tgrupal,
            'listaAsistencia' => $asistencia,
        ];
        return $this->response
            ->setBody(
                view('templates/headerTutoria', $data)
                    . view('Tutorias/tutorado/tutoria_asistencia')
                    . view('templates/footer')
            )
            ->setStatusCode(ResponseInterface::HTTP_OK)
            ->setContentType('text/html');
    }

    /**
     * Guarda las asistencias del grupo
     * @param int $id ID Tutoria Grupal
     * @return ResponseInterface|string
     */
    public function tutoriaAsistencia(int $id): ResponseInterface
    {
        $access = new TutoriasAccess();
        $group = $access->tutorial($id, true);
        helper('form');
        $model = model(TutoriaModel::class);
        // Recibiendo datos
        $post   = $this->request->getPost(['Id_Tutoria', 'alumnos', 'Fecha']);

        $sonValidos = $this->validateData($post, [
            'Id_Tutoria'   => 'required|is_natural_no_zero', // Campo oculto
            'alumnos'      => 'required',
            'Fecha'        => 'required|valid_date[Y-m-d]',
        ]);

        if (!$sonValidos || (int) $post['Id_Tutoria'] !== $id
            || !$access->dateInGroup($group, $post['Fecha'])
            || !$access->validSelection($post['alumnos'], $access->members((int) $group['Id']), 't.Id')) {
            return redirect()->to(url_to('\\' . self::class . '::showTutoriaAsistencia', $id))
                ->with('error', $this->validator->getErrors() ?: ['Revise la tutoría, la fecha y los alumnos del grupo.']);
        }

        if (!$model->guardarTutorados(
            $id,
            $post['alumnos'],
            $post['Fecha'],
        )) {
            session()->setFlashdata('error', ['La selección incluye asistencias ya registradas o no se pudo guardar.']);
            return $this->response->redirect(url_to('\\' . Tutorado::class . '::showTutoriaAsistencia', $id));
        }

        session()->setFlashdata('mensaje', 'Asistencia del grupo guardada correctamente.');
        return $this->response->redirect(url_to('\\' . Tutorado::class . '::showTutoriaAsistencia', $id));
    }

    /**
     * Muestra la vista de los alumnos acreditados
     * @param int $id ID Tutoria Grupal
     * @return ResponseInterface
     */
    public function showAlumAcreditado(int $id): ResponseInterface
    {
        (new TutoriasAccess())->group($id);
        $acreditados = $this->tutoradoM->showAcreditados($id);

        $data = [
            'title'     => 'Acreditar Alumnos',
            'listaAcreditados' => $acreditados,
            'groupId'   => $id,
        ];
        return $this->response
            ->setBody(
                view('templates/headerTutoria', $data)
                    . view('Tutorias/tutorado/tutoria_acreditar')
                    . view('templates/footer')
            )
            ->setStatusCode(ResponseInterface::HTTP_OK)
            ->setContentType('text/html');
    }

    /**
     * Funcion para acreditar grupos o alumno
     * @param int $id ID Tutoria Grupal
     * @return ResponseInterface
     */
    public function alumAcreditado(int $id): ResponseInterface
    {
        $access = new TutoriasAccess();
        $group = $access->group($id, true);
        helper('form');
        $model = model(TutoriaModel::class);

        $post = $this->request->getPost(['alumnos', 'Fecha']);

        $sonValidos = $this->validateData($post, [
            'alumnos'      => 'required',
            'Fecha'        => 'required|valid_date[Y-m-d]',
        ]);

        if (!$sonValidos || !$access->dateInGroup($group, $post['Fecha'])
            || !$access->validSelection($post['alumnos'], $access->members($id), 't.Id')) {
            return redirect()->to(url_to('\\' . self::class . '::showAlumAcreditado', $id))
                ->with('error', $this->validator->getErrors() ?: ['Revise la fecha y los alumnos del grupo.']);
        }
        if (!$model->guardarAcreditados(
            $post['alumnos'],
            $post['Fecha'],
            $id,
        )) {
            session()->setFlashdata('error', ['La selección incluye alumnos ya acreditados o no se pudo guardar.']);
            return $this->response->redirect(url_to('\\' . Tutorado::class . '::showAlumAcreditado', $id));
        }
        session()->setFlashdata('mensaje', 'Acreditacion guardada correctamente.');
        return $this->response->redirect(url_to('\\' . Tutorado::class . '::showAlumAcreditado', $id));
    }
}
