<?php

namespace App\Http\Controllers;

use App\Actions\Leads\ImportLeads;
use App\Actions\Leads\SendLeadEmails;
use App\Enums\LeadStatus;
use App\Mail\LeadMail;
use App\Models\CatalogService;
use App\Models\Lead;
use App\Support\Brand;
use App\Support\EmailHtml;
use App\Support\LeadMessage;
use App\Support\MailTemplates;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Leads (posibles clientes). Ver: leads.view · cada acción con su permiso (leads.create, .edit, .contact, .delete). */
class LeadController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = [
            'q' => trim((string) $request->query('q')),
            'status' => LeadStatus::tryFrom((string) $request->query('status'))?->value ?? '',
            'industry' => (string) $request->query('industry'),
            'location' => (string) $request->query('location'),
        ];

        $like = '%'.addcslashes(mb_strtolower($filters['q']), '%_\\').'%';

        $leads = Lead::query()
            ->when($filters['q'] !== '', fn ($query) => $query->where(fn ($w) => $w
                ->whereRaw('lower(name) like ?', [$like])->orWhereRaw('lower(email) like ?', [$like])->orWhere('phone', 'like', $like)->orWhereRaw('lower(location) like ?', [$like])))
            ->when($filters['status'] !== '', fn ($query) => $query->where('status', $filters['status']))
            ->when($filters['industry'] !== '', fn ($query) => $query->where('industry', $filters['industry']))
            ->when($filters['location'] !== '', fn ($query) => $query->where('location', $filters['location']))
            ->with(['quotes:id,lead_id,number,status', 'convertedClient:id,business_name,trade_name'])
            ->latest('id')->paginate(50)->withQueryString()
            ->through(fn (Lead $l) => [
                'id' => $l->id,
                'name' => $l->name,
                'industry' => $l->industry,
                'location' => $l->location,
                'source' => $l->source,
                'email' => $l->email,
                'phone' => $l->phone,
                'whatsapp' => $l->whatsapp,
                'status' => $l->status->value,
                'notes' => $l->notes,
                'last_contacted_at' => $l->last_contacted_at?->toIso8601String(),
                'unsubscribed' => $l->unsubscribed_at !== null,
                'follow_up_at' => $l->follow_up_at?->toDateString(),
                'follow_up_note' => $l->follow_up_note,
                'quotes' => $l->quotes->map(fn ($q) => ['id' => $q->id, 'number' => $q->number])->values(),
                'client' => $l->convertedClient ? ['id' => $l->convertedClient->id, 'name' => $l->convertedClient->displayName()] : null,
                'follow_up_overdue' => $l->follow_up_at !== null && $l->follow_up_at->lt(today()) && ! in_array($l->status->value, ['cliente', 'descartado'], true),
            ]);

        return Inertia::render('Leads/Index', [
            'leads' => $leads,
            'filters' => $filters,
            'statuses' => LeadStatus::options(),
            'counts' => Lead::selectRaw('status, count(*) as total')->groupBy('status')->toBase()->pluck('total', 'status'),
            'industries' => Lead::whereNotNull('industry')->distinct()->orderBy('industry')->pluck('industry'),
            'locations' => Lead::whereNotNull('location')->distinct()->orderBy('location')->pluck('location'),
            'services' => CatalogService::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'presets' => config('leads.presets'),
            'company' => Brand::shortName(),
            'meetingUrl' => Settings::get('leads.meeting_url'),
            'remainingToday' => SendLeadEmails::remainingToday(),
            'can' => [
                'create' => $request->user()->can('leads.create'),
                'edit' => $request->user()->can('leads.edit'),
                'contact' => $request->user()->can('leads.contact'),
                'delete' => $request->user()->can('leads.delete'),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Lead::create($this->validated($request) + ['created_by' => $request->user()->id]);

        return back()->with('success', 'Lead agregado.');
    }

    public function update(Request $request, Lead $lead): RedirectResponse
    {
        $lead->update($this->validated($request, $lead));

        return back()->with('success', 'Lead actualizado.');
    }

    public function status(Request $request, Lead $lead): RedirectResponse
    {
        $lead->update($request->validate(['status' => ['required', Rule::enum(LeadStatus::class)]]));

        return back();
    }

    /** Programa (o borra) el recordatorio de seguimiento: la persona que lo programa recibe el aviso ese día. */
    public function followUp(Request $request, Lead $lead): RedirectResponse
    {
        $data = $request->validate([
            'follow_up_at' => ['nullable', 'date', 'after_or_equal:today'],
            'follow_up_note' => ['nullable', 'string', 'max:200'],
        ]);

        $lead->update([
            'follow_up_at' => $data['follow_up_at'] ?? null,
            'follow_up_note' => ($data['follow_up_at'] ?? null) ? ($data['follow_up_note'] ?? null) : null,
            'follow_up_user_id' => ($data['follow_up_at'] ?? null) ? $request->user()->id : null,
            'follow_up_notified_on' => null,
        ]);

        return back()->with('success', $lead->follow_up_at ? 'Seguimiento programado.' : 'Seguimiento quitado.');
    }

    public function destroy(Request $request, Lead $lead): RedirectResponse
    {
        $lead->delete();
        activity('leads')->causedBy($request->user())->performedOn($lead)->log('Lead eliminado');

        return back()->with('success', 'Lead eliminado.');
    }

    public function import(Request $request, ImportLeads $importer): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:2048', 'extensions:csv,txt']]);

        $r = $importer->handle((string) $request->file('file')->get(), $request->user());
        activity('leads')->causedBy($request->user())->withProperties($r)->log('Leads importados desde CSV');

        $message = "Se cargaron {$r['imported']} ".($r['imported'] === 1 ? 'lead' : 'leads').'.';
        if ($r['duplicated']) {
            $message .= " {$r['duplicated']} ya estaban.";
            if ($r['updated']) {
                $message .= " A {$r['updated']} se les completó la ubicación.";
            }
        }
        if ($r['skipped']) {
            $message .= " {$r['skipped']} filas sin nombre o sin contacto (filas ".implode(', ', $r['skipped_rows']).').';
        }

        return back()->with('success', $message);
    }

    public function sample(): StreamedResponse
    {
        return response()->streamDownload(function () {
            echo "\xEF\xBB\xBFnombre;rubro;email;telefono\nPanadería La Espiga;Gastronomía;contacto@ejemplo.com;343 455-0000\n";
        }, 'plantilla-leads.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function preview(Request $request): JsonResponse
    {
        $campaign = $this->campaign($request);
        $lead = Lead::find($request->integer('lead_id'));
        $vars = LeadMessage::vars($campaign, $lead);

        if (($campaign['mode'] ?? 'design') === 'html') {
            return response()->json([
                'subject' => LeadMessage::personalize($campaign['subject'], $lead),
                'html' => EmailHtml::render($campaign['html'], $lead, $lead?->unsubscribeUrl() ?? '#'),
            ]);
        }

        return response()->json([
            'subject' => MailTemplates::render('lead.outreach', $vars)['subject'],
            'html' => MailTemplates::html('lead.outreach', $vars),
        ]);
    }

    public function send(Request $request, SendLeadEmails $sender): RedirectResponse
    {
        $data = $request->validate([
            'lead_ids' => ['required', 'array', 'min:1', 'max:500'],
            'lead_ids.*' => ['integer', 'distinct'],
        ]);

        $r = $sender->handle($data['lead_ids'], $this->campaign($request), $request->user());

        if ($r['sent'] === 0) {
            return back()->with('error', $r['over_limit']
                ? 'Llegaste al límite de correos de hoy. Podés seguir mañana.'
                : 'No se envió: esos leads no tienen email, pidieron la baja o ya recibieron un correo en las últimas 24 horas.');
        }

        $message = "{$r['sent']} ".($r['sent'] === 1 ? 'correo en camino.' : 'correos en camino.');
        if ($r['excluded']) {
            $message .= " {$r['excluded']} excluidos (sin email, de baja o contactados hace menos de 24 horas).";
        }
        if ($r['over_limit']) {
            $message .= " {$r['over_limit']} quedaron fuera por el límite diario.";
        }

        return back()->with('success', $message);
    }

    /** Manda el correo (tal como saldría) a quien lo está armando, para verlo en su casilla antes de enviar. */
    public function test(Request $request): RedirectResponse
    {
        $campaign = $this->campaign($request);
        abort_unless(filter_var($request->user()->email, FILTER_VALIDATE_EMAIL), 422);

        Mail::to($request->user()->email)->send(new LeadMail(null, $campaign, true));

        return back()->with('success', "Te mandamos una prueba a {$request->user()->email}.");
    }

    /** Deja registrado que se abrió el chat de WhatsApp con el lead. */
    public function whatsapp(Request $request, Lead $lead, SendLeadEmails $sender): RedirectResponse
    {
        abort_if($lead->unsubscribed_at !== null, 422, 'Este contacto pidió no recibir más mensajes.');

        $lead->contacts()->create(['channel' => 'whatsapp', 'user_id' => $request->user()->id]);
        $sender->markContacted($lead);

        return back();
    }

    private function validated(Request $request, ?Lead $lead = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'industry' => ['nullable', 'string', 'max:120'],
            'location' => ['nullable', 'string', 'max:160'],
            'email' => ['nullable', 'required_without:phone', 'email', 'max:190', Rule::unique('leads', 'email')->whereNull('deleted_at')->ignore($lead)],
            'phone' => ['nullable', 'required_without:email', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], [
            'email.required_without' => 'Cargá un email o un teléfono.',
            'phone.required_without' => 'Cargá un teléfono o un email.',
            'email.unique' => 'Ya hay un lead con ese email.',
        ]);

        if (Lead::clean($data['name']) === null) {
            abort(back()->withErrors(['name' => 'Escribí un nombre.']));
        }

        return $data;
    }

    /** @return array<string, mixed> */
    private function campaign(Request $request): array
    {
        return $request->validate([
            'subject' => ['required', 'string', 'max:150'],
            'mode' => ['nullable', Rule::in(['design', 'html'])],
            'html' => ['required_if:mode,html', 'nullable', 'string', 'max:'.EmailHtml::MAX_LENGTH],
            'title' => ['required_unless:mode,html', 'nullable', 'string', 'max:90'],
            'subtitle' => ['nullable', 'string', 'max:160'],
            'message' => ['required_unless:mode,html', 'nullable', 'string', 'max:3000'],
            'service_ids' => ['nullable', 'array', 'max:12'],
            'service_ids.*' => ['integer'],
            'meeting' => ['required', 'boolean'],
            'meeting_url' => ['nullable', 'url:https', 'regex:/^[^\s\[\]|]+$/', 'max:300'],
        ]);
    }
}
