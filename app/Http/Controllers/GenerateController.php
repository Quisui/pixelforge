<?php

namespace App\Http\Controllers;

use App\Models\Generation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

final class GenerateController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $request->validate(['retry' => ['sometimes', 'string']]);
        $prefill = null;
        if ($request->filled('retry')) {
            abort_unless(Str::isUuid($request->query('retry')), 404);
            $generation = Generation::query()->findOrFail($request->query('retry'));
            Gate::authorize('view', $generation);
            $prefill = $generation->retryInput();
        }
        $admin = $request->user()->is_admin;

        return Inertia::render('Generate', [
            'defaults' => ['prompt' => '', 'size' => '1024x1024', 'quality' => 'medium', 'reference_images' => []],
            'prefill' => $prefill, 'inFlightCount' => $request->user()->generations()->inFlight()->count(),
            'maxInFlight' => Generation::MAX_IN_FLIGHT, 'maxReferences' => Generation::MAX_REFERENCES, 'isAdmin' => $admin,
            'simulateKeywords' => $admin ? ['[succeed]', '[fail]', '[slow]', '[duplicate]', '[blocked]', '[overloaded]'] : [],
        ]);
    }
}
