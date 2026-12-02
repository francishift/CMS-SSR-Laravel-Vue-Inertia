<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Controlador de registro público bloqueado por política de seguridad del CMS.
 *
 * El alta de usuarios internos está reservada exclusivamente a administradores
 * autenticados en `/panel/usuarios`, mientras que las cuentas de compradores se
 * emiten de forma aislada en `commerce_customers` únicamente tras cobro verificado.
 */
class RegisteredUserController extends Controller
{
    public function create(): RedirectResponse
    {
        return redirect()->route('login');
    }

    public function store(Request $request): never
    {
        abort(403, 'El registro público de usuarios está deshabilitado.');
    }
}
