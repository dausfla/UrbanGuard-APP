<?php

namespace App\Filters;

use App\Support\Api;
use App\Support\Ctx;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/** RBAC server-side. Pemakaian: 'role:ADMIN,SUPERADMIN' */
class RoleFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        if (! in_array(Ctx::peran(), (array) $arguments, true)) {
            return Api::fail('DILARANG', 'Anda tidak memiliki akses ke fitur ini.', 403);
        }
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
    }
}
