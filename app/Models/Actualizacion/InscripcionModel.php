<?php
namespace App\Models\Actualizacion;

use CodeIgniter\Model;

class InscripcionModel extends Model
{
    protected $table         = 'inscripcion';
    protected $primaryKey    = 'Id';
    protected $allowedFields = ['Id', 'Id_Curso', 'Id_Usuario', 'Cuando', 'Acreditado'];
    protected $returnType    = \App\Entities\Actualizacion\Inscripcion::class;

    public function enroll(int $courseId, int $userId): bool
    {
        if (!$this->db->transBegin()) {
            return false;
        }

        $committed = false;
        try {
            $course = $this->lockedCourse($courseId);
            if (!$course || $course['Bloqueado'] || $course['Concluido'] || $course['Inicia'] <= date('Y-m-d')) {
                return false;
            }

            $enrollments = $this->builder();
            if ($enrollments->where(['Id_Curso' => $courseId, 'Id_Usuario' => $userId])->countAllResults()) {
                return true;
            }

            if ($enrollments->where('Id_Curso', $courseId)->countAllResults() >= (int) $course['Capacidad']) {
                return false;
            }

            $committed = $enrollments->insert(['Id_Curso' => $courseId, 'Id_Usuario' => $userId])
                && $this->db->transStatus() && $this->db->transCommit();

            return $committed;
        } catch (\Throwable $exception) {
            log_message('error', 'No se pudo completar la inscripción: {message}', ['message' => $exception->getMessage()]);

            return false;
        } finally {
            if (!$committed) {
                $this->db->transRollback();
            }
        }
    }

    public function withdraw(int $courseId, int $id): bool
    {
        if (!$this->db->transBegin()) {
            return false;
        }

        $committed = false;
        try {
            $course = $this->lockedCourse($courseId);
            if (!$course || $course['Concluido']) {
                return false;
            }

            $committed = $this->builder()->where(['Id' => $id, 'Id_Curso' => $courseId])
                ->delete() && $this->db->affectedRows() === 1
                && $this->db->transStatus() && $this->db->transCommit();

            return $committed;
        } catch (\Throwable $exception) {
            log_message('error', 'No se pudo retirar la inscripción: {message}', ['message' => $exception->getMessage()]);

            return false;
        } finally {
            if (!$committed) {
                $this->db->transRollback();
            }
        }
    }

    public function accredit(int $courseId, array $enrollmentIds): bool
    {
        if ($enrollmentIds === [] || count($enrollmentIds) !== count(array_unique($enrollmentIds))) {
            return false;
        }

        $date = date('Y-m-d');
        $year = (int) substr($date, 0, 4);
        $mysql = $this->db->DBDriver === 'MySQLi';
        $lockName = 'desacad:' . substr(hash('sha256', $this->db->getDatabase()), 0, 16) . ':constancias:' . $year;
        if ($mysql && (int) $this->db->query('SELECT GET_LOCK(?, 5) AS acquired', [$lockName])->getRow()->acquired !== 1) {
            return false;
        }

        $committed = false;
        try {
            if (!$this->db->transBegin() || empty($this->lockedCourse($courseId)['Concluido'])) {
                return false;
            }

            $enrollments = $this->builder()->where('Id_Curso', $courseId)->whereIn('Id', $enrollmentIds)
                ->orderBy('Id')->get()->getResultArray();
            if (count($enrollments) !== count($enrollmentIds)) {
                return false;
            }

            $certificates = $this->db->table('constancias');
            $cast = $mysql ? 'UNSIGNED' : 'INTEGER';
            $last = (int) $certificates->select("MAX(CAST(Consecutivo AS $cast)) AS last_number", false)
                ->where('Anio', $year)->get()->getRow()->last_number;
            $certified = array_map('intval', array_column($certificates->select('Id_Inscripcion')
                ->whereIn('Id_Inscripcion', $enrollmentIds)->get()->getResultArray(), 'Id_Inscripcion'));

            foreach ($enrollments as $record) {
                $id = (int) $record['Id'];
                if (!$record['Acreditado'] && !$this->update($id, ['Acreditado' => 1])) {
                    return false;
                }

                if (!in_array($id, $certified, true) && !$certificates->insert([
                    'Id_Inscripcion' => $id,
                    'Fecha' => $date,
                    'Anio' => $year,
                    'Consecutivo' => str_pad((string) ++$last, 3, '0', STR_PAD_LEFT),
                ])) {
                    return false;
                }
            }

            $committed = $this->db->transStatus() && $this->db->transCommit();

            return $committed;
        } catch (\Throwable $exception) {
            log_message('error', 'No se pudo guardar la acreditación: {message}', ['message' => $exception->getMessage()]);

            return false;
        } finally {
            if (!$committed) {
                $this->db->transRollback();
            }
            if ($mysql) {
                $this->db->query('SELECT RELEASE_LOCK(?)', [$lockName]);
            }
        }
    }

    private function lockedCourse(int $courseId): ?array
    {
        $lock = $this->db->DBDriver === 'MySQLi' ? ' FOR UPDATE' : '';
        $course = $this->db->query('SELECT Capacidad, Bloqueado, Concluido, Inicia FROM curso WHERE Id = ?' . $lock, [$courseId]);

        return $course ? $course->getRowArray() : null;
    }

    public function get(int $id)
    {
        return $this->where('Id', $id)->first();
    }
}
