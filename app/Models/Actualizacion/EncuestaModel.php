<?php
namespace App\Models\Actualizacion;

use CodeIgniter\Model;
use Throwable;

class EncuestaModel extends Model
{
    protected $table         = 'encuesta';
    protected $primaryKey    = 'Id';
    protected $allowedFields = ['Id', 'Id_Inscripcion', 'Fecha', 'Comentarios'];
    protected $returnType    = \App\Entities\Actualizacion\Encuesta::class;

    public function get(int $id) {
        return $this->from('encuesta_preguntas')->where('Id', $id)->first();
    }



    public function findPreguntas(): array{
        $sql = "SELECT * FROM encuesta_preguntas";
        $query = $this->db->query($sql);
        return $query->getResultArray();
    }

    public function completa(int $id_inscripcion): bool{
        $sql = <<<EOL
            SELECT COUNT(e.Id) AS Completado
            FROM inscripcion AS i
                JOIN encuesta AS e ON e.Id_Inscripcion = i.Id
            WHERE i.Id = $id_inscripcion;
            EOL;
        $query = $this->db->query($sql);
        $row = $query->getRow();
        return (bool)$row->Completado;
    }
    
    public function eligible(int $enrollment, int $user): bool
    {
        $course = $this->db->table('inscripcion i')->select('c.Concluido')
            ->join('curso c', 'c.Id = i.Id_Curso')->where(['i.Id' => $enrollment, 'i.Id_Usuario' => $user])
            ->get()->getRowArray();

        return !empty($course['Concluido']);
    }

    public function guardarRespuesta(int $enrollment, string $comments, array $questions, array $answers, int $user): bool
    {
        if ($questions === [] || !$this->db->transBegin()) {
            return false;
        }

        $committed = false;
        try {
            $lock = $this->db->DBDriver === 'MySQLi' ? ' FOR UPDATE' : '';
            $record = $this->db->query('SELECT Id FROM inscripcion WHERE Id = ?' . $lock, [$enrollment]);
            if (!$record || !$record->getRowArray() || !$this->eligible($enrollment, $user)) {
                return false;
            }
            if ($this->completa($enrollment)) {
                $committed = $this->db->transCommit();

                return $committed;
            }

            $survey = $this->insert(['Id_Inscripcion' => $enrollment, 'Comentarios' => $comments]);
            if (!$survey) {
                return false;
            }

            $rows = [];
            foreach ($questions as $question) {
                $rows[] = [
                    'Id_Encuesta' => $survey,
                    'Id_Pregunta' => $question['Id'],
                    'Respuesta' => $answers['p' . $question['Id']],
                ];
            }

            $committed = $this->db->table('encuesta_respuestas')->insertBatch($rows) === count($rows)
                && $this->db->transStatus() && $this->db->transCommit();

            return $committed;
        } catch (Throwable $exception) {
            log_message('error', 'No se pudo guardar la encuesta: {message}', ['message' => $exception->getMessage()]);

            return false;
        } finally {
            if (!$committed) {
                $this->db->transRollback();
            }
        }
    }
}
