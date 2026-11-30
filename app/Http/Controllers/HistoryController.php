<?php

namespace App\Http\Controllers;

use App\Http\Resources\GenerationResource;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class HistoryController extends Controller
{
    public function __invoke(Request $request): Response
    {
        return Inertia::render('History', [
            'generations' => fn () => GenerationResource::collection($request->user()->generations()->with('webhookEvents')->latest()->orderByDesc('id')->simplePaginate(15)),
            'highlight' => $request->session()->get('generation_id'),
        ]);
    }
}
