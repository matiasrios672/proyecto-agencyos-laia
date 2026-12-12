<?php

namespace App\Exports;

use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Models\User;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;

/** Cobros. Se exportan con los mismos filtros de la pantalla «Cobros». */
class InvoicesDataset extends Dataset
{
    public function key(): string
    {
        return 'cobros';
    }

    public function label(): string
    {
        return 'Cobros';
    }

    public function permission(): string
    {
        return 'finance.export';
    }

    public function allows(User $user): bool
    {
        return $user->can('finance.export') && $user->can('finance.view');
    }

    public function filterRules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:'.implode(',', array_column(InvoiceStatus::cases(), 'value'))],
            'client' => ['nullable', 'integer'],
        ];
    }

    public function with(): array
    {
        return ['client:id,business_name,trade_name'];
    }

    public function query(User $user, array $filters): Builder
    {
        return Invoice::query()
            ->when($filters['q'] ?? null, function (Builder $query, string $q) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%';
                $query->where(fn (Builder $w) => $w->where('number', 'ilike', $like)->orWhere('description', 'ilike', $like)
                    ->orWhereHas('client', fn (Builder $c) => $c->where('business_name', 'ilike', $like)->orWhere('trade_name', 'ilike', $like)));
            })
            ->when($filters['client'] ?? null, fn (Builder $q, $id) => $q->where('client_id', $id))
            ->when($filters['status'] ?? null, fn (Builder $q, string $s) => match ($s) {
                'vencida' => $q->overdue(),
                'pendiente' => $q->pending()->whereDate('due_date', '>=', today()),
                default => $q->where('status', $s),
            })
            ->orderByDesc('due_date')->orderByDesc('id');
    }

    protected function definitions(): array
    {
        return [
            'number' => ['label' => 'Número', 'group' => 'Cobro', 'default' => true, 'value' => fn (Invoice $i) => $i->number],
            'client' => ['label' => 'Cliente', 'group' => 'Cobro', 'default' => true, 'value' => fn (Invoice $i) => $i->client?->displayName()],
            'description' => ['label' => 'Concepto', 'group' => 'Cobro', 'default' => true, 'value' => fn (Invoice $i) => $i->description],
            'amount' => ['label' => 'Importe', 'group' => 'Cobro', 'default' => true, 'money' => true, 'value' => fn (Invoice $i) => (float) Money::toDecimal($i->amount)],
            'currency' => ['label' => 'Moneda', 'group' => 'Cobro', 'default' => true, 'value' => fn (Invoice $i) => $i->currency->value],
            'period' => ['label' => 'Período', 'group' => 'Cobro', 'value' => fn (Invoice $i) => $i->period],
            'issue_date' => ['label' => 'Emisión', 'group' => 'Fechas', 'value' => fn (Invoice $i) => $i->issue_date],
            'due_date' => ['label' => 'Vencimiento', 'group' => 'Fechas', 'default' => true, 'value' => fn (Invoice $i) => $i->due_date],
            'status' => ['label' => 'Estado', 'group' => 'Pago', 'default' => true, 'value' => fn (Invoice $i) => $i->effectiveStatus()->label()],
            'paid_at' => ['label' => 'Fecha de pago', 'group' => 'Pago', 'value' => fn (Invoice $i) => $i->paid_at],
            'payment_method' => ['label' => 'Medio de pago', 'group' => 'Pago', 'value' => fn (Invoice $i) => $i->payment_method?->label()],
            'payment_reference' => ['label' => 'Referencia de pago', 'group' => 'Pago', 'value' => fn (Invoice $i) => $i->payment_reference],
        ];
    }
}
