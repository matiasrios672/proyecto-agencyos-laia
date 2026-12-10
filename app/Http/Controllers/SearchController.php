<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Lead;
use App\Models\Quote;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Búsqueda global (Ctrl+K): clientes, leads y presupuestos, solo lo que la persona puede ver. */
class SearchController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        $q = trim(mb_substr((string) $request->query('q'), 0, 60));

        if (mb_strlen($q) < 2) {
            return response()->json(['results' => []]);
        }

        $like = '%'.addcslashes(mb_strtolower($q), '%_\\').'%';
        $results = [];

        if ($user->can('viewAny', Client::class)) {
            Client::visibleTo($user)->where('is_active', true)
                ->where(fn ($w) => $w->whereRaw('lower(business_name) like ?', [$like])->orWhereRaw('lower(coalesce(trade_name, \'\')) like ?', [$like])
                    ->orWhereRaw('lower(coalesce(email, \'\')) like ?', [$like]))
                ->orderBy('business_name')->limit(6)->get()
                ->each(function (Client $c) use (&$results) {
                    $results[] = ['type' => 'Cliente', 'label' => $c->displayName(), 'sub' => $c->email, 'href' => "/clientes/{$c->id}", 'image' => $c->photoUrl()];
                });
        }

        if ($user->can('leads.view')) {
            Lead::query()
                ->where(fn ($w) => $w->whereRaw('lower(name) like ?', [$like])->orWhereRaw('lower(coalesce(email, \'\')) like ?', [$like])->orWhere('phone', 'like', $like))
                ->orderBy('name')->limit(5)->get()
                ->each(function (Lead $l) use (&$results) {
                    $results[] = ['type' => 'Lead', 'label' => $l->name, 'sub' => $l->industry, 'href' => '/leads?q='.rawurlencode($l->name)];
                });
        }

        if ($user->can('quotes.view')) {
            Quote::query()
                ->where(fn ($w) => $w->whereRaw('lower(number) like ?', [$like])->orWhereRaw('lower(coalesce(prospect_name, \'\')) like ?', [$like]))
                ->latest('id')->limit(5)->get()
                ->each(function (Quote $z) use (&$results) {
                    $results[] = ['type' => 'Presupuesto', 'label' => $z->number, 'sub' => $z->prospect_name, 'href' => "/presupuestos/{$z->id}"];
                });
        }

        return response()->json(['results' => $results])->header('Cache-Control', 'no-store, private');
    }
}
