<?php

use App\Models\Actualizacion\EncuestaModel;
use App\Models\Actualizacion\EvidenciasModel;
use App\Models\Actualizacion\InscripcionModel;
use App\Models\Actualizacion\SecuenciaModel;
use App\Models\Tutorias\TutoriaModel;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Database;

/**
 * @internal
 */
final class RemediacionIntegridadTest extends CIUnitTestCase
{
    private BaseConnection $database;

    protected function setUp(): void
    {
        parent::setUp();
        $this->database = Database::connect([
            'DBDriver' => 'SQLite3',
            'database' => ':memory:',
            'DBDebug' => true,
        ], false);
        $this->database->query('CREATE TABLE curso (Id INTEGER PRIMARY KEY, Capacidad INTEGER, Bloqueado INTEGER, Concluido INTEGER, Inicia TEXT)');
        $this->database->query('CREATE TABLE inscripcion (Id INTEGER PRIMARY KEY, Id_Curso INTEGER, Id_Usuario INTEGER, Acreditado INTEGER DEFAULT 0, UNIQUE (Id_Curso, Id_Usuario))');
    }

    protected function tearDown(): void
    {
        $this->database->close();
        parent::tearDown();
    }

    public function testInscripcionRespetaCupoVigenciaYReintentos(): void
    {
        $model = new InscripcionModel($this->database);
        $future = date('Y-m-d', strtotime('+1 day'));
        $courses = $this->database->table('curso');
        $courses->insertBatch([
            ['Id' => 1, 'Capacidad' => 1, 'Bloqueado' => 0, 'Concluido' => 0, 'Inicia' => $future],
            ['Id' => 2, 'Capacidad' => 1, 'Bloqueado' => 1, 'Concluido' => 0, 'Inicia' => $future],
            ['Id' => 3, 'Capacidad' => 1, 'Bloqueado' => 0, 'Concluido' => 1, 'Inicia' => $future],
            ['Id' => 4, 'Capacidad' => 1, 'Bloqueado' => 0, 'Concluido' => 0, 'Inicia' => date('Y-m-d')],
        ]);

        self::assertTrue($model->enroll(1, 10));
        self::assertTrue($model->enroll(1, 10));
        self::assertFalse($model->enroll(1, 11));
        self::assertFalse($model->enroll(2, 11));
        self::assertFalse($model->enroll(3, 11));
        self::assertFalse($model->enroll(4, 11));
        self::assertSame(1, $this->database->table('inscripcion')->countAll());
    }

    public function testAcreditarUsaConsecutivoNumericoYConservaUnaConstanciaPorInscripcion(): void
    {
        $this->database->query('CREATE TABLE constancias (Id INTEGER PRIMARY KEY, Id_Inscripcion INTEGER UNIQUE, Fecha TEXT, Anio INTEGER, Consecutivo TEXT, UNIQUE (Anio, Consecutivo))');
        $this->database->query("INSERT INTO curso VALUES (1, 3, 0, 1, '2026-01-01')");
        $this->database->query('INSERT INTO inscripcion VALUES (10, 1, 100, 1), (11, 1, 101, 0), (12, 2, 102, 0)');
        $certificates = $this->database->table('constancias');
        $certificates->insert(['Id_Inscripcion' => 10, 'Fecha' => date('Y-m-d'), 'Anio' => date('Y'), 'Consecutivo' => '999']);
        $model = new InscripcionModel($this->database);

        self::assertFalse($model->accredit(1, [11, 12]));
        self::assertSame(0, $model->find(11)->Acreditado);
        self::assertTrue($model->accredit(1, [11]));
        self::assertTrue($model->accredit(1, [11]));
        self::assertSame(1, $model->find(11)->Acreditado);
        self::assertSame(2, $certificates->countAll());
        self::assertSame('1000', $certificates->where('Id_Inscripcion', 11)->get()->getRow()->Consecutivo);
    }

    public function testAcreditacionRevierteElLoteCuandoNoSePuedeCrearUnaConstancia(): void
    {
        $this->database->query('CREATE TABLE constancias (Id INTEGER PRIMARY KEY, Id_Inscripcion INTEGER CHECK (Id_Inscripcion <> 12), Fecha TEXT, Anio INTEGER, Consecutivo TEXT)');
        $this->database->query("INSERT INTO curso VALUES (1, 3, 0, 1, '2026-01-01')");
        $this->database->query('INSERT INTO inscripcion VALUES (11, 1, 101, 0), (12, 1, 102, 0)');
        $model = new InscripcionModel($this->database);

        self::assertFalse($model->accredit(1, [11, 12]));
        self::assertSame(0, $this->database->table('constancias')->countAll());
        self::assertSame(0, $this->database->table('inscripcion')->where('Acreditado', 1)->countAllResults());
    }

    public function testEncuestaRespetaTitularidadYConservaLaPrimeraEntrega(): void
    {
        $model = $this->surveyFixture();
        $question = [['Id' => 1]];
        self::assertTrue($model->eligible(1, 10));
        self::assertFalse($model->eligible(1, 11));
        self::assertFalse($model->eligible(2, 10));
        self::assertFalse($model->guardarRespuesta(1, 'Ficticio', $question, ['p1' => '5'], 11));
        self::assertTrue($model->guardarRespuesta(1, 'Primera', $question, ['p1' => '5'], 10));
        self::assertTrue($model->guardarRespuesta(1, 'Segunda', $question, ['p1' => '1'], 10));
        self::assertSame(1, $this->database->table('encuesta')->countAll());
        self::assertSame('5', $this->database->table('encuesta_respuestas')->get()->getRow()->Respuesta);
    }

    public function testEncuestaSinRespuestaPersistibleRevierteElEncabezado(): void
    {
        $model = $this->surveyFixture();
        $questions = [['Id' => 1], ['Id' => 2]];

        self::assertFalse($model->guardarRespuesta(1, '', $questions, ['p1' => '5', 'p2' => 'Fuera de escala'], 10));
        self::assertSame(0, $this->database->table('encuesta')->countAll());
        self::assertSame(0, $this->database->table('encuesta_respuestas')->countAll());
    }

    public function testPlanContieneTresFasesYUnFalloConservaElPlanAnterior(): void
    {
        $this->database->query('CREATE TABLE sesion (Id INTEGER PRIMARY KEY)');
        $this->database->query('CREATE TABLE secuencia (Id INTEGER PRIMARY KEY, Id_Sesion INTEGER, Id_Fase INTEGER CHECK (Id_Fase BETWEEN 1 AND 3), Temas TEXT, UNIQUE (Id_Sesion, Id_Fase))');
        $this->database->query('INSERT INTO sesion (Id) VALUES (8)');

        $model = new SecuenciaModel($this->database);
        $phases = array_map(static fn ($phase) => ['Id_Sesion' => 8, 'Id_Fase' => $phase, 'Temas' => 'Tema ' . $phase], [1, 2, 3]);

        self::assertTrue($model->savePlan(8, $phases));
        $phases[2]['Id_Fase'] = 4;
        self::assertFalse($model->savePlan(8, $phases));
        self::assertSame([1, 2, 3], array_column($this->database->table('secuencia')->orderBy('Id_Fase')->get()->getResultArray(), 'Id_Fase'));
    }

    public function testAsistenciaRechazaDuplicadosSinInsertarUnaParteDelLote(): void
    {
        $this->database->query('CREATE TABLE asistencia (Id_Tutorado INTEGER, Id_Tutoria INTEGER, Fecha TEXT)');
        $model = new TutoriaModel($this->database);

        self::assertTrue($model->guardarTutorados(9, [1], date('Y-m-d')));
        self::assertFalse($model->guardarTutorados(9, [2, 2], date('Y-m-d')));
        self::assertFalse($model->guardarTutorados(9, [1, 2], date('Y-m-d')));
        self::assertSame(1, $this->database->table('asistencia')->countAll());
    }

    public function testBorrarEvidenciaRestauraElArchivoCuandoFallaLaBaja(): void
    {
        $this->database->query('PRAGMA foreign_keys = ON');
        $this->database->query('CREATE TABLE evidencias (Id INTEGER PRIMARY KEY, Id_Curso INTEGER, Imagen TEXT)');
        $this->database->query('CREATE TABLE referencia (Id_Evidencia INTEGER REFERENCES evidencias (Id))');

        $directory = WRITEPATH . 'uploads/evidencias';
        $created = !is_dir($directory) && mkdir($directory, 0750, true);
        $name = 'prueba_' . bin2hex(random_bytes(8)) . '.png';
        $path = $directory . '/' . $name;
        $image = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAIAAAD91JpzAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAAC0lEQVQImWNgQAYAAA4AAbGa6gYAAAAASUVORK5CYII=');
        file_put_contents($path, $image);
        try {
            $this->database->table('evidencias')->insert(['Id' => 1, 'Id_Curso' => 4, 'Imagen' => $name]);
            $this->database->table('referencia')->insert(['Id_Evidencia' => 1]);
            $model = new EvidenciasModel($this->database);

            self::assertNull($model->imageForCourse(1, 5));
            self::assertSame($image, $model->imageForCourse(1, 4)['contents']);
            self::assertFalse($model->imagenDelete(1, 4));
            self::assertSame(1, $this->database->table('evidencias')->countAll());
            self::assertSame($image, file_get_contents($path));
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
            if ($created) {
                rmdir($directory);
            }
        }
    }

    private function surveyFixture(): EncuestaModel
    {
        $this->database->query('CREATE TABLE encuesta (Id INTEGER PRIMARY KEY, Id_Inscripcion INTEGER UNIQUE, Comentarios TEXT)');
        $this->database->query("CREATE TABLE encuesta_respuestas (Id_Encuesta INTEGER, Id_Pregunta INTEGER, Respuesta TEXT CHECK (Respuesta IN ('1', '2', '3', '4', '5')))");
        $this->database->query("INSERT INTO curso VALUES (1, 3, 0, 1, '2026-01-01'), (2, 3, 0, 0, '2026-01-01')");
        $this->database->query('INSERT INTO inscripcion VALUES (1, 1, 10, 0), (2, 2, 10, 0)');

        return new EncuestaModel($this->database);
    }
}
