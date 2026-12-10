<?php

namespace App\Http\Controllers;

use App\Enums\AccountStatus;
use App\Enums\BillingTiming;
use App\Enums\Currency;
use App\Enums\Frequency;
use App\Enums\SplitRule;
use App\Enums\TaxCondition;
use App\Enums\VaultCategory;
use App\Http\Requests\ClientRequest;
use App\Models\CatalogService;
use App\Models\Client;
use App\Models\ClientLink;
use App\Models\ClientService;
use App\Models\ContentGrid;
use App\Models\Invoice;
use App\Models\KanbanCard;
use App\Models\User;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ClientController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Client::class);

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:'.implode(',', array_column(AccountStatus::cases(), 'value'))],
        ]);

        $user = $request->user();
        $canFinance = $user->can('finance.view');
        $canVault = $user->can('vault.view');

        $paginator = Client::query()
            ->visibleTo($user)
            ->with('users:id,name')
            ->withPendingCounts()
            ->when($filters['q'] ?? null, function ($query, $q) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%';
                $query->where(fn ($w) => $w
                    ->where('business_name', 'ilike', $like)
                    ->orWhere('trade_name', 'ilike', $like)
                    ->orWhere('tax_id', 'ilike', $like)
                    ->orWhere('email', 'ilike', $like));
            })
            ->when($filters['status'] ?? null, fn ($query, $s) => $query->where('account_status', $s))
            ->orderBy('business_name')
            ->paginate(12)
            ->withQueryString();

        // Datos de cada tarjeta, en pocas consultas para toda la página (nunca una por cliente).
        $ids = $paginator->getCollection()->pluck('id');
        $activeServices = ClientService::whereIn('client_id', $ids)->where('status', 'activo')->get()->groupBy('client_id');
        $pending = $canFinance
            ? Invoice::pending()->whereIn('client_id', $ids)->get()->groupBy('client_id')
            : collect();

        $clients = $paginator->through(function (Client $c) use ($activeServices, $pending, $canFinance, $canVault) {
            $services = $activeServices->get($c->id, collect());
            $due = $pending->get($c->id, collect());
            $sum = fn ($rows) => $rows->groupBy(fn ($r) => $r->currency->value)
                ->map(fn ($g, $code) => Money::format((int) $g->sum('amount'), $code))->values()->all();

            return [
                'id' => $c->id,
                'name' => $c->displayName(),
                'photo_url' => $c->photoUrl(),
                'business_name' => $c->business_name,
                'tax_id' => $c->tax_id,
                'email' => $c->email,
                'phone' => $c->phone,
                'whatsapp' => $c->whatsapp,
                'account_status' => $c->account_status->value,
                'is_active' => $c->is_active,
                'team_count' => $c->users_count,
                'pending_data' => $c->pendingData($canVault),
                'team' => $c->users->take(4)->map(fn (User $u) => $u->name)->values(),
                'services_count' => $services->count(),
                // Montos solo para quien puede ver finanzas.
                'monthly' => $canFinance ? $sum($services->where('frequency.value', 'mensual')) : null,
                'pending' => $canFinance ? $sum($due) : null,
                'overdue_count' => $canFinance ? $due->filter(fn ($i) => $i->isOverdue())->count() : null,
            ];
        });

        $counts = Client::query()->visibleTo($user)->selectRaw('account_status, count(*) as total')->groupBy('account_status')->pluck('total', 'account_status');

        return Inertia::render('Clients/Index', [
            'stats' => [
                'total' => (int) $counts->sum(),
                'al_dia' => (int) ($counts['al_dia'] ?? 0),
                'por_vencer' => (int) ($counts['por_vencer'] ?? 0),
                'deuda' => (int) ($counts['deuda'] ?? 0),
            ],
            'clients' => $clients,
            'filters' => ['q' => $filters['q'] ?? '', 'status' => $filters['status'] ?? ''],
            'statusOptions' => AccountStatus::options(),
            'can' => ['create' => $request->user()->can('create', Client::class)],
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', Client::class);

        return Inertia::render('Clients/Form', [
            'client' => null,
            'taxConditions' => TaxCondition::options(),
        ]);
    }

    public function store(ClientRequest $request): RedirectResponse
    {
        Gate::authorize('create', Client::class);

        $client = Client::create($request->validated());

        // Si quien crea no ve todos los clientes, queda asignado para no perder acceso al cliente que creó.
        if (! $request->user()->can('clients.view_all')) {
            $client->users()->attach($request->user()->id);
        }

        activity('clients')->performedOn($client)->causedBy($request->user())->log('Cliente creado');

        return redirect()->route('clients.show', $client)->with('success', 'Cliente creado.');
    }

    public function show(Request $request, Client $client): Response
    {
        Gate::authorize('view', $client);
        $user = $request->user();

        $canReveal = $user->can('revealVault', $client);
        $canFinance = $user->can('viewFinance', $client);

        $canAssets = Gate::forUser($user)->allows('viewForClient', [ContentGrid::class, $client]);

        // Conteos para los datos pendientes; sin permiso de bóveda, esta no cuenta ni se nombra.
        $completion = Client::withPendingCounts()->find($client->id);

        return Inertia::render('Clients/Show', [
            'client' => [
                'id' => $client->id,
                'business_name' => $client->business_name,
                'trade_name' => $client->trade_name,
                'name' => $client->displayName(),
                'photo_url' => $client->photoUrl(),
                'tax_id' => $client->tax_id,
                'tax_condition' => $client->tax_condition?->value,
                'tax_condition_label' => $client->tax_condition?->label(),
                'contact_name' => $client->contact_name,
                'email' => $client->email,
                'phone' => $client->phone,
                'whatsapp' => $client->whatsapp,
                'website' => $client->website,
                'address' => $client->address,
                'city' => $client->city,
                'notes' => $client->notes,
                'account_status' => $client->account_status->value,
                'is_active' => $client->is_active,
            ],
            'team' => $client->users()->orderBy('name')->get(['users.id', 'users.name', 'users.job_title'])
                ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'job_title' => $u->job_title]),
            'vault' => $canReveal ? $client->vaultItems()->orderBy('category')->orderBy('label')->get()
                ->map(fn ($i) => [
                    'id' => $i->id,
                    'category' => $i->category->value,
                    'category_label' => $i->category->label(),
                    'label' => $i->label,
                    'url' => $i->url,
                    'username' => $i->username,
                    'has_secret' => $i->getRawOriginal('secret') !== null,
                    'has_notes' => $i->getRawOriginal('notes') !== null,
                ]) : [],
            'vaultCategories' => VaultCategory::options(),
            'assets' => $canAssets ? [
                'links' => $client->links->map(fn (ClientLink $l) => ['id' => $l->id, 'category' => $l->category, 'label' => $l->label, 'url' => $l->url, 'note' => $l->note])->values(),
                'brand' => ['colors' => $client->brand['colors'] ?? [], 'tone' => $client->brand['tone'] ?? '', 'hashtags' => $client->brand['hashtags'] ?? ''],
                'categories' => ClientLink::CATEGORIES,
                'canEdit' => Gate::forUser($user)->allows('manageForClient', [ContentGrid::class, $client]),
            ] : null,
            'statusOptions' => AccountStatus::options(),
            'services' => $client->services()->with('assignee:id,name')->orderBy('status')->orderBy('name')->get()
                ->map(fn (ClientService $s) => [
                    'id' => $s->id,
                    'name' => $s->name,
                    'frequency' => $s->frequency->value,
                    'frequency_label' => $s->frequency->label(),
                    'due_day' => $s->due_day,
                    'billing_timing' => $s->billing_timing->value,
                    'status' => $s->status,
                    'catalog_service_id' => $s->catalog_service_id,
                    'assignee' => $s->assignee ? ['id' => $s->assignee->id, 'name' => $s->assignee->name] : null,
                ] + ($canFinance ? [
                    // Montos y reparto solo para quien puede ver finanzas.
                    'amount_label' => Money::format($s->amount, $s->currency),
                    'amount' => Money::toDecimal($s->amount),
                    'currency' => $s->currency->value,
                    'split_rule' => $s->split_rule->value,
                    'split_label' => $this->splitLabel($s),
                    'split_percent' => $s->split_percent !== null ? (float) $s->split_percent : null,
                    'split_amount' => $s->split_amount !== null ? Money::toDecimal($s->split_amount) : null,
                ] : [])),
            // Cobros del cliente: solo para quien puede ver finanzas.
            'invoices' => $canFinance
                ? $client->invoices()->orderByDesc('due_date')->limit(12)->get()->map(fn ($i) => [
                    'id' => $i->id,
                    'number' => $i->number,
                    'description' => $i->description,
                    'amount_label' => Money::format($i->amount, $i->currency),
                    'due_date' => $i->due_date->toDateString(),
                    'status' => $i->effectiveStatus()->value,
                ])
                : [],
            'pending_data' => $completion->pendingData($canReveal),
            'profile_percent' => $completion->profileCompletion($canReveal),
            // Pestaña «Resumen»: cada bloque se arma solo si la persona tiene el permiso correspondiente.
            'overview' => [
                'next_invoice' => $canFinance ? $this->nextInvoice($client) : null,
                'tasks' => $canAssets ? $this->openTasks($client) : null,
                'grids' => $canAssets ? $this->recentGrids($client) : null,
            ],
            // Indicadores del resumen (solo con permiso de finanzas).
            'summary' => $canFinance ? $this->financeSummary($client) : null,
            'serviceOptions' => $canFinance ? [
                // Servicios del catálogo para elegir al contratar uno (precio y frecuencia sugeridos, editables).
                'catalog' => CatalogService::where('is_active', true)->orderBy('name')->get()->map(fn (CatalogService $c) => [
                    'id' => $c->id,
                    'name' => $c->name,
                    'description' => $c->description,
                    'amount' => Money::toDecimal($c->price),
                    'amount_label' => Money::format($c->price, $c->currency),
                    'currency' => $c->currency->value,
                    'frequency' => $c->frequency->value,
                ])->values(),
                'canSaveToCatalog' => $user->can('create', CatalogService::class),
                'frequencies' => Frequency::options(),
                'billingTimings' => BillingTiming::options(),
                'splitRules' => SplitRule::options(),
                'currencies' => Currency::options(),
                'statuses' => ClientService::STATUSES,
            ] : null,
            'can' => [
                'viewFinance' => $canFinance,
                'manageServices' => $user->can('manageServices', $client),
                'update' => $user->can('update', $client),
                'delete' => $user->can('delete', $client),
                'assign' => $user->can('assign', $client),
                'revealVault' => $canReveal,
                'manageVault' => $user->can('manageVault', $client),
            ],
            // Candidatos a asignar (solo se envían a quien puede asignar).
            'assignable' => $user->can('assign', $client) || $user->can('manageServices', $client)
                ? User::role(['empleado', 'dueno'])->where('is_active', true)->orderBy('name')
                    ->get(['id', 'name', 'job_title'])
                : [],
        ]);
    }

    /** @return array<string, mixed>|null */
    private function nextInvoice(Client $client): ?array
    {
        $i = $client->invoices()->pending()->orderBy('due_date')->orderBy('id')->first();

        return $i === null ? null : [
            'number' => $i->number,
            'description' => $i->description,
            'amount_label' => Money::format($i->amount, $i->currency),
            'due_date' => $i->due_date->toDateString(),
            'status' => $i->effectiveStatus()->value,
        ];
    }

    /**
     * Tarjetas sin terminar del tablero (no lo crea si todavía no existe).
     *
     * @return array{total: int, items: mixed}
     */
    private function openTasks(Client $client): array
    {
        $open = KanbanCard::query()
            ->whereHas('board', fn ($q) => $q->where('client_id', $client->id))
            ->whereNull('completed_at');

        return [
            'total' => (clone $open)->count(),
            'items' => $open->with(['column:id,name', 'assignees:id,name'])
                ->orderByRaw('due_date asc nulls last')->orderBy('id')->limit(5)->get()
                ->map(fn (KanbanCard $c) => [
                    'id' => $c->id,
                    'title' => $c->title,
                    'column' => $c->column->name,
                    'due_date' => $c->due_date?->toDateString(),
                    'overdue' => $c->isOverdue(),
                    'assignees' => $c->assignees->pluck('name')->values(),
                ])->values(),
        ];
    }

    private function recentGrids(Client $client): Collection
    {
        return $client->contentGrids()->orderByDesc('month')->limit(4)->get()
            ->map(fn (ContentGrid $g) => [
                'id' => $g->id,
                'title' => $g->title,
                'month_label' => $g->monthLabel(),
                'status' => $g->status->value,
            ])->values();
    }

    /** @return array{services_active: int, monthly: list<string>, pending: list<string>, overdue_count: int} */
    private function financeSummary(Client $client): array
    {
        $services = $client->services()->where('status', 'activo')->get();
        $pending = $client->invoices()->pending()->get();
        $sum = fn ($rows) => $rows->groupBy(fn ($r) => $r->currency->value)
            ->map(fn ($g, $code) => Money::format((int) $g->sum('amount'), $code))->values()->all();

        return [
            'services_active' => $services->count(),
            'monthly' => $sum($services->filter(fn (ClientService $s) => $s->frequency->value === 'mensual')),
            'pending' => $sum($pending),
            'overdue_count' => $pending->filter(fn ($i) => $i->isOverdue())->count(),
        ];
    }

    private function splitLabel(ClientService $s): string
    {
        if ($s->assigned_user_id === null) {
            return 'Sin empleado asignado';
        }

        return match ($s->split_rule) {
            SplitRule::Porcentaje => rtrim(rtrim(number_format((float) $s->split_percent, 2, ',', '.'), '0'), ',').' % para el empleado',
            SplitRule::MontoFijo => Money::format((int) $s->split_amount, $s->currency).' fijos para el empleado',
            SplitRule::Agencia100 => '100 % agencia',
        };
    }

    public function edit(Client $client): Response
    {
        Gate::authorize('update', $client);

        return Inertia::render('Clients/Form', [
            'client' => $client->only([
                'id', 'business_name', 'trade_name', 'tax_id', 'contact_name', 'email', 'phone', 'whatsapp',
                'website', 'address', 'city', 'notes', 'is_active',
            ]) + ['tax_condition' => $client->tax_condition?->value],
            'taxConditions' => TaxCondition::options(),
        ]);
    }

    public function update(ClientRequest $request, Client $client): RedirectResponse
    {
        Gate::authorize('update', $client);

        $client->fill($request->validated());

        $client->save();
        activity('clients')->performedOn($client)->causedBy($request->user())->log('Cliente actualizado');

        return redirect()->route('clients.show', $client)->with('success', 'Cliente actualizado.');
    }

    public function destroy(Request $request, Client $client): RedirectResponse
    {
        Gate::authorize('delete', $client);

        $client->delete();
        activity('clients')->performedOn($client)->causedBy($request->user())->log('Cliente eliminado');

        return redirect()->route('clients.index')->with('success', 'Cliente eliminado.');
    }
}
