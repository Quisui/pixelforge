<?php

namespace App\Http\Controllers;

use App\Enums\Quality;
use App\Enums\Size;
use App\Http\Requests\EstimateRequest;
use App\Pricing\Estimator;
use App\Pricing\PricingSource;
use App\Pricing\PricingUnavailable;
use Illuminate\Http\JsonResponse;

final class EstimateController extends Controller
{
    public function __invoke(EstimateRequest $request, PricingSource $source, Estimator $estimator): JsonResponse
    {
        $input = $request->validated();

        try {
            $estimate = $estimator->estimate(
                $source->get(),
                $input['prompt'],
                $request->enum('size', Size::class),
                $request->enum('quality', Quality::class),
                count($input['reference_images'] ?? []),
            );
        } catch (PricingUnavailable) {
            return response()->json(['message' => 'Pricing is temporarily unavailable. Try again shortly.'], 503);
        }

        return response()->json($estimate->toArray());
    }
}
