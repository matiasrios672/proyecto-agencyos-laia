<?php

namespace App\Models;

use App\Casts\VaultEncrypted;
use App\Enums\VaultCategory;
use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VaultItem extends Model
{
    use Audited;

    protected $fillable = ['client_id', 'category', 'label', 'url', 'username', 'secret', 'notes', 'created_by'];

    /** Nunca se serializan: solo salen por el endpoint de revelado, que deja registro de auditoría. */
    protected $hidden = ['secret', 'notes'];

    protected function casts(): array
    {
        return [
            'category' => VaultCategory::class,
            // Cifrado con VAULT_KEY (o APP_KEY si todavía no hay); ver App\Support\VaultKey.
            'secret' => VaultEncrypted::class,
            'notes' => VaultEncrypted::class,
        ];
    }

    /** Cuentas de Laia (sin cliente): redes, hosting, banco… */
    public function scopeInternal($query)
    {
        return $query->whereNull('client_id');
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
