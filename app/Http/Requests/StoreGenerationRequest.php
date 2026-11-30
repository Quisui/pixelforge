<?php

namespace App\Http\Requests;

use App\Concerns\GenerationInputRules;
use Illuminate\Foundation\Http\FormRequest;

/** @method array{prompt: string, size: string, quality: string, reference_images?: list<string>} validated() */
final class StoreGenerationRequest extends FormRequest
{
    use GenerationInputRules;

    /** @return array<string, array<mixed>> */
    public function rules(): array
    {
        return $this->generationInputRules();
    }
}
