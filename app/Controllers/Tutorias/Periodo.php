<?php

namespace App\Controllers\Tutorias;

use App\Controllers\BaseController;
use App\Libraries\DateRange;
use App\Models\Tutorias\PeriodoModel;
use App\Entities\Tutorias\Periodo as PeriodoEntity;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\Exceptions\PageNotFoundException;

class Periodo extends BaseController
{
    private $periodoM;
    private const RULES = [
        'Nombre' => 'required|max_length[255]|min_length[3]',
        'Inicia' => 'required|valid_date[Y-m-d]',
        'Termina' => DateRange::END_RULES,
    ];

    public function __construct()
    {
        $this->periodoM = new PeriodoModel();
    }
    public function index()
    {
        //...
    }

    /**
     * Muestra la lista de periodos creados
     * @return ResponseInterface
     */
    public function showPeriodos(): ResponseInterface
    {
        $periodos = $this->periodoM->findPeriodo();

        $data = [
            'title' => 'Periodos',
            'periodos' => $periodos,
        ];

        return $this->response
            ->setBody(
                view('templates/headerTutoria', $data)
                    . view('Tutorias/periodo/periodo_ver')
                    . view('templates/footer')
            )
            ->setStatusCode(ResponseInterface::HTTP_OK)
            ->setContentType('text/html');
    }

    /**
     * Formulario para crear un nuevo periodo
     * @return ResponseInterface
     */
    public function showAddPeriodo(): ResponseInterface
    {
        helper('form');

        $data = [
            'title' => 'Crear un nuevo periodo'
        ];
        return $this->response
            ->setBody(
                view('templates/headerTutoria', $data)
                    . view('Tutorias/periodo/periodo_crear')
                    . view('templates/footer')
            )
            ->setStatusCode(ResponseInterface::HTTP_OK)
            ->setContentType('text/html');
    }

    /**
     * Agrega un nuevo periodo
     * @return ResponseInterface
     */
    public function addPeriodo(): ResponseInterface
    {
        helper('form');

        $post = $this->request->getPost(['Nombre', 'Inicia', 'Termina']);

        $sonValidos = $this->validateData($post, self::RULES);

        if (! $sonValidos) {
            session()->setFlashdata('error', $this->validator->getErrors());
            return $this->response->redirect(url_to('\\' . Periodo::class . '::showAddPeriodo'));
        }

        $periodo = new PeriodoEntity();
        $periodo->Nombre   = $post['Nombre'];
        $periodo->Inicia   = $post['Inicia'];
        $periodo->Termina  = $post['Termina'] ?: null;

        if (!$this->periodoM->save($periodo)) {
            return redirect()->back()->withInput()->with('error', ['No se pudo crear el periodo.']);
        }

        session()->setFlashdata('mensaje', 'Periodo creado correctamente.');
        return $this->response->redirect(url_to('\\' . Periodo::class . '::showPeriodos'));
    }

    /**
     * Actualiza los datos de un periodo existente
     * @param int $id
     * @return ResponseInterface
     */
    public function updatePeriodo(int $id = 0): ResponseInterface
    {
        $data = [
            'title'  => 'Actualiza las fechas',
            'periodo'  => $this->periodoM->get($id),
        ];

        if ($this->request->is('get')) {
                if ($data['periodo'] === null) {
                    throw PageNotFoundException::forPageNotFound();
                }

            return $this->response
                ->setBody(
                    view('templates/headerTutoria', $data)
                        . view('Tutorias/periodo/periodo_editar')
                        . view('templates/footer')
                )
                ->setStatusCode(ResponseInterface::HTTP_OK)
                ->setContentType('text/html');
        }

        $post = $this->request->getPost(['Id', 'Nombre', 'Inicia', 'Termina']);

        $sonValidos = $this->validateData($post, self::RULES + ['Id' => 'required|is_natural_no_zero']);

        if (! $sonValidos) {
            return redirect()->back()->withInput();
        }

        $id = (int) $post['Id'];
        if (!$this->periodoM->get($id)) {
            throw PageNotFoundException::forPageNotFound();
        }
        unset($post['Id']);
        $post['Termina'] = $post['Termina'] ?: null;
        if (!$this->periodoM->update($id, $post)) {
            return redirect()->back()->withInput()->with('error', ['No se pudo guardar el periodo.']);
        }
        return $this->response->redirect(url_to('\\' . Periodo::class . '::showPeriodos'));
    }
}
