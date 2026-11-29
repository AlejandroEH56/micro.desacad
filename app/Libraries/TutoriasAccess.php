<?php

namespace App\Libraries;

use App\Filters\SessionFilter;
use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Exceptions\PageNotFoundException;
use Config\Database;

final class TutoriasAccess
{
    private BaseConnection $db;

    public function __construct()
    {
        $this->db = Database::connect('tutorias');
    }

    public function user(int $id): void
    {
        self::require(SessionFilter::hasPermission('SuperUsuario') || (int) (session()->get('usuario')->Id ?? 0) === $id);
    }

    public function tutor(int $id): array
    {
        $tutor = $this->db->table('tutor')->where('Id', $id)->get()->getRowArray();
        self::require($tutor !== null);
        $this->user((int) $tutor['Id_Usuario']);
        $today = date('Y-m-d');
        self::require(SessionFilter::hasPermission('SuperUsuario')
            || ($tutor['Inicia'] <= $today && ($tutor['Termina'] === null || $tutor['Termina'] >= $today)));

        return $tutor;
    }

    public function group(int $id, bool $write = false): array
    {
        $group = $this->db->table('grupo g')->select('g.*, p.Inicia, p.Termina')
            ->join('periodo_escolar p', 'p.Id = g.Id_Periodo')->where('g.Id', $id)->get()->getRowArray();
        self::require($group !== null);
        $this->tutor((int) $group['Id_Tutor']);

        if ($write) {
            self::require($this->dateInGroup($group, date('Y-m-d')));
        }

        return $group;
    }

    public function dateInGroup(array $group, string $date): bool
    {
        return $date >= $group['Inicia'] && ($group['Termina'] === null || $date <= $group['Termina']);
    }

    public function tutorial(int $id, bool $write = false): array
    {
        $tutorial = $this->db->table('tutoria_grupal')->where('Id', $id)->get()->getRowArray();
        self::require($tutorial !== null);

        return $this->group((int) $tutorial['Id_Grupo'], $write);
    }

    public function referral(int $id): void
    {
        $referral = $this->db->table('canalizacion c')->select('t.Id_Grupo')
            ->join('tutoria_individual i', 'i.Id = c.Id_Tutoria')
            ->join('tutorado t', 't.Id = i.Id_Tutorado')->where('c.Id', $id)->get()->getRowArray();
        self::require($referral !== null);
        $this->group((int) $referral['Id_Grupo']);
    }

    public function members(int $group): BaseBuilder
    {
        return $this->db->table('tutorado t')->where('t.Id_Grupo', $group);
    }

    public function validSelection(mixed $selection, BaseBuilder $records, string $key = 'Id'): bool
    {
        if (!is_array($selection) || $selection === []) {
            return false;
        }

        $ids = [];
        foreach ($selection as $id) {
            if ((!is_int($id) && !is_string($id)) || !filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])) {
                return false;
            }
            $ids[] = (int) $id;
        }

        return count(array_unique($ids)) === count($ids) && $records->whereIn($key, $ids)->countAllResults() === count($ids);
    }

    public static function require(bool $allowed): void
    {
        if (!$allowed) {
            throw PageNotFoundException::forPageNotFound();
        }
    }
}
