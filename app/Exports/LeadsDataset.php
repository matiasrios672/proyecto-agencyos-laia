<?php

namespace App\Exports;

use App\Enums\LeadStatus;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class LeadsDataset extends Dataset
{
    public function key(): string
    {
        return 'leads';
    }

    public function label(): string
    {
        return 'Leads';
    }

    public function permission(): string
    {
        return 'leads.export';
    }

    public function filterRules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:'.implode(',', array_column(LeadStatus::cases(), 'value'))],
            'industry' => ['nullable', 'string', 'max:120'],
            'location' => ['nullable', 'string', 'max:120'],
        ];
    }

    public function query(User $user, array $filters): Builder
    {
        $like = '%'.addcslashes(mb_strtolower((string) ($filters['q'] ?? '')), '%_\\').'%';

        return Lead::query()
            ->when(($filters['q'] ?? '') !== '', fn ($query) => $query->where(fn ($w) => $w
                ->whereRaw('lower(name) like ?', [$like])->orWhereRaw('lower(email) like ?', [$like])->orWhere('phone', 'like', $like)->orWhereRaw('lower(location) like ?', [$like])))
            ->when($filters['status'] ?? null, fn ($query, $s) => $query->where('status', $s))
            ->when($filters['industry'] ?? null, fn ($query, $v) => $query->where('industry', $v))
            ->when($filters['location'] ?? null, fn ($query, $v) => $query->where('location', $v))
            ->latest('id');
    }

    protected function definitions(): array
    {
        return [
            'name' => ['label' => 'Nombre', 'group' => 'Datos', 'default' => true, 'value' => fn (Lead $l) => $l->name],
            'industry' => ['label' => 'Rubro', 'group' => 'Datos', 'default' => true, 'value' => fn (Lead $l) => $l->industry],
            'location' => ['label' => 'Lugar', 'group' => 'Datos', 'default' => true, 'value' => fn (Lead $l) => $l->location],
            'email' => ['label' => 'Email', 'group' => 'Contacto', 'default' => true, 'value' => fn (Lead $l) => $l->email],
            'phone' => ['label' => 'Teléfono', 'group' => 'Contacto', 'default' => true, 'value' => fn (Lead $l) => $l->phone],
            'status' => ['label' => 'Estado', 'group' => 'Seguimiento', 'default' => true, 'value' => fn (Lead $l) => $l->status->label()],
            'source' => ['label' => 'Origen', 'group' => 'Seguimiento', 'value' => fn (Lead $l) => $l->source],
            'last_contacted_at' => ['label' => 'Último contacto', 'group' => 'Seguimiento', 'value' => fn (Lead $l) => $l->last_contacted_at],
            'follow_up_at' => ['label' => 'Próximo seguimiento', 'group' => 'Seguimiento', 'value' => fn (Lead $l) => $l->follow_up_at],
            'follow_up_note' => ['label' => 'Nota del seguimiento', 'group' => 'Seguimiento', 'value' => fn (Lead $l) => $l->follow_up_note],
            'unsubscribed' => ['label' => 'Pidió no recibir correos', 'group' => 'Seguimiento', 'value' => fn (Lead $l) => $l->unsubscribed_at !== null],
            'notes' => ['label' => 'Notas', 'group' => 'Seguimiento', 'value' => fn (Lead $l) => $l->notes],
            'created_at' => ['label' => 'Alta', 'group' => 'Seguimiento', 'value' => fn (Lead $l) => $l->created_at],
        ];
    }
}
