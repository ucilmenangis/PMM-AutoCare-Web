<?php

namespace App\Http\Requests\Admin;

use App\Models\SlotJadwal;
use Illuminate\Foundation\Http\FormRequest;

class StoreSlotRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'tanggal' => ['required', 'date_format:Y-m-d'],
            'jam_mulai' => ['required', 'date_format:H:i'],
            'jam_selesai' => ['required', 'date_format:H:i', 'after:jam_mulai'],
            'kuota' => ['required', 'integer', 'min:1', 'max:20'],
        ];
    }

    /**
     * Satu jam hanya boleh punya satu slot (ada unique index
     * pada tanggal + jam_mulai).
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function ($validator) {
                $bentrok = SlotJadwal::where('tanggal', $this->input('tanggal'))
                    ->where('jam_mulai', $this->input('jam_mulai'))
                    ->exists();

                if ($bentrok) {
                    $validator->errors()->add(
                        'jam_mulai',
                        'Slot pada tanggal dan jam tersebut sudah ada. Silakan pilih jam lain.',
                    );
                }
            },
        ];
    }
}
