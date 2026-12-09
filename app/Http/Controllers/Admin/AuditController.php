<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Activitylog\Models\Activity;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Auditoría completa: todo lo que se hace en el sistema, quién, cuándo y desde dónde. */
class AuditController extends Controller
{
    private const SUBJECTS = Audit::SUBJECTS;

    private const LOGS = [
        'http' => 'Acciones (pedidos)', 'data' => 'Cambios en datos', 'security' => 'Seguridad e ingresos', 'clients' => 'Clientes', 'employees' => 'Equipo',
        'users' => 'Usuarios', 'invoices' => 'Facturas', 'quotes' => 'Presupuestos', 'leads' => 'Leads', 'vault' => 'Credenciales',
    ];

    public function index(Request $request): Response
    {
        $filters = $this->filters($request);
        $page = $this->query($filters)->with(['causer:id,name', 'subject'])->paginate(40)->withQueryString();

        return Inertia::render('Admin/Audit', [
            'entries' => $page->through(fn (Activity $a) => $this->present($a)),
            'filters' => $filters,
            'users' => User::withTrashed()->orderBy('name')->get(['id', 'name']),
            'logs' => Activity::query()->distinct()->orderBy('log_name')->pluck('log_name')->filter()->values()
                ->map(fn ($l) => ['value' => $l, 'label' => self::LOGS[$l] ?? ucfirst($l)]),
            'subjects' => collect(self::SUBJECTS)->map(fn ($label, $k) => ['value' => $k, 'label' => $label])->values(),
            'stats' => [
                'today' => Activity::where('created_at', '>=', now()->startOfDay())->count(),
                'people' => Activity::where('created_at', '>=', now()->subDay())->whereNotNull('causer_id')->distinct()->count('causer_id'),
                'failed_logins' => Activity::where('event', 'login_failed')->where('created_at', '>=', now()->subDay())->count(),
                'total' => Activity::count(),
            ],
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $query = $this->query($this->filters($request))->with(['causer:id,name', 'subject'])->limit(20000);

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM para que Excel respete los acentos
            fputcsv($out, ['Fecha', 'Persona', 'Tipo', 'Evento', 'Descripción', 'Sobre', 'Detalle']);
            foreach ($query->cursor() as $a) {
                $row = $this->present($a);
                fputcsv($out, [
                    $row['at'], $row['causer']['name'] ?? 'Sistema', $row['log'], $row['event'], $row['description'],
                    $row['subject'] ? $row['subject']['label'].' #'.$row['subject']['id'] : '',
                    json_encode($row['properties'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ]);
            }
            fclose($out);
        }, 'auditoria-'.now()->format('Y-m-d-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store, private']);
    }

    /** @return array<string, mixed> */
    private function filters(Request $request): array
    {
        $v = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'user' => ['nullable', 'string', 'max:20'],
            'log' => ['nullable', 'string', 'max:40'],
            'event' => ['nullable', 'string', 'max:40'],
            'subject' => ['nullable', 'string', 'max:40'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        return array_map(fn ($x) => $x ?? '', array_merge(
            ['q' => null, 'user' => null, 'log' => null, 'event' => null, 'subject' => null, 'from' => null, 'to' => null],
            $v,
        ));
    }

    private function query(array $f): Builder
    {
        $q = Activity::query()->latest('created_at')->latest('id');

        if ($f['q'] !== '') {
            $like = '%'.mb_strtolower(addcslashes($f['q'], '%_\\')).'%';
            $q->where(fn (Builder $w) => $w->whereRaw('lower(description) like ?', [$like])
                ->orWhereRaw('lower(cast(properties as text)) like ?', [$like]));
        }
        if ($f['user'] === 'system') {
            $q->whereNull('causer_id');
        } elseif ($f['user'] !== '') {
            $q->where('causer_id', (int) $f['user']);
        }
        if ($f['log'] !== '') {
            $q->where('log_name', $f['log']);
        }
        if ($f['event'] !== '') {
            $q->where('event', $f['event']);
        }
        if ($f['subject'] !== '' && isset(self::SUBJECTS[$f['subject']])) {
            $q->where('subject_type', 'like', '%\\'.$f['subject']);
        }
        if ($f['from'] !== '') {
            $q->where('created_at', '>=', Carbon::parse($f['from'])->startOfDay());
        }
        if ($f['to'] !== '') {
            $q->where('created_at', '<=', Carbon::parse($f['to'])->endOfDay());
        }

        return $q;
    }

    /** @return array<string, mixed> */
    private function present(Activity $a): array
    {
        $type = $a->subject_type ? class_basename($a->subject_type) : null;
        $subject = $type ? [
            'type' => $type,
            'label' => self::SUBJECTS[$type] ?? $type,
            'id' => $a->subject_id,
            'name' => $a->subject?->name ?? $a->subject?->title ?? $a->subject?->number ?? $a->subject?->label ?? null,
            'url' => $type === 'Client' ? "/clientes/{$a->subject_id}" : null,
        ] : null;

        return [
            'id' => $a->id,
            'at' => $a->created_at?->timezone('America/Argentina/Buenos_Aires')->format('Y-m-d H:i:s'),
            'log' => $a->log_name,
            'event' => $a->event,
            'description' => $a->description,
            'causer' => $a->causer ? ['id' => $a->causer->id, 'name' => $a->causer->name] : null,
            'subject' => $subject,
            'properties' => $a->properties?->toArray() ?? [],
        ];
    }
}
