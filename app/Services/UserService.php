<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\BienvenidaUsuario;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Servicio para la gestión de usuarios.
 *
 * Centraliza toda la lógica de negocio relacionada con usuarios:
 * creación, actualización, activación/desactivación y eliminación.
 *
 * El controlador es delgado (thin controller) y delega aquí.
 */
class UserService
{
    /**
     * Campos permitidos para ordenación.
     * Whitelist de seguridad: el campo de ordenación no se parametriza en SQL.
     */
    private const CAMPOS_ORDENACION = ['name', 'email', 'active', 'created_at'];

    /**
     * Retorna el listado de usuarios con soporte de búsqueda, ordenación y paginación server-side.
     * Diseñado para soportar miles de registros sin afectar al rendimiento.
     *
     * @param  string  $search     Texto de búsqueda (nombre o email)
     * @param  string  $sortField  Campo de ordenación (whitelist)
     * @param  string  $sortOrder  Dirección: 'asc' | 'desc'
     * @param  int     $perPage    Registros por página
     */
    public function listar(
        string $search    = '',
        string $sortField = 'name',
        string $sortOrder = 'asc',
        int    $perPage   = 20,
    ): LengthAwarePaginator {
        // Validación de campo de ordenación (whitelist)
        $sortField = in_array($sortField, self::CAMPOS_ORDENACION, true) ? $sortField : 'name';
        $sortOrder = $sortOrder === 'desc' ? 'desc' : 'asc';

        return User::with('roles')
            ->when($search, function ($query) use ($search) {
                // Búsqueda por nombre o email con LIKE (case-insensitive)
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                      ->orWhere('email', 'like', "%{$search}%");
                });
            })
            ->orderBy($sortField, $sortOrder)
            ->paginate($perPage);
    }

    /**
     * Crea un nuevo usuario con contraseña temporal y le asigna un rol.
     * Envía notificación por email con las credenciales de acceso.
     *
     * @param  array{name: string, email: string, rol: string}  $datos
     */
    public function crear(array $datos): User
    {
        $cleanName = trim(preg_replace('/\s+/u', ' ', strip_tags((string) $datos['name'])) ?? '');
        $cleanEmail = mb_strtolower(trim((string) $datos['email']));

        // Si el admin introdujo contraseña personalizada la usamos; si no, generamos una criptográficamente segura de 16 caracteres
        $passwordTemporal = !empty($datos['password']) ? $datos['password'] : Str::password(16);

        $usuario = \Illuminate\Support\Facades\DB::transaction(function () use ($cleanName, $cleanEmail, $passwordTemporal, $datos): User {
            $nuevo = User::create([
                'name'     => $cleanName,
                'email'    => $cleanEmail,
                'password' => Hash::make($passwordTemporal),
                'active'   => true,
            ]);

            $nuevo->forceFill(['email_verified_at' => now()])->saveQuietly();
            $nuevo->assignRole($datos['rol']);

            return $nuevo;
        });

        // Notificar al usuario tras confirmar la transacción en BD (sin abortar el alta si el servidor SMTP falla)
        try {
            $usuario->notify(new BienvenidaUsuario($passwordTemporal));
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('No se pudo enviar email de bienvenida al crear usuario', [
                'user_id' => $usuario->id,
                'error'   => $e->getMessage(),
            ]);
        }

        return $usuario;
    }

    /**
     * Actualiza los datos de un usuario existente, su rol y opcionalmente su contraseña.
     *
     * @param  array{name: string, email: string, rol: string, password?: string|null}  $datos
     */
    public function actualizar(User $usuario, array $datos): User
    {
        // Impedir que el único administrador activo se quite a sí mismo el rol de administrador dejando el CMS sin gobierno
        if (
            $usuario->id === auth()->id()
            && $usuario->hasRole('admin')
            && $datos['rol'] !== 'admin'
            && User::role('admin')->where('active', true)->count() <= 1
        ) {
            throw new \RuntimeException('No puedes retirarte el rol de administrador siendo el único administrador activo.');
        }

        $payload = [
            'name'  => trim(preg_replace('/\s+/u', ' ', strip_tags((string) $datos['name'])) ?? ''),
            'email' => mb_strtolower(trim((string) $datos['email'])),
        ];

        // Si el admin introdujo una nueva contraseña, la actualizamos
        if (!empty($datos['password'])) {
            $payload['password'] = Hash::make($datos['password']);
        }

        \Illuminate\Support\Facades\DB::transaction(function () use ($usuario, $payload, $datos): void {
            $usuario->update($payload);
            $usuario->syncRoles([$datos['rol']]);
        });

        return $usuario;
    }

    /**
     * Alterna el estado activo/inactivo de un usuario.
     * No permite desactivar la propia cuenta del usuario autenticado.
     *
     * @throws \RuntimeException Si se intenta desactivar la cuenta propia
     */
    public function alternarEstado(User $usuario): User
    {
        if ($usuario->id === auth()->id()) {
            throw new \RuntimeException('No puedes desactivar tu propia cuenta.');
        }

        $usuario->update(['active' => ! $usuario->active]);

        return $usuario->fresh();
    }

    /**
     * Elimina un usuario del sistema (Soft Delete).
     * No permite eliminar la propia cuenta del usuario autenticado.
     *
     * @throws \RuntimeException Si se intenta eliminar la cuenta propia
     */
    public function eliminar(User $usuario): void
    {
        if ($usuario->id === auth()->id()) {
            throw new \RuntimeException('No puedes eliminar tu propia cuenta.');
        }

        $usuario->delete();
    }

    /**
     * Retorna el listado de usuarios eliminados suavemente (papelera).
     */
    public function listarPapelera(
        string $search    = '',
        string $sortField = 'name',
        string $sortOrder = 'asc',
        int    $perPage   = 20,
    ): LengthAwarePaginator {
        $sortField = in_array($sortField, self::CAMPOS_ORDENACION, true) ? $sortField : 'name';
        $sortOrder = $sortOrder === 'desc' ? 'desc' : 'asc';

        return User::onlyTrashed()
            ->with('roles')
            ->when($search, function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                      ->orWhere('email', 'like', "%{$search}%");
                });
            })
            ->orderBy($sortField, $sortOrder)
            ->paginate($perPage);
    }

    /**
     * Restaura un usuario previamente eliminado a la papelera.
     */
    public function restaurar(int $id): User
    {
        $usuario = User::onlyTrashed()->findOrFail($id);
        $usuario->restore();

        return $usuario;
    }

    /**
     * Elimina definitivamente a un usuario de la papelera en base de datos.
     *
     * @throws \RuntimeException Si se intenta eliminar la cuenta propia
     */
    public function eliminarDefinitivo(int $id): void
    {
        if ($id === auth()->id()) {
            throw new \RuntimeException('No puedes eliminar tu propia cuenta.');
        }

        $usuario = User::onlyTrashed()->findOrFail($id);
        $usuario->forceDelete();
    }
}
