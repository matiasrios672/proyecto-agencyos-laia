<?php

namespace App\Models;

use App\Enums\AccountStatus;
use App\Enums\TaxCondition;
use App\Models\Concerns\Audited;
use Database\Factories\ClientFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Client extends Model
{
    /** @use HasFactory<ClientFactory> */
    use Audited, HasFactory, SoftDeletes;

    protected $fillable = [
        'business_name', 'trade_name', 'tax_id', 'tax_condition', 'contact_name', 'email', 'phone',
        'whatsapp', 'website', 'address', 'city', 'notes', 'account_status', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'account_status' => AccountStatus::class,
            'tax_condition' => TaxCondition::class,
            'is_active' => 'boolean',
            'brand' => 'array',
            'reminders_paused' => 'boolean',
        ];
    }

    /** La ruta del archivo no aporta nada en la auditoría: el cambio de foto se registra aparte. */
    protected function auditExcept(): array
    {
        return ['photo_path'];
    }

    /** URL (con sesión y permiso) de la foto o logo; cambia cada vez que cambia el archivo. */
    public function photoUrl(): ?string
    {
        return $this->photo_path === null ? null : "/clientes/{$this->id}/foto?v=".substr(basename($this->photo_path), 0, 16);
    }

    /** Porcentaje del perfil completo según los mismos datos que revisa pendingData(). */
    public function profileCompletion(bool $includeVault = true): int
    {
        $total = $includeVault ? 8 : 7;

        return (int) floor(($total - count($this->pendingData($includeVault))) * 100 / $total);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withTimestamps();
    }

    public function links(): HasMany
    {
        return $this->hasMany(ClientLink::class)->orderBy('category')->orderBy('label');
    }

    public function vaultItems(): HasMany
    {
        return $this->hasMany(VaultItem::class);
    }

    public function services(): HasMany
    {
        return $this->hasMany(ClientService::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function contentGrids(): HasMany
    {
        return $this->hasMany(ContentGrid::class);
    }

    public function board(): HasOne
    {
        return $this->hasOne(KanbanBoard::class);
    }

    /** Crea el tablero inicial (Pendientes / Listo / Publicado) si el cliente todavía no tiene uno. */
    public function ensureBoard(): KanbanBoard
    {
        $board = $this->board()->firstOrCreate([], ['name' => 'Tablero de '.$this->displayName()]);

        $position = 0;
        foreach (KanbanBoard::DEFAULT_COLUMNS as $key => $name) {
            $board->columns()->firstOrCreate(['key' => $key], ['name' => $name, 'position' => $position++]);
        }

        return $board;
    }

    /**
     * Datos que faltan para poder trabajar con este cliente. Se calculan solos (no se tildan a mano): al completarse desaparecen.
     * Necesita los conteos `users_count`, `vault_items_count`, `active_services_count` y `unassigned_services_count` (withCount).
     *
     * @return list<array{key: string, label: string, tab: string}>
     */
    public function pendingData(bool $includeVault = true): array
    {
        $items = [];
        $add = function (bool $missing, string $key, string $label, string $tab) use (&$items) {
            if ($missing) {
                $items[] = ['key' => $key, 'label' => $label, 'tab' => $tab];
            }
        };

        $add(blank($this->email), 'email', 'Falta el email de contacto', 'datos');
        $add(blank($this->phone) && blank($this->whatsapp), 'phone', 'Falta un teléfono o WhatsApp', 'datos');
        $add(blank($this->contact_name), 'contact', 'Falta la persona de contacto', 'datos');
        $add(blank($this->tax_id), 'tax_id', 'Falta el CUIT', 'datos');
        $add((int) $this->active_services_count === 0, 'services', 'No tiene servicios activos', 'servicios');
        $add((int) $this->unassigned_services_count > 0, 'service_owner', 'Hay servicios sin responsable asignado', 'servicios');
        $add((int) $this->users_count === 0, 'team', 'No tiene equipo asignado', 'equipo');
        if ($includeVault) {
            $add((int) $this->vault_items_count === 0, 'vault', 'No tiene claves ni accesos cargados', 'boveda');
        }

        return $items;
    }

    /** Conteos que usa pendingData(). */
    public function scopeWithPendingCounts(Builder $query): Builder
    {
        return $query->withCount([
            'users', 'vaultItems',
            'services as active_services_count' => fn ($q) => $q->where('status', 'activo'),
            'services as unassigned_services_count' => fn ($q) => $q->where('status', 'activo')->whereNull('assigned_user_id'),
        ]);
    }

    /** Un empleado solo ve sus clientes asignados; quien tenga clients.view_all (o sea sysadmin) ve todos. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->can('clients.view_all')) {
            return $query;
        }

        return $query->whereHas('users', fn (Builder $q) => $q->whereKey($user->id));
    }

    public function displayName(): string
    {
        return $this->trade_name ?: $this->business_name;
    }
}
