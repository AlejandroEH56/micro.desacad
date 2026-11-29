<?php

namespace App\Models\Actualizacion;

use App\Entities\Actualizacion\Evidencias;
use CodeIgniter\HTTP\Files\UploadedFile;
use CodeIgniter\Model;
use Throwable;

class EvidenciasModel extends Model
{
    protected $table = 'evidencias';
    protected $primaryKey = 'Id';
    protected $allowedFields = ['Id_Curso', 'Imagen'];
    protected $returnType = Evidencias::class;

    private const MIME_TYPES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
    ];

    public function obtenerImagenes(int $courseId): array
    {
        return $this->select('Id AS Id_Img, Imagen')->where('Id_Curso', $courseId)->findAll();
    }

    public function storeImage(int $courseId, UploadedFile $file): bool
    {
        $directory = WRITEPATH . 'uploads/evidencias';
        $extension = self::MIME_TYPES[$file->getMimeType()] ?? null;

        if ($extension === null || (!is_dir($directory) && !@mkdir($directory, 0750, true) && !is_dir($directory))) {
            return false;
        }

        $name = bin2hex(random_bytes(16)) . '.' . $extension;
        $path = $directory . '/' . $name;
        try {
            if ($file->move($directory, $name) && $this->insert(['Id_Curso' => $courseId, 'Imagen' => $name])) {
                return true;
            }
        } catch (Throwable $exception) {
            log_message('error', 'No se pudo guardar una evidencia: {message}', ['message' => $exception->getMessage()]);
        }

        if (is_file($path) && !@unlink($path)) {
            log_message('error', 'No se pudo retirar la evidencia privada huérfana {name}.', ['name' => $name]);
        }

        return false;
    }

    public function imageForCourse(int $id, int $courseId): ?array
    {
        $image = $this->where('Id_Curso', $courseId)->find($id);
        $path = $image ? $this->imagePath($image->Imagen) : null;
        if ($path === null) {
            return null;
        }

        $mime = @(new \finfo(FILEINFO_MIME_TYPE))->file($path);
        if (!isset(self::MIME_TYPES[$mime])) {
            return null;
        }

        $contents = @file_get_contents($path);

        return $contents === false ? null : ['mime' => $mime, 'contents' => $contents];
    }

    public function imagenDelete(int $id, int $courseId): bool
    {
        if (!$this->db->transBegin()) {
            return false;
        }

        $path = null;
        $staged = null;
        $committed = false;
        try {
            $lock = $this->db->DBDriver === 'MySQLi' ? ' FOR UPDATE' : '';
            $result = $this->db->query('SELECT Imagen FROM evidencias WHERE Id = ? AND Id_Curso = ?' . $lock, [$id, $courseId]);
            $image = $result ? $result->getRowArray() : null;
            if (!$image) {
                return false;
            }

            $path = $this->imagePath($image['Imagen']);
            if ($path !== null && str_starts_with($path, WRITEPATH . 'uploads/evidencias/')) {
                $pending = $path . '.' . bin2hex(random_bytes(8)) . '.pending-delete';
                if (!@rename($path, $pending)) {
                    return false;
                }
                $staged = $pending;
            }

            $committed = $this->where('Id_Curso', $courseId)->delete($id)
                && $this->db->affectedRows() === 1 && $this->db->transStatus() && $this->db->transCommit();
        } catch (Throwable $exception) {
            log_message('error', 'No se pudo eliminar una evidencia: {message}', ['message' => $exception->getMessage()]);
        } finally {
            if (!$committed) {
                if ($staged !== null && !@rename($staged, $path)) {
                    log_message('error', 'No se pudo restaurar la evidencia privada {path}.', ['path' => $staged]);
                }
                $this->db->transRollback();
            }
        }

        if ($committed && $staged !== null && !@unlink($staged)) {
            log_message('error', 'Quedó un archivo privado pendiente de borrado: {path}', ['path' => $staged]);
        }

        return $committed;
    }

    private function imagePath(string $name): ?string
    {
        if (!preg_match('/\A[a-zA-Z0-9_-]+\.(?:jpe?g|png|gif|webp)\z/i', $name)) {
            return null;
        }

        foreach ([WRITEPATH . 'uploads/evidencias/', ROOTPATH . 'storage/evidencias/'] as $directory) {
            $path = $directory . $name;
            if (is_file($path) && !is_link($path)) {
                return $path;
            }
        }

        return null;
    }
}
