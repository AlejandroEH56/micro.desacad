<?php

declare(strict_types=1);

namespace App\Database\Seeds;

use App\Database\Schema;
use CodeIgniter\Database\Seeder;
use RuntimeException;
use Throwable;

final class DatosRbacPruebas extends Seeder
{
    public function run(): void
    {
        $sqlite = CatalogoRbacPruebas::conexion($this->db);
        $password = (string) env('DESACAD_LOCAL_PASSWORD', '');
        if (strlen($password) < 12) {
            throw new RuntimeException('Configura DESACAD_LOCAL_PASSWORD con al menos 12 caracteres en la copia de pruebas.');
        }

        $relatedUser = $this->db->query(<<<'SQL'
            SELECT REFERENCED_TABLE_SCHEMA
            FROM information_schema.KEY_COLUMN_USAGE
            WHERE TABLE_SCHEMA = 'db_tutorias_test' AND TABLE_NAME = 'tutor' AND COLUMN_NAME = 'Id_Usuario'
                AND REFERENCED_TABLE_NAME = 'usuario' AND REFERENCED_COLUMN_NAME = 'Id'
            SQL)->getResultArray();
        if ($relatedUser !== [['REFERENCED_TABLE_SCHEMA' => 'db_desarrollo_test']]) {
            throw new RuntimeException('db_tutorias_test.tutor.Id_Usuario debe referenciar db_desarrollo_test.usuario.Id.');
        }

        $this->call(CatalogoRbacPruebas::class);
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $rbac = service('rbac');
        $today = date('Y-m-d');
        $tutorias = Schema::identifier('tutorias');
        $accounts = [
            'admin' => [4, 2, 'Administrador'],
            'docente-a' => [28, 3, 'Docente'],
            'docente-b' => [28, 3, 'Docente'],
            'instructor-a' => [35, 4, 'Instructor'],
            'instructor-b' => [35, 4, 'Instructor'],
            'empleado' => [3, 5, 'Empleado'],
            'direccion' => [15, 6, 'Dirección'],
        ];

        $this->db->transException(true);
        if (!$this->db->transBegin()) {
            throw new RuntimeException('No se pudo iniciar la carga de datos de prueba.');
        }

        $mysqlCommitted = false;
        try {
            // Serializa las cargas de estas muestras en la misma instancia MySQL.
            $base = $this->db->query('SELECT Id FROM usuario WHERE Email = ? FOR UPDATE', [DesarrolloLocal::EMAIL])->getRow();
            if ($base === null) {
                throw new RuntimeException('Ejecuta DesarrolloLocal antes de cargar las cuentas ficticias.');
            }

            $sqlite->beginTransaction();
            $users = [];
            $number = 0;
            foreach ($accounts as $name => [$organigram, $role, $title]) {
                $number++;
                $email = "qa-rbac-{$name}@desacad.test";
                $curp = "QARB00010{$number}HZZZZZ00";
                $this->ensure('organigrama', ['Id' => $organigram], [
                    'Nombre' => "{$title} RBAC QA", 'Cargo_H' => $title, 'Cargo_M' => $title, 'Izq' => 2, 'Der' => 3,
                ]);
                $user = $this->ensure('usuario', ['Email' => $email], [
                    'Nombre' => 'Persona', 'Primer_Apellido' => 'RBAC', 'Segundo_Apellido' => 'Prueba',
                    'Curp' => $curp, 'Rfc' => "QARB00010{$number}000", 'Sexo' => 'H', 'Password' => $hash,
                ]);
                if ($user['Curp'] !== $curp || !password_verify($password, $user['Password'])) {
                    throw new RuntimeException("La cuenta {$email} ya existe con datos distintos a los de la semilla.");
                }

                $userId = (int) $user['Id'];
                $position = $this->ensure('usuario_puesto', [
                    'Id_Usuario' => $userId, 'Id_Organigrama' => $organigram, 'Termina' => null,
                ], ['Inicia' => $today]);
                $positionId = (int) $position['Id'];
                $roles = array_map('intval', array_column($rbac->Users->allRoles($positionId) ?? [], 'ID'));
                if ($roles === []) {
                    if (!$rbac->Users->assign($role, $positionId)) {
                        throw new RuntimeException("No se pudo asignar el rol de {$email}.");
                    }
                } elseif ($roles !== [$role]) {
                    throw new RuntimeException("El puesto de {$email} ya tiene un rol distinto al de la semilla.");
                }
                $users[$name] = $userId;
                $this->ensure('grado', ['Id_Usuario' => $userId, 'Nivel' => 'Licenciatura'], [
                    'Carrera' => 'Carrera QA', 'Nombre' => 'Título RBAC QA', 'Siglas' => 'LIC', 'Fecha' => $today,
                ]);
            }

            $this->cursos($users, $today);
            $this->tutorias($users, $tutorias, $today);

            if (!$this->db->transCommit()) {
                throw new RuntimeException('No se pudieron guardar las cuentas y los datos de prueba.');
            }
            $mysqlCommitted = true;
            $sqlite->commit();
        } catch (Throwable $error) {
            if (!$mysqlCommitted) {
                $this->db->transRollback();
            }
            if ($sqlite->inTransaction()) {
                $sqlite->rollBack();
            }
            throw $error;
        }
    }

    private function cursos(array $users, string $today): void
    {
        $period = $this->ensure('periodo_curso', ['Nombre' => 'Periodo RBAC QA'], ['Inicia' => $today]);
        foreach (['a' => 'A', 'b' => 'B'] as $key => $label) {
            $course = $this->ensure('curso', ['Clave' => "RBAC-QA-{$label}"], [
                'Id_Periodo' => $period['Id'], 'Capacidad' => 10, 'Nombre' => "Curso RBAC QA {$label}",
                'Inicia' => date('Y-m-d', strtotime('+4 days')), 'Termina' => date('Y-m-d', strtotime('+5 days')),
                'Objetivo' => 'Verificar permisos por curso', 'Lugar' => 'Aula QA', 'Requerimiento' => 'Material QA',
                'Perfil' => 'Docente QA', 'Duracion' => '2', 'Horario' => '09:00 a 11:00',
            ]);
            $this->ensure('imparte_curso', ['Id_Curso' => $course['Id'], 'Id_Usuario' => $users["instructor-{$key}"]]);
            $this->ensure('inscripcion', ['Id_Curso' => $course['Id'], 'Id_Usuario' => $users["docente-{$key}"]]);
        }
    }

    private function tutorias(array $users, string $schema, string $today): void
    {
        $period = $this->ensure("{$schema}.periodo_escolar", ['Nombre' => 'Periodo RBAC QA'], ['Inicia' => $today]);
        $program = $this->ensure("{$schema}.programa_educativo", ['Nombre' => 'Programa RBAC QA']);
        $activity = $this->ensure("{$schema}.actividades", ['Descripcion' => 'Actividad RBAC QA']);

        foreach (['a' => 'A', 'b' => 'B'] as $key => $label) {
            $tutor = $this->ensure("{$schema}.tutor", ['Id_Usuario' => $users["docente-{$key}"], 'Termina' => null], ['Inicia' => $today]);
            $group = $this->ensure("{$schema}.grupo", [
                'Nombre' => "Grupo RBAC QA {$label}", 'Id_Tutor' => $tutor['Id'], 'Id_Periodo' => $period['Id'],
            ], ['Id_Programa' => $program['Id'], 'Fecha' => $today, 'Semestre' => 1]);
            $student = $this->ensure("{$schema}.alumno", ['Nc' => "RBACQA00{$label}"], [
                'Nombre' => 'Alumna', 'Primer_Apellido' => 'RBAC', 'Segundo_Apellido' => $label,
                'Curp' => "QARB00010{$label}MZZZZZ00", 'Sexo' => 'M',
            ]);
            $this->ensure("{$schema}.tutorado", ['Id_Alumno' => $student['Id'], 'Id_Grupo' => $group['Id']], ['Fecha' => $today]);
            $this->ensure("{$schema}.tutoria_grupal", ['Id_Grupo' => $group['Id'], 'Id_Actividades' => $activity['Id']], [
                'Horas' => 2, 'Fecha' => $today,
            ]);
        }
    }

    private function ensure(string $table, array $key, array $data = []): array
    {
        $builder = $this->db->table($table);
        $rows = $builder->where($key)->get(2)->getResultArray();
        if (count($rows) === 1) {
            return $rows[0];
        }
        if ($rows !== [] || !$builder->insert($key + $data)) {
            throw new RuntimeException("No se pudo identificar o crear la fila de prueba en {$table}.");
        }

        return $key + $data + ['Id' => $this->db->insertID()];
    }
}
