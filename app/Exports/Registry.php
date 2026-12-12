<?php

namespace App\Exports;

/** Conjuntos exportables. Para sumar uno nuevo: crear su Dataset y agregarlo acá (y su permiso en config/laia.php). */
class Registry
{
    /** @return array<string, Dataset> */
    public static function all(): array
    {
        $datasets = [new ClientsDataset, new LeadsDataset, new InvoicesDataset, new ExpensesDataset, new EmployeesDataset];

        return collect($datasets)->keyBy(fn (Dataset $d) => $d->key())->all();
    }

    public static function find(string $key): ?Dataset
    {
        return self::all()[$key] ?? null;
    }
}
