<?php

namespace App\Http\Requests\Admin;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UsageReportRequest extends FormRequest
{
    // GET /v1/usage refuses longer ranges.
    public const int MAX_DAYS = 92;

    public function authorize(): bool
    {
        // The route's can:viewAdminReport middleware already limits this to admins.
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (! $validator->errors()->isEmpty()) {
                    return;
                }

                if ($this->startDate()->gt($this->endDate())) {
                    $validator->errors()->add('start_date', __('The start date must be on or before the end date.'));

                    return;
                }

                if ($this->startDate()->diffInDays($this->endDate()) + 1 > self::MAX_DAYS) {
                    $validator->errors()->add('end_date', __('The report can cover at most :days days.', ['days' => self::MAX_DAYS]));
                }
            },
        ];
    }

    /**
     * Defaults to the last 30 UTC days, like /v1/usage.
     */
    public function startDate(): CarbonImmutable
    {
        return $this->filled('start_date')
            ? CarbonImmutable::createFromFormat('!Y-m-d', $this->string('start_date')->toString(), 'UTC')
            : $this->endDate()->subDays(29);
    }

    public function endDate(): CarbonImmutable
    {
        return $this->filled('end_date')
            ? CarbonImmutable::createFromFormat('!Y-m-d', $this->string('end_date')->toString(), 'UTC')
            : CarbonImmutable::today('UTC');
    }
}
