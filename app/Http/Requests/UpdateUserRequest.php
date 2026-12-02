<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validación para la actualización de usuarios existentes.
 */
class UpdateUserRequest extends FormRequest
{
    /**
     * El middleware de ruta ya garantiza que solo el admin llega aquí.
     */
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && method_exists($user, 'hasRole') && $user->hasRole('admin');
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('name')) {
            $cleanName = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', strip_tags((string) $this->input('name'))) ?? '';
            $this->merge(['name' => trim(preg_replace('/\s+/u', ' ', $cleanName) ?? '')]);
        }

        if ($this->has('email')) {
            $this->merge(['email' => mb_strtolower(trim((string) $this->input('email')))]);
        }
    }

    /**
     * Reglas de validación para actualizar un usuario.
     * El email es único excepto para el propio usuario que se edita.
     */
    public function rules(): array
    {
        $routeUser = $this->route('user');
        $userId = is_object($routeUser) ? $routeUser->id : $routeUser;

        return [
            'name'     => ['required', 'string', 'min:2', 'max:255'],
            'email'    => ['required', 'string', 'lowercase', 'email:rfc', 'max:255', \Illuminate\Validation\Rule::unique('users', 'email')->ignore($userId)],
            'rol'      => ['required', 'string', \Illuminate\Validation\Rule::exists('roles', 'name')->where('guard_name', 'web')],
            'password' => ['nullable', 'string', 'max:128', \Illuminate\Validation\Rules\Password::defaults()],
        ];
    }

    /**
     * Mensajes de error en castellano.
     */
    public function messages(): array
    {
        return [
            'name.required'  => 'El nombre es obligatorio.',
            'name.max'       => 'El nombre no puede superar los 255 caracteres.',
            'email.required' => 'El correo electrónico es obligatorio.',
            'email.email'    => 'El formato del correo electrónico no es válido.',
            'email.unique'   => 'Este correo ya está registrado en otro usuario.',
            'rol.required'   => 'Debes asignar un rol al usuario.',
            'rol.exists'     => 'El rol seleccionado no es válido.',
        ];
    }
}
