<?php

namespace App\Http\Controllers;

use App\Generations\CreateGeneration;
use App\Http\Requests\StoreGenerationRequest;
use App\Models\Generation;
use App\Pricing\PricingUnavailable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

final class GenerationController extends Controller
{
    public function retry(Generation $generation): JsonResponse
    {
        Gate::authorize('view', $generation);

        return response()->json($generation->retryInput());
    }

    public function store(StoreGenerationRequest $request, CreateGeneration $create): JsonResponse|RedirectResponse
    {
        try {
            $generation = $create->create($request->user(), $request->validated());
        } catch (PricingUnavailable) {
            $message = 'Pricing is temporarily unavailable. Try again shortly.';

            return $request->expectsJson()
                ? response()->json(['message' => $message], 503)
                : back()->withErrors(['prompt' => $message]);
        }

        return $request->expectsJson()
            ? response()->json(['id' => $generation->id, 'status' => $generation->status->value, 'label' => $generation->status->label()], 201)
            : to_route('history')->with('generation_id', $generation->id);
    }
}
