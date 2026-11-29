<?php
namespace App\Controllers\Actualizacion;

use App\Controllers\BaseController;
use App\Libraries\DateRange;
use App\Models\Actualizacion\CursoModel;
use App\Models\Actualizacion\PeriodoModel;
use App\Models\Actualizacion\ImparteModel;
use App\Models\Actualizacion\InscripcionModel;
use App\Models\Actualizacion\UsuarioModel;
use App\Models\Actualizacion\SesionModel;
use App\Models\Actualizacion\SecuenciaModel;
use App\Models\Actualizacion\ReporteModel;
use App\Models\Actualizacion\EncuestaModel;
use App\Models\Actualizacion\EvidenciasModel;
use App\Entities\Actualizacion\Curso as CursoEntity;
use App\Entities\Actualizacion\Imparte as ImparteEntity;
use App\Entities\Actualizacion\Sesion as SesionEntity;
use App\Entities\Actualizacion\Reporte as ReporteEntity;


use Dompdf\Dompdf;

//require_once '/vendor/dompdf/dompdf/include/autoload.inc.php';
//require_once "vendor/dompdf/dompdf/dompdf_config.inc.php";
//require 'vendor/autoload.php';
//require_once 'dompdf/autoload.inc.php';
//require_once "vendor/dompdf/autoload.inc.php";



use CodeIgniter\Exceptions\PageNotFoundException;

class Curso extends BaseController {

    
    private const COURSE_RULES = [
        'Id_Periodo'    => 'required|is_natural_no_zero',
        'Capacidad'     => 'required|is_natural_no_zero|less_than_equal_to[4294967295]',
        'Nombre'        => 'required|max_length[255]|min_length[3]',
        'Inicia'        => 'required|valid_date[Y-m-d]',
        'Termina'       => DateRange::END_RULES,
        'Objetivo'      => 'required|max_length[500]|min_length[3]',
        'Lugar'         => 'required|max_length[255]|min_length[3]',
        'Requerimiento' => 'required|max_length[255]|min_length[3]',
        'Perfil'        => 'required|max_length[255]|min_length[3]',
        'Duracion'      => 'required|max_length[5]|numeric|greater_than[0]',
        'Horario'       => 'required|max_length[30]|min_length[3]',
        'Clave'         => 'required|max_length[255]|min_length[3]',
        'Folio'         => 'permit_empty|max_length[255]',
    ];

    private function currentUserId(): int
    {
        $id = (int) (session()->get('usuario')->Id ?? 0);
        if ($id < 1) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $id;
    }

    private function requireOwnUser(int $id): void
    {
        if ($id !== $this->currentUserId()) {
            throw PageNotFoundException::forPageNotFound();
        }
    }

    private function requireInstructorCourse(int $courseId): void
    {
        $assigned = model(ImparteModel::class)->builder()->where([
            'Id_Curso' => $courseId,
            'Id_Usuario' => $this->currentUserId(),
        ])->countAllResults();

        if (!$assigned) {
            throw PageNotFoundException::forPageNotFound();
        }
    }

    private function requireSurveyCourse(int $enrollment): void
    {
        if (!model(EncuestaModel::class)->eligible($enrollment, $this->currentUserId())) {
            throw PageNotFoundException::forPageNotFound();
        }
    }

     public function showAll()
    {
        $model = model(CursoModel::class);

        $cursos = $model->findAll();

        $data = [
            'title' => 'Cursos',
            'cursos' => $cursos,
        ];
        
        return view('templates/header', $data)
            . view('Actualizacion/curso/curso_lista', $data)
            . view('templates/footer');
    }

    public function show(int $id){
        $model = model(CursoModel::class);

        $curso = $model->find($id);

        if ( empty($curso) ) {
            throw new PageNotFoundException('No encontré el curso ' . $id);
        }

        $data = [
            'title' => 'Detalles del Curso: ' . $curso->Nombre,
            'curso' => $curso,
        ];
        
        return view('templates/header', $data)
            . view('Actualizacion/curso/curso_detalle', $data)
            . view('templates/footer');

    }

    public function create() {
        helper('form');
 
        $data = [
            'title' => 'Crear un nuevo curso'
        ];
        
        $pmodel = model(PeriodoModel::class);
        $periodos = $pmodel->findActuales();
        $nperiodos = [];
        foreach ($periodos as $p) {
            $nperiodos[$p->Id] = $p->Nombre;
        }

        $data['periodos'] = $nperiodos;
        if($this->request->is('get')) {
            return view('templates/header', $data)
		        . view('Actualizacion/curso/curso_crear')
		        . view('templates/footer');
        }
         
        $post = $this->request->getPost(['Id_Periodo', 'Capacidad', 'Nombre', 'Inicia', 'Termina', 'Objetivo', 'Lugar', 'Requerimiento', 'Perfil', 'Duracion', 'Horario', 'Clave', 'Folio']);

        $sonValidos = $this->validateData($post, self::COURSE_RULES);

        if (! $sonValidos ) {
		    return view('templates/header', $data)
                . view('Actualizacion/curso/curso_crear')
                . view('templates/footer');
        }
        
        $model =  model(CursoModel::class);
        
        $curso = new CursoEntity();
        $curso->Id_Periodo   = $post['Id_Periodo'];
        $curso->Capacidad    = $post['Capacidad'];
        $curso->Nombre       = $post['Nombre'];
        $curso->Inicia       = $post['Inicia'];
        $curso->Termina      = $post['Termina'] ?: null;
        $curso->Objetivo     = $post['Objetivo'];
        $curso->Lugar        = $post['Lugar'];
        $curso->Requerimiento = $post['Requerimiento'];
        $curso->Perfil       = $post['Perfil'];
        $curso->Duracion     = $post['Duracion'];
        $curso->Horario      = $post['Horario'];
        $curso->Clave        = $post['Clave'];
        $curso->Folio        = $post['Folio']??NULL;

        if (!$model->save($curso)) {
            return redirect()->back()->withInput()->with('error', 'No se pudo guardar el curso.');
        }

        return $this->response->redirect(url_to('\\' . Curso::class .'::showAll'));

    }

    public function update(int $id=0){
        $model = model(CursoModel::class);

        $data = [
            'title'  => 'Actualiza el curso',
            'curso' => $model->get($id),
        ];

        $pmodel = model(PeriodoModel::class);
        $periodos = $pmodel->findActuales();
        $nperiodos = [];
        foreach ($periodos as $p) {
            $nperiodos[$p->Id] = $p->Nombre;
        }
        
        $data['periodos'] = $nperiodos;
        return view('templates/header', $data)
            . view('Actualizacion/curso/curso_editar', $data)
            . view('templates/footer');
    }
    public function actualizar() {
        $model = model(CursoModel::class);
        $post = $this->request->getPost(['Id', 'Id_Periodo', 'Capacidad', 'Nombre', 'Inicia', 'Termina', 'Objetivo', 'Lugar', 'Requerimiento', 'Perfil', 'Duracion', 'Horario', 'Clave', 'Folio']);
        
        $sonValidos = $this->validateData($post, self::COURSE_RULES + ['Id' => 'required|is_natural_no_zero']);

        if (! $sonValidos ) {
            return redirect()->back()->withInput();
        }

        $id = (int) $post['Id'];
        if (!$model->get($id)) {
            throw PageNotFoundException::forPageNotFound();
        }
        unset($post['Id']);
        $post['Termina'] = $post['Termina'] ?: null;
        if (!$model->updateDetails($id, $post)) {
            return redirect()->back()->withInput()->with('error', 'No se pudo actualizar el curso. Revisa el cupo y el periodo seleccionado.');
        }
        return $this->response->redirect(url_to('\\' . Curso::class .'::showAll'));

    }

    public function inscritos(int $id_curso){
        $model                = model(CursoModel::class);
        $curso                = $model->find($id_curso) ?? throw PageNotFoundException::forPageNotFound();
        $puedeInscribir       = $model->contCapacidad($id_curso);
        log_message('debug', 'Valor de puedeInscribir: ' . ($puedeInscribir ? 'Sí' : 'No'));
        $umodel               = model(UsuarioModel::class);
        $usua                 = [];
        $usuariosInscritos    = $umodel->enrrolledParti($id_curso);
        $idsInscritos = array_map(fn($usuario) => (int)$usuario->Id, $usuariosInscritos);
   

        $umodel               = model(UsuarioModel::class);
        $usua                 = [];

        foreach ($umodel -> userAdd() as $u) {
            if(!in_array((int)$u->Id, $idsInscritos)){
                $usua[$u->Id] = $u->Nombre;
            }
        }
        $data = [
            'title'             => 'Participantes',
            'curso'             => $curso,
            'puedeInscribir'    => $puedeInscribir,
            'usuarios'          => $usuariosInscritos,
            'usua'              => $usua,
            'concluido'         => $model->yaConcluido($id_curso),
        ];
        
        return view('templates/header', $data)
            . view('Actualizacion/curso/curso_participantes', $data)
            . view('templates/footer');
    }

    public function inscribirParti()  {
        $post = $this->request->getPost(['Id_Curso', 'Id_Usuario']);
        if (!$this->validateData($post, [
            'Id_Curso' => 'required|is_natural_no_zero',
            'Id_Usuario' => 'required|is_natural_no_zero',
        ])) {
            return redirect()->back()->withInput();
        }

        $courseId = (int) $post['Id_Curso'];
        $saved = model(InscripcionModel::class)->enroll($courseId, (int) $post['Id_Usuario']);

        return redirect()->to(url_to('\\' . self::class . '::inscritos', $courseId))
            ->with($saved ? 'mensaje' : 'error', $saved ? 'Inscripción registrada.' : 'No hay cupo o el curso ya no admite inscripciones.');
    }

    public function concluirCurso(int $id_curso){
        $model    = model(CursoModel::class);
        
        $fecha = date('Y-m-d');
        if (!$model->concluir($id_curso, $fecha)) {
            return redirect()->to(url_to('\\' . self::class . '::inscritos', $id_curso))
                ->with('error', 'No se pudo concluir el curso.');
        }

        return $this->response->redirect(url_to('\\' . Curso::class .'::acreditarCurso',$id_curso));
    }

    public function acreditarCurso(int $id_curso){
        $courses = model(CursoModel::class);
        $course = $courses->find($id_curso);
        if (!$course || !$courses->yaConcluido($id_curso)) {
            return redirect()->to(url_to('\\' . self::class . '::inscritos', $id_curso))
                ->with('error', 'Concluya el curso antes de acreditar participantes.');
        }

        if ($this->request->is('get')) {
            $data = [
                'title' => 'Acreditación',
                'curso' => $course,
                'usuarios' => $courses->enrrolledUsers($id_curso),
            ];

            return view('templates/header', $data)
                . view('Actualizacion/curso/curso_acreditar', $data)
                . view('templates/footer');
        }

        $ids = $this->request->getPost('usuarios');
        $valid = is_array($ids) && $ids !== []
            && $this->validateData(['usuarios' => $ids], ['usuarios.*' => 'required|is_natural_no_zero']);
        $saved = $valid && model(InscripcionModel::class)->accredit($id_curso, array_map('intval', $ids));

        return redirect()->to(url_to('\\' . self::class . ($saved ? '::inscritos' : '::acreditarCurso'), $id_curso))
            ->with($saved ? 'mensaje' : 'error', $saved ? 'Acreditación registrada.' : 'Revise la selección de participantes.');
    }

    public function listInscritos(int $id_curso) {
       
        $dompdf = new Dompdf();
        
        $model = model(CursoModel::class);

        $curso    = $model->find($id_curso);
        $usuarios = $model->enrrolledUsers($id_curso);

        $data = [
            'title' => 'Participantes',
            'curso'     => $curso,
            'usuarios'  => $usuarios,
        ];
        $dompdf->loadHtml(view('Actualizacion/pdf/lista', $data));
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->render();
        $dompdf->stream();

    }
    public function userCedula(int $id_curso, int $id_usuario){

        $dompdf = new Dompdf();
        
        $model = model(CursoModel::class);
        $models = model(UsuarioModel::class);

        $curso    = $model->find($id_curso);
        
        $usuarios = $models->alumnInfo($id_usuario);
        $data = [
            'title' => 'Cedula',
            'curso'     => $curso,
            'usuarios'  => $usuarios,
        ];
        $dompdf->loadHtml(view('Actualizacion/pdf/cedula', $data));
        $dompdf->setPaper('Letter','portrait');
        $dompdf->render();
        $dompdf->stream();
        
    }
    public function constancias(int $id_curso){

        $dompdf = new Dompdf();
        
        $model = model(CursoModel::class);
        $models = model(UsuarioModel::class);

        $curso      = $model->constancias($id_curso);
        $data = [
            'title' => 'Constancia',
            'curso'     => $curso,
        ];
        $dompdf->loadHtml(view('Actualizacion/pdf/constancia', $data));
        $dompdf->setPaper('Letter','portrait');
        $dompdf->render();
        $dompdf->stream();
        
    }

    public function cursoDelete(int $id){
        $model = model(CursoModel::class);
        $model->delete($id);

        return $this->response->redirect(url_to('\\' . Curso::class .'::showAll'));
    }

    public function inscritoDelete(int $courseId, int $enrollmentId)
    {
        $model = model(InscripcionModel::class);
        $enrollment = $model->where('Id_Curso', $courseId)->find($enrollmentId);
        if (!$enrollment) {
            throw PageNotFoundException::forPageNotFound();
        }

        $removed = $model->withdraw($courseId, $enrollmentId);

        return redirect()->to(url_to('\\' . self::class . '::inscritos', $courseId))
            ->with($removed ? 'mensaje' : 'error', $removed ? 'Inscripción retirada.' : 'No se pudo retirar la inscripción.');
    }

    public function mostrarInstructor(int $id_curso){
        $model = model(ImparteModel::class);
        $cmodel = model(CursoModel::class);
        $umodel = model(UsuarioModel::class);

        $usuarios = [];
        foreach ($umodel->userAll() as $u) {
            $usuarios[$u->Id] = $u->Nombre;
        }
        
        $data = [
            'title'        => 'Curso',
            'curso'        => $cmodel->get($id_curso),
            'instructores' => $model->findInstructor($id_curso),
            'usuarios'     => $usuarios,
        ];
        
        return view('templates/header', $data)
            . view('Actualizacion/curso/curso_instructor', $data)
            . view('templates/footer');
    }

    public function insertarInstructor(){
        
        helper('form');
 
        $data = [
            'title' => 'Elije un instructor',
        ];
        
        $post = $this->request->getPost(['Id_Curso', 'Id_Usuario']);

        $sonValidos = $this->validateData($post, [
            'Id_Curso'      => 'required|numeric',
            'Id_Usuario'    => 'required|numeric',
        ]);

        if (! $sonValidos ) {
		    return view('templates/header', $data)
                . view('Actualizacion/curso/curso_instructor')
                . view('templates/footer');
        }
        
        $model =  model(ImparteModel::class);
        
        $imparte = new ImparteEntity();
        $imparte->Id_Usuario  = $post['Id_Usuario'];
        $imparte->Id_Curso    = $post['Id_Curso'];
    
        $model->save($imparte);
       
        return $this->response->redirect(url_to('\\' . Curso::class .'::showAll'));
    }

    public function deleteInstructor(int $id_curso, int $id_usuario){
        $model = model(ImparteModel::class);
        $model->deleteInstructor($id_curso,$id_usuario);

        return $this->response->redirect(url_to('\\' . Curso::class .'::showAll'));
    }

    public function cursoConcluido(int $id_usuario){
        $this->requireOwnUser($id_usuario);
        $model = model(CursoModel::class);

        $cursos = $model->misCursos($id_usuario);

        $data = [
            'title' => 'Mis cursos',
            'cursos' => $cursos,
        ];
        
        return view('templates/header', $data)
            . view('Actualizacion/curso/curso_misCursos', $data)
            . view('templates/footer');

    }

    public function encuesta(int $id_inscripcion){
        $this->requireSurveyCourse($id_inscripcion);
        $encuesta = model(EncuestaModel::class);
      
        $encuestaLlena = $encuesta->completa($id_inscripcion);
    
        if ($encuestaLlena) {
            session()->setFlashdata('mensaje', 'La encuesta ya ha sido completada.');
            $usuario = session_get('usuario');
            return $this->response->redirect(url_to('\\' . Curso::class .'::cursoConcluido', $usuario->Id));
        }

        $data = [
            'title'          => 'Encuesta',
            'preguntas'      => $encuesta->findPreguntas(),
            'id_inscripcion' => $id_inscripcion,
        ];

        return view('templates/header', $data)
        . view('Actualizacion/curso/curso_encuesta', $data)
        . view('templates/footer');

    }

    public function saveEncuesta(int $id_inscripcion){
        $this->requireSurveyCourse($id_inscripcion);
        $encuesta = model(EncuestaModel::class);

        if( $encuesta->completa($id_inscripcion) ) {
            $usuario = session_get('usuario');
            return $this->response->redirect(url_to('\\' . Curso::class .'::cursoConcluido', $usuario->Id));
        }
      
        $campos_preguntas  = [];
        $reglas_respuestas = [];
        $preguntas = $encuesta->findPreguntas();

        foreach ($preguntas as $pregunta) {
            $preguntaNombre = 'p' . $pregunta['Id'];
            $campos_preguntas[] = $preguntaNombre;
            $reglas_respuestas[$preguntaNombre] = 'required|in_list[1,2,3,4,5]';
        }
        
        $campos = array_merge($campos_preguntas, ['Comentarios']);
        $post = $this->request->getPost($campos);

        $sonValidos = $this->validateData($post, [
            'Comentarios'      => 'max_length[255]',
        ] + $reglas_respuestas);
        
        if (! $sonValidos ) {
            $data = [
                'title'          => 'Encuesta',
                'preguntas'      => $encuesta->findPreguntas(),
                'id_inscripcion' => $id_inscripcion,
            ];

		    return view('templates/header', $data)
               . view('Actualizacion/curso/curso_encuesta')
               . view('templates/footer');
        }
        
        if (!$encuesta->guardarRespuesta($id_inscripcion, $post['Comentarios'] ?? '', $preguntas, $post, $this->currentUserId())) {
            return redirect()->back()->withInput()->with('error', 'No se pudo guardar la encuesta.');
        }

        $usuario = session_get('usuario');
        return $this->response->redirect(url_to('\\' . Curso::class .'::cursoConcluido', $usuario->Id));
    }

    public function userEncuesta(int $id_curso, int $id_usuario){
        $dompdf = new Dompdf();
        
        $model = model(CursoModel::class);
        
        $curso    = $model->find($id_curso);
        $encuesta = $model->resultEncuesta($id_curso, $id_usuario);
        
        $data = [  
            'title' => 'Encuesta',
            'curso'     => $curso,
            'encuesta'  => $encuesta,
        ];
        $dompdf->loadHtml(view('Actualizacion/pdf/encuesta', $data));
        $dompdf->setPaper('Letter','portrait');
        $dompdf->render();
        $dompdf->stream();
    }

    public function cursos(int $id_usuario) {
        $this->requireOwnUser($id_usuario);
        $model = model(CursoModel::class);

        $cursos = $model->cursosActuales($id_usuario);

        $data = [
            'title' => 'Cursos',
            'cursos' => $cursos,
        ];
        return view('templates/header', $data)
            . view('Actualizacion/curso/curso_cursos', $data)
            . view('templates/footer');
    }

    public function inscripcionCurso(int $id_curso,int $id_usuario)  {
        $this->requireOwnUser($id_usuario);
        $model = model(CursoModel::class);

        $data = [
            'title'     => 'Detalles del Curso',
            'curso'     => $model->find($id_curso) ?? throw PageNotFoundException::forPageNotFound(),
        ];
        return view('templates/header', $data)
            . view('Actualizacion/curso/curso_inscripcion', $data)
            . view('templates/footer');
    }

    public function inscribir(int $id_curso,int $id_usuario)  {
        $this->requireOwnUser($id_usuario);
        if (!model(InscripcionModel::class)->enroll($id_curso, $id_usuario)) {
            return redirect()->to(url_to('\\' . self::class . '::inscripcionCurso', $id_curso, $id_usuario))
                ->with('error', 'No hay cupo o el curso ya no admite inscripciones.');
        }

        return redirect()->to(url_to('\\' . self::class . '::cursos', $id_usuario))->with('mensaje', 'Inscripción registrada.');
    }

    public function cursoInstructor(int $id_usuario){
        $this->requireOwnUser($id_usuario);
        $model = model(CursoModel::class);

        $cursos = $model->imparUsuario($id_usuario);

        $data = [
            'title' => 'Mis cursos',
            'cursos' => $cursos,
        ];
        return view('templates/header', $data)
            . view('Actualizacion/curso/curso_deinstructor', $data)
            . view('templates/footer');
    }
    
    public function actividadCurso(int $id_curso){
        $this->requireInstructorCourse($id_curso);
        $model        = model(CursoModel::class);
        $reporteModel = model(ReporteModel::class);

        $curso = $model->find($id_curso);

        $reporteExistente = $reporteModel->where('Id_Curso', $id_curso)->first();

        $data = [
            'title'             => 'Mis Cursos',
            'curso'             => $model->find($id_curso),
            'reporteExistente'  => $reporteExistente, 
        ];
        return view('templates/header', $data)
            . view('Actualizacion/curso/curso_actividades', $data)
            . view('templates/footer');
    }
    
    public function createSesion(int $id_curso){
        $this->requireInstructorCourse($id_curso);
        helper('form'); 

        $model = model(CursoModel::class);
        $curso    = $model->find($id_curso);
        $data = [
            'title' => 'Crear Carta Descriptiva',
            'curso' => $curso,
        ];
        if($this->request->is('get')) {
            return view('templates/header', $data)
		        . view('Actualizacion/curso/curso_sesion')
		        . view('templates/footer');
        }
        
        $post = $this->request->getPost(['Id_Curso', 'Tema', 'Contenido', 'Objetivo', 'Tecnicas', 'Actividades', 'Evaluacion', 'Materiales', 'Duracion']);

        $sonValidos = $this->validateData($post, [
            'Id_Curso'      => 'required|is_natural_no_zero',
            'Tema'          => 'required|max_length[255]|min_length[3]',
            'Contenido'     => 'required|max_length[255]|min_length[3]',
            'Objetivo'      => 'required|max_length[255]|min_length[3]',
            'Tecnicas'      => 'required|max_length[255]|min_length[3]',
            'Actividades'   => 'required|max_length[255]|min_length[3]',
            'Evaluacion'    => 'required|max_length[255]|min_length[3]',
            'Materiales'    => 'required|max_length[255]|min_length[3]',
            'Duracion'      => 'required|max_length[5]|numeric|greater_than[0]',
        ]);

        if (!$sonValidos || (int) $post['Id_Curso'] !== $id_curso) {
            if ($sonValidos) {
                $this->validator->setError('Id_Curso', 'La sesión debe pertenecer al curso indicado.');
            }
		    return view('templates/header', $data)
                . view('Actualizacion/curso/curso_sesion')
                . view('templates/footer');
        }
        
        $model =  model(SesionModel::class);
        
        $sesion = new SesionEntity();
        $sesion->Id_Curso    = $id_curso;
        $sesion->Tema        = $post['Tema'];
        $sesion->Contenido   = $post['Contenido'];
        $sesion->Objetivo    = $post['Objetivo'];
        $sesion->Tecnicas    = $post['Tecnicas'];
        $sesion->Actividades = $post['Actividades'];
        $sesion->Evaluacion  = $post['Evaluacion'];
        $sesion->Materiales  = $post['Materiales'];
        $sesion->Duracion    = $post['Duracion'];

        $idSesion = $model->insert($sesion);
        if (!$idSesion) {
            return redirect()->back()->withInput()->with('error', 'No se pudo guardar la sesión.');
        }

        return redirect()->to(url_to('\\' . self::class . '::createSecuencia', $idSesion, $id_curso));
    }

    public function impCarta(int $id_curso){
        $this->requireInstructorCourse($id_curso);

        $dompdf = new Dompdf();
        
        $model = model(CursoModel::class);
        $smodel = model(SesionModel::class);

        $curso    = $model->find($id_curso);
        $sesion  = $smodel->find($id_curso);
        $participantes = $model->contParticipantes($id_curso);

        $data = [
            'title' => 'Carta',
            'curso'     => $curso,
            'sesion'    => $sesion,
            'participantes' => $participantes,
        ];
        $dompdf->loadHtml(view('Actualizacion/pdf/carta', $data));
        $dompdf->setPaper('Letter','landscape');
        $dompdf->render();
        $dompdf->stream();
    }
    
    public function createSecuencia(int $idSesion, int $id_curso){
        $this->requireInstructorCourse($id_curso);
        helper('form');
        $model = model(CursoModel::class);
        $curso    = $model->find($id_curso);
        $model = model(SesionModel::class);
        $sesion = $model->where('Id', $idSesion)->where('Id_Curso', $id_curso)->first();
        if (!$sesion) {
            throw PageNotFoundException::forPageNotFound();
        }

        $data = [
            'title' => 'Crear Plan de Sesión',
            'sesion'=> $sesion, 
            'curso' => $curso,       
        ];

        if($this->request->is('get')) {
        return view('templates/header', $data)
            . view('Actualizacion/curso/curso_plan')
            . view('templates/footer');
        }
        $fieldRules = [
            'Temas'       => 'required|max_length[255]|min_length[3]',
            'Objetivos'   => 'required|max_length[255]|min_length[3]',
            'Tecnicas'    => 'required|max_length[255]|min_length[3]',
            'Actividades' => 'required|max_length[255]|min_length[3]',
            'Duracion'    => 'required|max_length[5]|numeric|greater_than[0]',
            'Evaluacion'  => 'required|max_length[255]|min_length[3]',
            'Materiales'  => 'required|max_length[255]|min_length[3]',
        ];

        $rules = [];
        foreach (['', '2', '3'] as $suffix) {
            foreach ($fieldRules as $field => $rule) {
                $rules[$field . $suffix] = $rule;
            }
        }
        $post = $this->request->getPost(array_keys($rules));

        if (!$this->validateData($post, $rules)) {
            return view('templates/header', $data)
                . view('Actualizacion/curso/curso_plan')
                . view('templates/footer');
        }

        $phases = [];
        foreach (['', '2', '3'] as $index => $suffix) {
            $phase = ['Id_Sesion' => $idSesion, 'Id_Fase' => $index + 1];
            foreach (array_keys($fieldRules) as $field) {
                $phase[$field] = $post[$field . $suffix];
            }
            $phases[] = $phase;
        }
        if (!model(SecuenciaModel::class)->savePlan($idSesion, $phases)) {
            return redirect()->back()->withInput()->with('error', 'No se pudo guardar el plan completo.');
        }

        return redirect()->to(url_to('\\' . self::class . '::actividadCurso', $id_curso))->with('mensaje', 'Plan guardado.');
    }

    public function impPlan(int $id_curso){
        $this->requireInstructorCourse($id_curso);

        $dompdf = new Dompdf();
        
        $model = model(CursoModel::class);
        $smodel = model(SecuenciaModel::class);

        $curso    = $model->find($id_curso);
        $secuencia  = $smodel->find($id_curso);
        $secu  = $smodel->findTema($id_curso);
        $participantes = $model->contParticipantes($id_curso);
        
        $dompdf->set_option( 'defaultFont', 'Montserrat-Black');
        $data = [
            'title'         => 'Plan de sesión',
            'curso'         => $curso,
            'secuencia'     => $secuencia,
            'secu'          => $secu,
            'participantes' => $participantes,
        ];
        $dompdf->loadHtml(view('Actualizacion/pdf/plan', $data));
        $dompdf->setPaper('Letter','landscape');
        $dompdf->render();
        $dompdf->stream();
        
    } 
    public function createReporte(int $id_curso){
        $this->requireInstructorCourse($id_curso);
        helper('form'); 
    
        $model = model(CursoModel::class);
        $curso      = $model->find($id_curso);
        $data = [
            'title'       => 'Crear Reporte Final',
            'curso'       => $curso,
        ];
         
        if($this->request->is('get')) {
        return view('templates/header', $data)
        . view('Actualizacion/curso/curso_reporte', $data)
        . view('templates/footer');
        }
        
        $post = $this->request->getPost(['Id_Curso', 'Objetivos', 'Porcentaje_Obj', 'Comentarios_Obj', 'Expectativas', 'Porcentaje_Exp', 'Comentarios_Exp', 'Dinamica', 'Areas', 'Practicas', 'Contingencia', 'Accion', 'Ajustes', 'Evaluaciones', 'Resultado']);

        $sonValidos = $this->validateData($post, [

            'Id_Curso'          => 'required|is_natural_no_zero',
            'Objetivos'         => 'required|max_length[255]|min_length[3]',
            'Porcentaje_Obj'    => 'required|numeric|greater_than_equal_to[0]|less_than_equal_to[100]',
            'Comentarios_Obj'   => 'required|max_length[255]|min_length[3]',
            'Expectativas'      => 'required|max_length[255]|min_length[3]',
            'Porcentaje_Exp'    => 'required|numeric|greater_than_equal_to[0]|less_than_equal_to[100]',
            'Comentarios_Exp'   => 'required|max_length[255]|min_length[3]',
            'Dinamica'          => 'required|max_length[255]|min_length[3]',
            'Areas'             => 'required|max_length[255]|min_length[3]',
            'Practicas'         => 'required|max_length[255]|min_length[3]',
            'Contingencia'      => 'required|max_length[255]|min_length[3]',
            'Accion'            => 'required|max_length[255]|min_length[3]',
            'Ajustes'           => 'required|max_length[255]|min_length[3]',
            'Evaluaciones'      => 'required|max_length[255]|min_length[3]',
            'Resultado'         => 'required|max_length[255]|min_length[3]',
  
        ]);

        if (!$sonValidos || (int) $post['Id_Curso'] !== $id_curso) {
            if ($sonValidos) {
                $this->validator->setError('Id_Curso', 'El reporte debe pertenecer al curso indicado.');
            }
		    return view('templates/header', $data)
                . view('Actualizacion/curso/curso_reporte')
                . view('templates/footer');
        }
        
        $model =  model(ReporteModel::class);
        
        $curso = new ReporteEntity();
        $curso->Id_Curso        = $id_curso;
        $curso->Objetivos       = $post['Objetivos'];
        $curso->Porcentaje_Obj  = $post['Porcentaje_Obj'];
        $curso->Comentarios_Obj = $post['Comentarios_Obj'];
        $curso->Expectativas    = $post['Expectativas'];
        $curso->Porcentaje_Exp  = $post['Porcentaje_Exp'];
        $curso->Comentarios_Exp = $post['Comentarios_Exp'];
        $curso->Dinamica        = $post['Dinamica'];
        $curso->Areas           = $post['Areas'];
        $curso->Practicas       = $post['Practicas'];
        $curso->Contingencia    = $post['Contingencia'];
        $curso->Accion          = $post['Accion'];
        $curso->Ajustes         = $post['Ajustes'];
        $curso->Evaluaciones    = $post['Evaluaciones'];
        $curso->Resultado       = $post['Resultado'];

        if (!$model->save($curso)) {
            return redirect()->back()->withInput()->with('error', 'No se pudo guardar el reporte.');
        }
       
        $usuario = session_get('usuario');
        return $this->response->redirect(url_to('\\' . Curso::class .'::cursoInstructor', $usuario->Id));
    }
    public function impReporte(int $id_curso){
        $this->requireInstructorCourse($id_curso);
        $dompdf = new Dompdf();
        $dompdf->set_option("isRemoteEnabled", true);
        $model = model(CursoModel::class);
        $rmodel = model(ReporteModel::class);

        $curso    = $model->find($id_curso);
        $reporte  = $rmodel->find($id_curso);
        $participantes = $model->contParticipantes($id_curso);
        $data = [
            'title'         => 'REPORTE',
            'curso'         => $curso,
            'reporte'       => $reporte,
            'participantes' => $participantes,
        ];
        $dompdf->loadHtml(view('Actualizacion/pdf/reporte', $data));
        $dompdf->setPaper('Letter', 'landscape');
        $dompdf->render();
        $dompdf->stream();

    } 
    public function evidenciaCurso(int $id_curso){
        $this->requireInstructorCourse($id_curso);
        $model = model(CursoModel::class);

        $data = [
            'title' => 'Cargar Evidencia',
            'curso' => $model->find($id_curso),
        ];
        return view('templates/header', $data)
            . view('Actualizacion/curso/curso_evidencia', $data)
            . view('templates/footer');
    }

    public function guardarImg(){
        $courseId = $this->request->getPost('Id_Curso');
        if ((!is_string($courseId) && !is_int($courseId)) || !filter_var($courseId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])) {
            throw PageNotFoundException::forPageNotFound();
        }
        $this->requireInstructorCourse((int) $courseId);

        $form = url_to('\\' . self::class . '::evidenciaCurso', $courseId);
        if (!$this->validate(['Imagen' => [
            'label' => 'Imagen',
            'rules' => 'uploaded[Imagen]|is_image[Imagen]|mime_in[Imagen,image/jpeg,image/png,image/gif,image/webp]'
                . '|ext_in[Imagen,jpg,jpeg,png,gif,webp]|max_size[Imagen,100]|max_dims[Imagen,1024,768]',
        ]])) {
            return redirect()->to($form)->with('error', $this->validator->getError('Imagen'));
        }

        if (!model(EvidenciasModel::class)->storeImage((int) $courseId, $this->request->getFile('Imagen'))) {
            return redirect()->to($form)->with('error', 'No se pudo guardar la imagen.');
        }

        return redirect()->to(url_to('\\' . self::class . '::evidenciaVer', $courseId));
    }

    public function evidenciaArchivo(int $courseId, int $imageId)
    {
        $this->requireInstructorCourse($courseId);
        $image = model(EvidenciasModel::class)->imageForCourse($imageId, $courseId);
        if ($image === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $this->response->setHeader('Content-Type', $image['mime'])
            ->setHeader('Cache-Control', 'private, no-store')
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->setBody($image['contents']);
    }

    public function evidenciaVer(int $id_curso){
        $this->requireInstructorCourse($id_curso);

        $model = model(EvidenciasModel::class);
        $modelCurso = model(CursoModel::class);
        $curso      = $modelCurso->find($id_curso);

        $data = [
            'title'     => 'Evidencias',
            'imagenes'  => $model->obtenerImagenes($id_curso),
            'curso'     => $curso
        ];
        return view('templates/header', $data)
            . view('Actualizacion/curso/curso_evidenciaVer', $data)
            . view('templates/footer');
    }

    public function evidenciaDelete(int $id, int $id_curso){
        $this->requireInstructorCourse($id_curso);

        $model = model(EvidenciasModel::class);

        if ($model->imagenDelete($id, $id_curso)) {
            return $this->response->redirect(url_to('\\' . Curso::class .'::evidenciaVer', $id_curso));
        } else {
            
            return redirect()->back()->withInput();
        }
    }

    //Editar logos de constancias
    public function logoShow(){

        $model = model(CursoModel::class);

        $data = [
            'title'     => 'Logos',
        ];

        return view('templates/header', $data)
            . view('Actualizacion/curso/curso_logos', $data)
            . view('templates/footer');
    }

    public function logoUpdate1()
    {
        return $this->saveLogo(1);
    }

    public function logoUpdate2()
    {
        return $this->saveLogo(2);
    }

    public function logoUpdate3()
    {
        return $this->saveLogo(3);
    }

    public function logoUpdate4()
    {
        return $this->saveLogo(4);
    }

    public function logoUpdate5()
    {
        return $this->saveLogo(5);
    }

    private function saveLogo(int $slot)
    {
        $back = url_to('\\' . self::class . '::logoShow');
        if (!$this->validate(['Imagen' => [
            'label' => 'Logo',
            'rules' => 'uploaded[Imagen]|is_image[Imagen]|mime_in[Imagen,image/jpeg,image/png,image/webp]'
                . '|ext_in[Imagen,jpg,jpeg,png,webp]|max_size[Imagen,2048]|max_dims[Imagen,2048,2048]',
        ]])) {
            return redirect()->to($back)->with('error', $this->validator->getError('Imagen'));
        }

        $contents = file_get_contents($this->request->getFile('Imagen')->getTempName());
        $image = $contents !== false && function_exists('imagecreatefromstring') ? @imagecreatefromstring($contents) : false;
        $directory = FCPATH . 'logos';
        $staged = $image ? @tempnam($directory, 'logo-stage-') : false;
        if (!$staged) {
            return redirect()->to($back)->with('error', 'No se pudo procesar el logo.');
        }

        try {
            if (!@imagepng($image, $staged) || !@chmod($staged, 0644)
                || !@rename($staged, $directory . '/logo' . $slot . '.png')) {
                return redirect()->to($back)->with('error', 'No se pudo guardar el logo.');
            }

            return redirect()->to($back)->with('mensaje', 'Logo actualizado.');
        } finally {
            if (is_file($staged)) {
                @unlink($staged);
            }
        }
    }

    public function toggleBloqueo($id){

        $cursoModel = model(CursoModel::class);
            
        // Obtener el curso actual
        $curso = $cursoModel->find($id);

        if ($curso) {
            $nuevoEstado = $curso->Bloqueado ? 0 : 1;

            $cursoModel->save([
                'Id' => $curso->Id,
                'Bloqueado' => $nuevoEstado
            ]);
        }
    return $this->response->redirect(url_to('\\' . Curso::class .'::showAll'));
    }
}
    