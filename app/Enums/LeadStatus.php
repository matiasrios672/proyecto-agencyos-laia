<?php

namespace App\Enums;

enum LeadStatus: string
{
    case Nuevo = 'nuevo';
    case Contactado = 'contactado';
    case Reunion = 'reunion';
    case Cliente = 'cliente';
    case Descartado = 'descartado';

    public function label(): string
    {
        return match ($this) {
            self::Nuevo => 'Nuevo',
            self::Contactado => 'Contactado',
            self::Reunion => 'En reunión',
            self::Cliente => 'Ya es cliente',
            self::Descartado => 'Descartado',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $s) => [$s->value => $s->label()])->all();
    }
}
