<?php

namespace App\Models\Concerns;

use App\Support\Audit;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Models\Activity;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Auditoría de datos: cada alta, cambio y baja del modelo queda registrada con el valor anterior y el nuevo,
 * quién lo hizo y cuándo. Nunca se guardan los campos ocultos (contraseñas, secretos) y los textos muy largos se recortan.
 */
trait Audited
{
    use LogsActivity;

    /** Campos que jamás se guardan en la auditoría, además de los ocultos del modelo. */
    protected function auditExcept(): array
    {
        return [];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logAll()
            ->logExcept(array_merge($this->getHidden(), $this->auditExcept(), ['updated_at', 'created_at', 'deleted_at', 'remember_token']))
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('data')
            ->setDescriptionForEvent(fn (string $event) => match ($event) {
                'created' => 'Creó',
                'updated' => 'Modificó',
                'deleted' => 'Eliminó',
                'restored' => 'Restauró',
                default => $event,
            }.' '.mb_strtolower(Audit::SUBJECTS[class_basename($this)] ?? class_basename($this)));
    }

    public function tapActivity(Activity $activity, string $eventName): void
    {
        $props = $activity->properties?->toArray() ?? [];
        foreach (['attributes', 'old'] as $bag) {
            foreach ($props[$bag] ?? [] as $k => $v) {
                if (is_string($v) && mb_strlen($v) > 400) {
                    $props[$bag][$k] = mb_substr($v, 0, 400).'… ('.mb_strlen($v).' caracteres)';
                }
            }
        }
        $activity->properties = collect($props);
    }
}
