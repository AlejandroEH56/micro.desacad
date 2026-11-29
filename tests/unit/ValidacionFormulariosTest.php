<?php

use App\Controllers\Actualizacion\Curso;
use App\Controllers\Actualizacion\Usuario;
use App\Models\Actualizacion\CursoModel;
use App\Models\Actualizacion\UsuarioModel;
use CodeIgniter\Config\Factories;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\ControllerTestTrait;

/**
 * @internal
 */
final class ValidacionFormulariosTest extends CIUnitTestCase
{
    use ControllerTestTrait;

    /**
     * @dataProvider camposInvalidosDelPerfil
     */
    public function testActualizacionDelPerfilRechazaDatosInvalidos(string $field, string $value): void
    {
        $model = $this->createMock(UsuarioModel::class);
        $model->expects(self::never())->method('get');
        $model->expects(self::never())->method('update');
        Factories::injectMock('models', UsuarioModel::class, $model);

        $post = [
            'Id' => '7',
            'Nombre' => 'Persona ficticia',
            'Primer_Apellido' => 'De',
            'Segundo_Apellido' => 'Prueba',
            'Curp' => '',
            'Rfc' => '',
            'Sexo' => 'H',
        ];
        $post[$field] = $value;
        $this->request->setGlobal('post', $post);

        $this->controller(Usuario::class)->execute('actualizar')->assertRedirect();
        self::assertTrue(service('validation')->hasError($field));
    }

    public static function camposInvalidosDelPerfil(): array
    {
        return [
            'identificador cero' => ['Id', '0'],
            'nombre menor que tres caracteres' => ['Nombre', 'AB'],
            'primer apellido vacío' => ['Primer_Apellido', ''],
            'CURP mayor que 19 caracteres' => ['Curp', str_repeat('A', 20)],
            'RFC mayor que 14 caracteres' => ['Rfc', str_repeat('A', 15)],
            'sexo fuera del catálogo' => ['Sexo', 'X'],
        ];
    }

    /**
     * @dataProvider camposInvalidosDelCurso
     */
    public function testActualizacionDelCursoRechazaDatosInvalidos(string $field, string $value): void
    {
        $model = $this->createMock(CursoModel::class);
        $model->expects(self::never())->method('update');
        Factories::injectMock('models', CursoModel::class, $model);

        $post = [
            'Id' => '7',
            'Id_Periodo' => '1',
            'Capacidad' => '20',
            'Nombre' => 'Curso ficticio',
            'Inicia' => '2026-11-20',
            'Termina' => '2026-11-21',
            'Objetivo' => 'Validar los datos del curso',
            'Lugar' => 'Aula de prueba',
            'Requerimiento' => 'Material didáctico',
            'Perfil' => 'Personal docente',
            'Duracion' => '2',
            'Horario' => '09:00 a 11:00',
            'Clave' => 'CURSO-07',
            'Folio' => '',
        ];
        $post[$field] = $value;
        $this->request->setGlobal('post', $post);

        $this->controller(Curso::class)->execute('actualizar')->assertRedirect();
        self::assertTrue(service('validation')->hasError($field));
    }

    public static function camposInvalidosDelCurso(): array
    {
        return [
            'fecha de fin anterior al inicio' => ['Termina', '2026-11-19'],
            'duración igual a cero' => ['Duracion', '0'],
            'duración negativa' => ['Duracion', '-1'],
            'capacidad no numérica' => ['Capacidad', 'veinte'],
            'requerimiento vacío' => ['Requerimiento', ''],
        ];
    }
}
