<?php

namespace App\Http\Requests\Api\V1;

use Carbon\Carbon;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class TanggalTersediaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'dari' => ['nullable', 'date_format:Y-m-d'],
            'sampai' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:dari'],
        ];
    }

    /** Rentang dibatasi setahun agar satu request tidak menarik data berlebih. */
    protected function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $dari = $this->input('dari');
            $sampai = $this->input('sampai');

            if (! is_string($dari) || ! is_string($sampai)) {
                return;
            }

            $awal = Carbon::createFromFormat('Y-m-d', $dari);
            $akhir = Carbon::createFromFormat('Y-m-d', $sampai);

            if ($awal && $akhir && $awal->diffInDays($akhir) > 366) {
                $validator->errors()->add('sampai', 'Rentang tanggal maksimal satu tahun.');
            }
        });
    }
}
