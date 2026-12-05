<?php

use App\Models\Actualizacion\UsuarioModel;
use App\Models\Tutorias\TutoriaModel;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Database;

/**
 * @internal
 */
final class ModelosNegocioTest extends CIUnitTestCase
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

        $this->database->query('CREATE TABLE usuario (Id INTEGER PRIMARY KEY, Email TEXT, Password TEXT)');
        $this->database->query('CREATE TABLE asistencia (Id_Tutorado INTEGER, Id_Tutoria INTEGER, Fecha TEXT)');
        $this->database->query('CREATE TABLE acreditado (Id_Tutorado INTEGER, Acreditado TEXT, Fecha TEXT)');
    }

    protected function tearDown(): void
    {
        $this->database->close();

        parent::tearDown();
    }

    public function testValidaLaContrasenaContraSuHash(): void
    {
        $this->database->table('usuario')->insert([
            'Id' => 7,
            'Email' => 'docente@example.test',
            'Password' => password_hash('Contraseña ficticia', PASSWORD_DEFAULT),
        ]);
        $model = new UsuarioModel($this->database);

        self::assertSame(7, (int) $model->validar('docente@example.test', 'Contraseña ficticia')?->Id);
        self::assertNull($model->validar('docente@example.test', 'Contraseña incorrecta'));
        self::assertNull($model->validar('otra-persona@example.test', 'Contraseña ficticia'));
    }

    public function testGuardaLaAsistenciaDeCadaTutoradoEnLaTutoriaIndicada(): void
    {
        $model = new TutoriaModel($this->database);

        self::assertTrue($model->guardarTutorados(12, [4, 9], '2026-11-20'));
        self::assertSame([
            ['Id_Tutorado' => 4, 'Id_Tutoria' => 12, 'Fecha' => '2026-11-20'],
            ['Id_Tutorado' => 9, 'Id_Tutoria' => 12, 'Fecha' => '2026-11-20'],
        ], $this->database->table('asistencia')->orderBy('Id_Tutorado')->get()->getResultArray());
    }

    public function testLaAcreditacionGuardaElEstadoYLaFechaDeCadaTutorado(): void
    {
        $model = new TutoriaModel($this->database);

        self::assertTrue($model->guardarAcreditados([4, 9], '2026-11-20'));
        self::assertSame([
            ['Id_Tutorado' => 4, 'Acreditado' => 'acreditado', 'Fecha' => '2026-11-20'],
            ['Id_Tutorado' => 9, 'Acreditado' => 'acreditado', 'Fecha' => '2026-11-20'],
        ], $this->database->table('acreditado')->orderBy('Id_Tutorado')->get()->getResultArray());
    }

    public function testUnaSeleccionVaciaNoRegistraAsistenciasNiAcreditaciones(): void
    {
        $model = new TutoriaModel($this->database);

        self::assertFalse($model->guardarTutorados(12, [], '2026-11-20'));
        self::assertFalse($model->guardarAcreditados([], '2026-11-20'));
        self::assertSame(0, $this->database->table('asistencia')->countAll());
        self::assertSame(0, $this->database->table('acreditado')->countAll());
    }
}
