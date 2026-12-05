<?php

namespace App\Filters;

use App\Controllers\Login;
use App\Models\Actualizacion\UsuarioModel;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

class SessionFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {

        $session = session();
        $userId = (int) ($session->get('usuario')->Id ?? 0);
        $position = (int) $session->get('iDpuesto');
        if (!$userId || !$position || model(UsuarioModel::class)->puesto($userId) !== $position) {
            $session->remove(['usuario', 'iDpuesto']);
            return redirect()->to(url_to('\\' . Login::class . '::login'))->with('error', 'No ha iniciado sesión.');
        }

        foreach ($arguments ?? [] as $permission) {
            if (self::hasPermission($permission)) {
                return null;
            }
        }

        return redirect()->to(base_url('/menu_principal'))->with('mensaje', 'No cuenta con los permisos suficientes.');
    }

    public static function hasPermission(string $permission): bool
    {
        $position = session()->get('iDpuesto');

        return !empty($position) && service('rbac')->check($permission, $position);
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        // Do something here
    }
}
