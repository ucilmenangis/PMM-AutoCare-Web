<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Pesanan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexPesananRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** `status` boleh berisi beberapa nilai dipisah koma, misalnya `menunggu,dikerjakan`. */
    protected function prepareForValidation(): void
    {
        if (is_string($this->status)) {
            $this->merge(['status' => array_values(array_filter(array_map('trim', explode(',', $this->status))))]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'status' => ['nullable', 'array'],
            'status.*' => ['string', 'distinct', Rule::in([
                Pesanan::STATUS_MENUNGGU,
                Pesanan::STATUS_DITERIMA,
                Pesanan::STATUS_DITOLAK,
                Pesanan::STATUS_DIKERJAKAN,
                Pesanan::STATUS_SIAP_DICEK,
                Pesanan::STATUS_SELESAI,
                Pesanan::STATUS_DIBATALKAN,
            ])],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'status.*.in' => 'Status pesanan tidak dikenal.',
            'status.*.distinct' => 'Status pesanan tidak boleh diulang.',
        ];
    }
}
