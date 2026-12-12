<?php

namespace App\Exports;

use App\Models\Expense;
use App\Models\User;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;

class ExpensesDataset extends Dataset
{
    public function key(): string
    {
        return 'egresos';
    }

    public function label(): string
    {
        return 'Egresos';
    }

    public function permission(): string
    {
        return 'finance.export';
    }

    public function allows(User $user): bool
    {
        return $user->can('finance.export') && $user->can('finance.view');
    }

    public function query(User $user, array $filters): Builder
    {
        return Expense::query()->orderByDesc('is_active')->orderBy('name');
    }

    protected function definitions(): array
    {
        return [
            'name' => ['label' => 'Egreso', 'group' => 'Egreso', 'default' => true, 'value' => fn (Expense $e) => $e->name],
            'category' => ['label' => 'Categoría', 'group' => 'Egreso', 'default' => true, 'value' => fn (Expense $e) => $e->category->label()],
            'amount' => ['label' => 'Importe', 'group' => 'Egreso', 'default' => true, 'money' => true, 'value' => fn (Expense $e) => (float) Money::toDecimal($e->amount)],
            'currency' => ['label' => 'Moneda', 'group' => 'Egreso', 'default' => true, 'value' => fn (Expense $e) => $e->currency->value],
            'frequency' => ['label' => 'Frecuencia', 'group' => 'Egreso', 'default' => true, 'value' => fn (Expense $e) => $e->frequency->label()],
            'monthly' => ['label' => 'Equivalente mensual', 'group' => 'Egreso', 'money' => true, 'value' => fn (Expense $e) => (float) Money::toDecimal($e->monthlyEquivalent())],
            'starts_on' => ['label' => 'Desde', 'group' => 'Fechas', 'value' => fn (Expense $e) => $e->starts_on],
            'ends_on' => ['label' => 'Hasta', 'group' => 'Fechas', 'value' => fn (Expense $e) => $e->ends_on],
            'is_active' => ['label' => 'Vigente', 'group' => 'Fechas', 'default' => true, 'value' => fn (Expense $e) => $e->is_active],
            'notes' => ['label' => 'Notas', 'group' => 'Egreso', 'value' => fn (Expense $e) => $e->notes],
        ];
    }
}
