<?php

namespace App\Http\Requests\Admin;

use App\Support\LoteTarjetas;
use Illuminate\Foundation\Http\FormRequest;

class LoteTarjetasRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'cantidad' => ['required', 'integer', 'min:1', 'max:'.LoteTarjetas::MAXIMO],
        ];
    }
}
