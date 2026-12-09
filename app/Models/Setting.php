<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    use Audited;

    protected $fillable = ['group', 'key', 'value', 'is_secret'];

    /** Los valores secretos (claves, tokens) nunca pasan a la auditoría. */
    protected function auditExcept(): array
    {
        return $this->is_secret ? ['value'] : [];
    }

    protected function casts(): array
    {
        return ['is_secret' => 'boolean'];
    }
}
