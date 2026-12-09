<?php

namespace App\Http\Controllers;

use App\Models\Lead;
use App\Support\Brand;
use Illuminate\Contracts\View\View;

/** Baja de los correos comerciales (página pública, solo con enlace firmado). */
class LeadUnsubscribeController extends Controller
{
    /** Abrir el enlace no da de baja: los antivirus del correo visitan los enlaces solos. */
    public function show(int $lead): View
    {
        $lead = Lead::withTrashed()->findOrFail($lead);

        return view('lead-unsubscribe', ['done' => $lead->unsubscribed_at !== null, 'company' => Brand::company()]);
    }

    public function store(int $lead): View
    {
        $lead = Lead::withTrashed()->findOrFail($lead);

        Lead::withTrashed()
            ->where(fn ($q) => $q->whereKey($lead->id)->when($lead->email, fn ($w) => $w->orWhere('email', $lead->email)))
            ->whereNull('unsubscribed_at')
            ->update(['unsubscribed_at' => now()]);

        activity('leads')->performedOn($lead)->log('Un lead pidió la baja');

        return view('lead-unsubscribe', ['done' => true, 'company' => Brand::company()]);
    }
}
