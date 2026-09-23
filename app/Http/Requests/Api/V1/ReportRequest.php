<?php

namespace App\Http\Requests\Api\V1;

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
     * Resolve an inclusive local-business date range and UTC query bounds.
     *
     * @return array{start: CarbonImmutable, end: CarbonImmutable, start_utc: CarbonImmutable, end_utc: CarbonImmutable, timezone: string}
     */
    public function range(): array
    {
        $timezone = (string) config('app.business_timezone', 'Asia/Jakarta');
        $today = CarbonImmutable::now($timezone)->startOfDay();
        $start = CarbonImmutable::parse((string) ($this->input('start') ?: $today->startOfMonth()->format('Y-m-d')), $timezone)->startOfDay();
        $end = CarbonImmutable::parse((string) ($this->input('end') ?: $today->format('Y-m-d')), $timezone)->endOfDay();

        return [
            'start' => $start,
            'end' => $end,
            'start_utc' => $start->utc(),
            'end_utc' => $end->utc(),
            'timezone' => $timezone,
        ];
    }
}
