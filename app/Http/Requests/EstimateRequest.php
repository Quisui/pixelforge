<?php

namespace App\Http\Requests;

use App\Concerns\GenerationInputRules;
use Illuminate\Foundation\Http\FormRequest;

final class EstimateRequest extends FormRequest
{
    use GenerationInputRules;

    /** @return array<string, array<mixed>> */
    public function rules(): array
    {
        return $this->generationInputRules();
    }
}
