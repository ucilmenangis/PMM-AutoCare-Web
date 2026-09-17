<?php

namespace App\Http\Requests\Admin;

use App\Models\SlotJadwal;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSlotRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'kuota' => ['required', 'integer', 'min:1', 'max:20'],
            'status' => ['required', Rule::in([
                SlotJadwal::STATUS_DIBUKA,
                SlotJadwal::STATUS_DITUTUP,
            ])],
        ];
    }
}
