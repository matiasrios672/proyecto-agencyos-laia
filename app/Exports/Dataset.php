<?php

namespace App\Exports;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Un conjunto de datos exportable (clientes, leads, cobros…). Define qué columnas hay, cuáles puede pedir cada persona
 * (por permiso) y de dónde salen las filas respetando lo que esa persona ya puede ver en pantalla.
 *
 * Regla de oro: las columnas sensibles se declaran con `can` y NUNCA hay columnas de secretos (bóveda, contraseñas,
 * datos bancarios, presencia). Lo que no esté en `columns()` no se puede exportar aunque se pida a mano.
 */
abstract class Dataset
{
    /** Identificador en la URL. */
    abstract public function key(): string;

    abstract public function label(): string;

    /** Permiso para exportar este conjunto. */
    abstract public function permission(): string;

    /**
     * Columnas disponibles: clave => [label, group, value(fn Model => scalar|null), default?, can?].
     * Los valores pueden ser string, int, float, bool, Carbon o null.
     *
     * @return array<string, array{label: string, group: string, value: \Closure, default?: bool, can?: string, money?: bool}>
     */
    abstract protected function definitions(): array;

    /** Filas que `$user` puede ver, con los filtros que ya usa la pantalla. */
    abstract public function query(User $user, array $filters): Builder;

    /** Reglas de validación de los filtros que acepta (los mismos de la pantalla). @return array<string, mixed> */
    public function filterRules(): array
    {
        return [];
    }

    /** Relaciones a cargar de antemano para no consultar fila por fila. @return list<string> */
    public function with(): array
    {
        return [];
    }

    public function allows(User $user): bool
    {
        return $user->can($this->permission());
    }

    /** Columnas que `$user` puede pedir. @return array<string, array<string, mixed>> */
    public function columnsFor(User $user): array
    {
        return array_filter($this->definitions(), fn (array $c) => ! isset($c['can']) || $user->can($c['can']));
    }

    /** @return list<array{key: string, label: string, group: string, default: bool}> para el selector del navegador */
    public function catalogFor(User $user): array
    {
        $out = [];
        foreach ($this->columnsFor($user) as $key => $c) {
            $out[] = ['key' => $key, 'label' => $c['label'], 'group' => $c['group'], 'default' => $c['default'] ?? false];
        }

        return $out;
    }

    /** Fila de valores en el orden de `$keys` (que ya deben estar validadas contra columnsFor). */
    public function row(Model $model, array $keys, User $user): array
    {
        $defs = $this->columnsFor($user);

        return array_map(fn (string $k) => ($defs[$k]['value'])($model), $keys);
    }

    /** ¿Es una columna de importe? (para alinear y dar formato en el PDF) */
    public function isMoney(string $key): bool
    {
        return (bool) ($this->definitions()[$key]['money'] ?? false);
    }
}
