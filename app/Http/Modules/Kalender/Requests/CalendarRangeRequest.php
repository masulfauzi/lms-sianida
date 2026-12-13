<?php

namespace App\Http\Modules\Kalender\Requests;

use App\Http\Modules\Kalender\Services\CalendarService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use InvalidArgumentException;

/**
 * Rentang tanggal kalender (tanggal WIB, `sampai` eksklusif), maksimum CalendarService::MAX_RANGE_DAYS hari.
 */
class CalendarRangeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('kalender.lihat');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'mulai' => ['required', 'date_format:Y-m-d'],
            'sampai' => ['required', 'date_format:Y-m-d', 'after:mulai'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                if ($this->from()->diffInDays($this->to()) > CalendarService::MAX_RANGE_DAYS) {
                    $validator->errors()->add('sampai', 'Rentang tanggal paling lama '.CalendarService::MAX_RANGE_DAYS.' hari.');
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'mulai.required' => 'Tanggal mulai wajib diisi.',
            'mulai.date_format' => 'Tanggal mulai harus berformat TTTT-BB-HH.',
            'sampai.required' => 'Tanggal akhir wajib diisi.',
            'sampai.date_format' => 'Tanggal akhir harus berformat TTTT-BB-HH.',
            'sampai.after' => 'Tanggal akhir harus setelah tanggal mulai.',
        ];
    }

    /**
     * Awal rentang: pukul 00.00 WIB tanggal `mulai`, dalam UTC.
     */
    public function from(): CarbonImmutable
    {
        return $this->jakartaDate('mulai');
    }

    /**
     * Akhir rentang (eksklusif): pukul 00.00 WIB tanggal `sampai`, dalam UTC.
     */
    public function to(): CarbonImmutable
    {
        return $this->jakartaDate('sampai');
    }

    protected function jakartaDate(string $key): CarbonImmutable
    {
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $this->string($key)->toString(), CalendarService::TIMEZONE);

        if (! $date instanceof CarbonImmutable) {
            throw new InvalidArgumentException("Tanggal {$key} tidak valid.");
        }

        return $date->utc();
    }
}
