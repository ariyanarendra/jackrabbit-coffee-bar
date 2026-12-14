<?php

namespace App\Http\Requests\Api\V1\Inventori;

use Illuminate\Foundation\Http\FormRequest;

class TambahStokRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'kode_menu' => ['required', 'string', 'max:255'],
            'jumlah' => ['required', 'integer', 'between:1,10000'],
            'restok_id' => ['required', 'uuid'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'jumlah.required' => 'Masukkan jumlah stok yang diterima.',
            'jumlah.integer' => 'Jumlah stok harus berupa bilangan bulat.',
            'jumlah.between' => 'Jumlah stok harus antara 1 dan 10.000 unit.',
        ];
    }
}
