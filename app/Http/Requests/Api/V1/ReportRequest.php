<?php

namespace App\Http\Requests\Api\V1;

use App\Services\ReportService;
use Carbon\CarbonImmutable;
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
     * Reject future business dates and ranges longer than one inclusive year.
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

                $timezone = (string) config('app.business_timezone', 'Asia/Jakarta');
                $today = CarbonImmutable::now($timezone)->startOfDay();
                $rentang = app(ReportService::class)->rentang(
                    $this->input('start'),
                    $this->input('end'),
                );
                $start = $rentang['start'];
                $end = $rentang['end']->startOfDay();

                if ($start->isAfter($today)) {
                    $validator->errors()->add('start', 'Tanggal mulai laporan tidak boleh di masa depan.');
                }

                if ($end->isAfter($today)) {
                    $validator->errors()->add('end', 'Tanggal akhir laporan tidak boleh di masa depan.');
                }

                if ($start->isAfter($end)) {
                    $validator->errors()->add('end', 'Tanggal akhir laporan harus sama atau setelah tanggal mulai efektif.');

                    return;
                }

                if ($start->diffInDays($end) + 1 > 366) {
                    $validator->errors()->add('end', 'Rentang laporan maksimal 366 hari.');
                }
            },
        ];
    }

    /**
     * Resolve an inclusive local-business date range and UTC query bounds.
     *
     * @return array{start: CarbonImmutable, end: CarbonImmutable, start_utc: CarbonImmutable, end_utc: CarbonImmutable, timezone: string}
     */
    public function range(): array
    {
        return app(ReportService::class)->rentang(
            $this->input('start'),
            $this->input('end'),
        );
    }
}
