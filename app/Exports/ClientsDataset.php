<?php

namespace App\Exports;

use App\Enums\AccountStatus;
use App\Models\Client;
use App\Models\User;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;

class ClientsDataset extends Dataset
{
    public function key(): string
    {
        return 'clientes';
    }

    public function label(): string
    {
        return 'Clientes';
    }

    public function permission(): string
    {
        return 'clients.export';
    }

    public function filterRules(): array
    {
        return ['q' => ['nullable', 'string', 'max:100'], 'status' => ['nullable', 'in:'.implode(',', array_column(AccountStatus::cases(), 'value'))]];
    }

    public function with(): array
    {
        return ['users:id,name', 'services' => fn ($q) => $q->where('status', 'activo')];
    }

    public function query(User $user, array $filters): Builder
    {
        return Client::query()->visibleTo($user)
            ->when($filters['q'] ?? null, function ($query, $q) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%';
                $query->where(fn ($w) => $w->where('business_name', 'ilike', $like)->orWhere('trade_name', 'ilike', $like)
                    ->orWhere('tax_id', 'ilike', $like)->orWhere('email', 'ilike', $like));
            })
            ->when($filters['status'] ?? null, fn ($query, $s) => $query->where('account_status', $s))
            ->orderBy('business_name');
    }

    protected function definitions(): array
    {
        // Abono mensual en una moneda; null si no tiene servicios mensuales en ella (la celda queda vacía, no en 0).
        $monthly = function (Client $c, string $currency): ?float {
            $rows = $c->services->filter(fn ($s) => $s->frequency->value === 'mensual' && $s->currency->value === $currency);

            return $rows->isEmpty() ? null : (float) Money::toDecimal((int) $rows->sum('amount'));
        };

        return [
            'business_name' => ['label' => 'Razón social', 'group' => 'Datos', 'default' => true, 'value' => fn (Client $c) => $c->business_name],
            'trade_name' => ['label' => 'Nombre comercial', 'group' => 'Datos', 'default' => true, 'value' => fn (Client $c) => $c->trade_name],
            'tax_id' => ['label' => 'CUIT / CUIL', 'group' => 'Datos', 'value' => fn (Client $c) => $c->tax_id],
            'tax_condition' => ['label' => 'Condición ante AFIP', 'group' => 'Datos', 'value' => fn (Client $c) => $c->tax_condition?->label()],
            'contact_name' => ['label' => 'Persona de contacto', 'group' => 'Contacto', 'default' => true, 'value' => fn (Client $c) => $c->contact_name],
            'email' => ['label' => 'Email', 'group' => 'Contacto', 'default' => true, 'value' => fn (Client $c) => $c->email],
            'phone' => ['label' => 'Teléfono', 'group' => 'Contacto', 'default' => true, 'value' => fn (Client $c) => $c->phone],
            'whatsapp' => ['label' => 'WhatsApp', 'group' => 'Contacto', 'value' => fn (Client $c) => $c->whatsapp],
            'website' => ['label' => 'Sitio web', 'group' => 'Contacto', 'value' => fn (Client $c) => $c->website],
            'address' => ['label' => 'Dirección', 'group' => 'Contacto', 'value' => fn (Client $c) => $c->address],
            'city' => ['label' => 'Ciudad', 'group' => 'Contacto', 'value' => fn (Client $c) => $c->city],
            'account_status' => ['label' => 'Estado de cuenta', 'group' => 'Cuenta', 'default' => true, 'value' => fn (Client $c) => $c->account_status->label()],
            'is_active' => ['label' => 'Activo', 'group' => 'Cuenta', 'value' => fn (Client $c) => $c->is_active],
            'team' => ['label' => 'Equipo asignado', 'group' => 'Cuenta', 'value' => fn (Client $c) => $c->users->pluck('name')->implode(', ')],
            'services' => ['label' => 'Servicios activos', 'group' => 'Cuenta', 'value' => fn (Client $c) => $c->services->pluck('name')->implode(', ')],
            'created_at' => ['label' => 'Alta', 'group' => 'Cuenta', 'value' => fn (Client $c) => $c->created_at],
            'notes' => ['label' => 'Notas', 'group' => 'Cuenta', 'value' => fn (Client $c) => $c->notes],
            // Importes: solo con permiso de finanzas.
            'monthly_ars' => ['label' => 'Abono mensual (ARS)', 'group' => 'Finanzas', 'can' => 'finance.view', 'money' => true, 'value' => fn (Client $c) => $monthly($c, 'ARS')],
            'monthly_usd' => ['label' => 'Abono mensual (USD)', 'group' => 'Finanzas', 'can' => 'finance.view', 'money' => true, 'value' => fn (Client $c) => $monthly($c, 'USD')],
        ];
    }
}
