<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validación para crear/actualizar items de menú.
 */
class StoreMenuItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Limpia etiquetas HTML y normaliza el subtítulo vacío como nulo antes de validar.
     */
    protected function prepareForValidation(): void
    {
        $prepared = [];

        if ($this->has('title') && is_string($this->input('title'))) {
            $prepared['title'] = trim(strip_tags($this->input('title')));
        }

        if ($this->has('subtitle')) {
            $rawSubtitle = is_string($this->input('subtitle'))
                ? trim(strip_tags($this->input('subtitle')))
                : null;
            $prepared['subtitle'] = ($rawSubtitle !== null && $rawSubtitle !== '') ? $rawSubtitle : null;
        }

        if ($prepared !== []) {
            $this->merge($prepared);
        }
    }

    public function rules(): array
    {
        return [
            'title'       => ['required', 'string', 'max:255'],
            'subtitle'    => ['nullable', 'string', 'max:100'],
            'url'         => ['nullable', 'string', 'max:500'],
            'route_name'  => ['nullable', 'string', 'max:255'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'article_id'  => ['nullable', 'integer', 'exists:articles,id'],
            'page_id'     => ['nullable', 'integer', 'exists:pages,id'],
            'parent_id'   => ['nullable', 'integer', 'exists:menu_items,id'],
            'target'      => ['string', 'in:_self,_blank'],
            'is_nofollow' => ['nullable', 'boolean'],
            'icon'        => ['nullable', 'string', 'max:100'],
            'order'       => ['nullable', 'integer', 'min:0'],
            'is_active'   => ['boolean'],
        ];
    }
}
