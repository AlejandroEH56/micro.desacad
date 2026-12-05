<?php

namespace App\Database\Seeds;

use App\Database\Schema;
use App\Models\Actualizacion\UsuarioModel;
use CodeIgniter\Database\Seeder;
use PDO;
use RuntimeException;
use Throwable;

class DesarrolloLocal extends Seeder
{
    public const EMAIL = 'admin@desacad.test';

    public function run(): void
    {
        $password = (string) env('DESACAD_LOCAL_PASSWORD', '');
        if (ENVIRONMENT !== 'development' || strlen($password) < 12) {
            throw new RuntimeException('Configura el entorno development y DESACAD_LOCAL_PASSWORD (mínimo 12 caracteres).');
        }

        $user = $this->db->table('usuario')->where('Email', self::EMAIL)->get()->getRow();
        if ($user !== null) {
            $this->assignAdminRole((int) model(UsuarioModel::class)->puesto((int) $user->Id));

            return;
        }

        $tutorias = Schema::identifier('tutorias');
        $today = date('Y-m-d');
        $this->db->transException(true)->transStart();
        $this->db->table('usuario')->insert([
            'Nombre' => 'Persona',
            'Primer_Apellido' => 'De',
            'Segundo_Apellido' => 'Prueba',
            'Curp' => 'DEPP000101HZZZZZ00',
            'Rfc' => 'DEPP000101000',
            'Email' => self::EMAIL,
            'Sexo' => 'H',
            'Password' => password_hash($password, PASSWORD_DEFAULT),
        ]);
        $userId = $this->db->insertID();

        $this->db->table('organigrama')->insert([
            'Nombre' => 'Docente de prueba',
            'Cargo_H' => 'Docente',
            'Cargo_M' => 'Docente',
            'Izq' => 2,
            'Der' => 3,
        ]);
        $organigramaId = $this->db->insertID();
        $this->db->table('usuario_puesto')->insert([
            'Id_Usuario' => $userId,
            'Id_Organigrama' => $organigramaId,
            'Inicia' => $today,
        ]);
        $positionId = $this->db->insertID();

        $this->db->table('periodo_curso')->insert(['Nombre' => 'Periodo de prueba', 'Inicia' => $today]);
        $this->db->table('fase')->insertBatch([
            ['Id' => 1, 'Nombre' => 'Apertura'],
            ['Id' => 2, 'Nombre' => 'Desarrollo'],
            ['Id' => 3, 'Nombre' => 'Cierre'],
        ]);
        $this->db->table('encuesta_preguntas')->insert([
            'Seccion' => 'Curso de prueba',
            'Pregunta' => '¿El curso cumplió su objetivo?',
        ]);

        $this->db->table("{$tutorias}.periodo_escolar")->insert(['Nombre' => 'Periodo de prueba', 'Inicia' => $today]);
        $periodId = $this->db->insertID();
        $this->db->table("{$tutorias}.programa_educativo")->insert(['Nombre' => 'Programa de prueba']);
        $programId = $this->db->insertID();
        $this->db->table("{$tutorias}.actividades")->insert(['Descripcion' => 'Actividad de prueba']);
        $this->db->table("{$tutorias}.departamento")->insert(['Nombre' => 'Departamento de prueba']);
        $this->db->table("{$tutorias}.tutor")->insert(['Id_Usuario' => $userId, 'Inicia' => $today]);
        $tutorId = $this->db->insertID();
        $this->db->table("{$tutorias}.grupo")->insert([
            'Id_Periodo' => $periodId,
            'Id_Tutor' => $tutorId,
            'Id_Programa' => $programId,
            'Nombre' => 'Grupo de prueba',
            'Fecha' => $today,
            'Semestre' => 1,
        ]);
        $groupId = $this->db->insertID();
        $this->db->table("{$tutorias}.alumno")->insert([
            'Nombre' => 'Alumna',
            'Primer_Apellido' => 'De',
            'Segundo_Apellido' => 'Prueba',
            'Curp' => 'DEPA000101MZZZZZ00',
            'Nc' => '000000001',
            'Sexo' => 'M',
        ]);
        $this->db->table("{$tutorias}.tutorado")->insert([
            'Id_Alumno' => $this->db->insertID(),
            'Id_Grupo' => $groupId,
            'Fecha' => $today,
        ]);
        $this->db->transComplete();

        $this->assignAdminRole($positionId);
    }

    private function assignAdminRole(int $positionId): void
    {
        if ($positionId < 1) {
            throw new RuntimeException('La cuenta local requiere un puesto vigente.');
        }

        $rbac = service('rbac');
        $db = \Jf::$Db;
        if (!$db instanceof PDO || $db->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'sqlite') {
            throw new RuntimeException('La semilla local requiere el almacén SQLite de PHP-RBAC.');
        }
        $prefix = $rbac->tablePrefix();

        // El alta de nodos de PHP-RBAC usa LOCK TABLES, que SQLite no admite.
        $db->beginTransaction();
        try {
            $permission = $this->addRbacEntry($db, $prefix . 'permissions', 'SuperUsuario');
            foreach (['Docente', 'Invitado', 'asesor'] as $title) {
                $this->addRbacEntry($db, $prefix . 'permissions', $title);
            }
            $role = $this->addRbacEntry($db, $prefix . 'roles', 'AdministradorLocal');
            $db->prepare("INSERT OR IGNORE INTO {$prefix}rolepermissions (RoleID, PermissionID, AssignmentDate) VALUES (?, ?, ?)")
                ->execute([$role, $permission, time()]);
            $db->prepare("INSERT OR IGNORE INTO {$prefix}userroles (UserID, RoleID, AssignmentDate) VALUES (?, ?, ?)")
                ->execute([$positionId, $role, time()]);

            if (!$rbac->check('SuperUsuario', $positionId)) {
                throw new RuntimeException('No se pudo asignar el permiso de administración local.');
            }
            $db->commit();
        } catch (Throwable $error) {
            $db->rollBack();
            throw $error;
        }
    }

    private function addRbacEntry(PDO $db, string $table, string $title): int
    {
        $statement = $db->prepare("SELECT ID FROM {$table} WHERE Title = ?");
        $statement->execute([$title]);
        $id = $statement->fetchColumn();
        if ($id !== false) {
            return (int) $id;
        }

        $right = (int) $db->query("SELECT Rght FROM {$table} WHERE ID = 1")->fetchColumn();
        $db->prepare("UPDATE {$table} SET Rght = Rght + 2 WHERE ID = 1")->execute();
        $db->prepare("INSERT INTO {$table} (Lft, Rght, Title, Description) VALUES (?, ?, ?, ?)")
            ->execute([$right, $right + 1, $title, 'Administración local']);

        return (int) $db->lastInsertId();
    }
}
