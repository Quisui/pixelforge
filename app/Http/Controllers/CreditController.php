<?php

namespace App\Http\Controllers;

use App\Credits\CreditLedger;
use App\Enums\CreditPack;
use App\Http\Requests\PurchaseCreditsRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

final class CreditController extends Controller
{
    public function index(Request $request, CreditLedger $ledger): Response
    {
        $user = $request->user();

        return Inertia::render('credits/Index', [
            'balance_cents' => $ledger->available($user), 'held_cents' => $ledger->held($user),
            'packs' => array_map(fn (CreditPack $pack) => ['value' => $pack->value, 'cents' => $pack->cents(), 'label' => $pack->label()], CreditPack::cases()),
            'purchase_token' => (string) Str::uuid(),
            'entries' => $user->creditEntries()->orderByDesc('id')->paginate(20, ['id', 'kind', 'cents', 'generation_id', 'created_at']),
        ]);
    }

    public function purchase(PurchaseCreditsRequest $request, CreditLedger $ledger): JsonResponse|RedirectResponse
    {
        $pack = CreditPack::from($request->integer('pack'));
        $added = $ledger->topup($request->user(), $pack->cents(), $request->validated('token'));
        if ($request->expectsJson()) {
            return response()->json(['available_cents' => $ledger->available($request->user()), 'added' => $added], $added ? 201 : 200);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Credits added.']);

        return to_route('credits.index');
    }
}
