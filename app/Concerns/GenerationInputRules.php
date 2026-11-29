<?php

namespace App\Concerns;

use App\Enums\Quality;
use App\Enums\Size;
use Illuminate\Validation\Rule;

trait GenerationInputRules
{
    /** @return array<string, array<mixed>> */
    protected function generationInputRules(): array
    {
        return [
            'prompt' => ['required', 'string', 'min:1', 'max:4000'],
            'size' => ['required', Rule::enum(Size::class)],
            'quality' => ['required', Rule::enum(Quality::class)],
            'reference_images' => ['sometimes', 'array', 'max:4'],
            'reference_images.*' => ['required', 'string'],
        ];
    }
}
