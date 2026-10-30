<?php

namespace App\Http\Requests\Api\V1;

use App\Services\ReportService;
use Illuminate\Foundation\Http\FormRequest;

class ReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'start' => ['nullable', 'date_format:Y-m-d'],
            'end' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start'],
        ];
    }

    /**
     * Tolak tanggal masa depan dan rentang lebih dari 366 hari; aturannya
     * sama dengan halaman laporan web (ReportService::masalahRentang).
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function ($validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $laporan = app(ReportService::class);
                $masalah = $laporan->masalahRentang($laporan->rentang($this->input('start'), $this->input('end')));

                foreach ($masalah as $kolom => $pesan) {
                    $validator->errors()->add($kolom, $pesan);
                }
            },
        ];
    }
}
