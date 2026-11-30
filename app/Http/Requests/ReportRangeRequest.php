<?php

namespace App\Http\Requests;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class ReportRangeRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (! $this->has('start') && ! $this->has('end')) {
            $today = CarbonImmutable::today('UTC');
            $this->merge(['start' => $today->subDays(6)->toDateString(), 'end' => $today->toDateString()]);
        }
    }

    /** @return array<string, array<mixed>> */
    public function rules(): array
    {
        return [
            'start' => ['bail', 'required', 'date_format:Y-m-d'],
            'end' => ['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:start', 'before_or_equal:'.CarbonImmutable::today('UTC')->toDateString()],
            'table' => [$this->routeIs('admin.report.export') ? 'required' : 'sometimes', 'string', Rule::in(['daily', 'users'])],
        ];
    }

    /** @return list<Closure(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isEmpty() && $this->end()->greaterThan($this->start()->addDays(91))) {
                $validator->errors()->add('end', 'The range must cover at most 92 days.');
            }
        }];
    }

    public function start(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->string('start')->toString(), 'UTC')->startOfDay();
    }

    public function end(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->string('end')->toString(), 'UTC')->startOfDay();
    }
}
