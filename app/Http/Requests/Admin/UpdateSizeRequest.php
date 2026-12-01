<?php

namespace App\Http\Requests\Admin;

class UpdateSizeRequest extends StoreSizeRequest
{
    public function rules(): array
    {
        return [
            'name'         => 'sometimes|required|string|max:120|min:2',
            'width'        => 'sometimes|required|string|max:20',
            'height'       => 'sometimes|required|string|max:20',
            'type'         => 'nullable|string|max:50',
            'is_active'    => 'sometimes|boolean',
            'sort_order'   => 'sometimes|integer|min:0',

            'image'        => 'nullable|image|mimes:png,jpg,jpeg,webp|max:3000',
            'currentImage' => 'nullable|string|max:255',
        ];
    }
}