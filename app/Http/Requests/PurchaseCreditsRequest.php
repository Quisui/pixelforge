<?php

namespace App\Http\Requests;

use App\Enums\CreditPack;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class PurchaseCreditsRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['pack' => ['required', 'integer', Rule::enum(CreditPack::class)], 'token' => ['required', 'uuid']];
    }
}
