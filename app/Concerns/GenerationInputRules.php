<?php

namespace App\Concerns;

use App\Enums\Quality;
use App\Enums\Size;
use App\Models\Generation;
use Illuminate\Validation\Rule;

trait GenerationInputRules
{
    /** @return array<string, array<mixed>> */
    protected function generationInputRules(): array
    {
        return [
            'prompt' => ['required', 'string', 'min:1', 'max:4000', 'regex:/\S/u'],
            'size' => ['required', Rule::enum(Size::class)],
            'quality' => ['required', Rule::enum(Quality::class)],
            'reference_images' => ['sometimes', 'array', 'list', 'max:'.Generation::MAX_REFERENCES],
            'reference_images.*' => ['required', 'string', 'url:https'],
        ];
    }
}
