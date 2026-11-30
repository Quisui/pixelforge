<?php

namespace App\Credits;

use App\Money\Charge;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

final class InsufficientCredits extends RuntimeException
{
    public function __construct(public readonly int $needed, public readonly int $available)
    {
        parent::__construct('This generation needs up to '.Charge::formatCents($needed).' held, you have '.Charge::formatCents($available).'. Buy credits to continue.');
    }

    public function render(Request $request): JsonResponse|RedirectResponse
    {
        return $request->expectsJson()
            ? response()->json(['code' => 'insufficient_credits', 'message' => $this->getMessage(), 'credits_url' => route('credits.index'), 'errors' => ['credits' => [$this->getMessage()]]], 422)
            : back()->withErrors(['credits' => $this->getMessage()]);
    }
}
