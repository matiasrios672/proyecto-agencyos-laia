<?php

namespace App\Models;

use App\Models\Concerns\Audited;
// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Notifications\ResetPasswordLink;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use Audited, HasFactory, HasRoles, Notifiable, SoftDeletes;

    protected $fillable = [
        'name',
        'email',
        'password',
        'job_title',
        'is_active',
        'invited_at',
    ];

    public function passkeys(): HasMany
    {
        return $this->hasMany(Passkey::class);
    }

    public function pushSubscriptions(): HasMany
    {
        return $this->hasMany(PushSubscription::class);
    }

    /** Tarjetas de tableros en las que la persona es responsable. */
    public function assignedCards(): BelongsToMany
    {
        return $this->belongsToMany(KanbanCard::class, 'kanban_card_user', 'user_id', 'kanban_card_id');
    }

    public function clients(): BelongsToMany
    {
        return $this->belongsToMany(Client::class)->withTimestamps();
    }

    /** Estado de la cuenta: baja, pendiente de configurar contraseña o activa. */
    public function accountState(): string
    {
        return match (true) {
            ! $this->is_active => 'inactive',
            $this->password === null => 'pending',
            default => 'active',
        };
    }

    public function roleName(): ?string
    {
        return $this->roles->first()?->name;
    }

    public function isSysadmin(): bool
    {
        return $this->hasRole('sysadmin');
    }

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    /** Presencia en línea: cambia cada ~30 s y no es un dato que auditar. */
    protected function auditExcept(): array
    {
        return ['digest_sent_on', 'digest_team_sent_on', 'last_seen_at', 'last_active_at', 'geo_enabled', 'geo_lat', 'geo_lng', 'geo_timezone', 'geo_at'];
    }

    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'two_factor_last_step',
    ];

    /** Dirección gestiona empleados; solo el sysadmin gestiona a otros dueños, y a nadie se lo gestiona a sí mismo desde Equipo. */
    public function manageableBy(User $actor): bool
    {
        if ($this->isSysadmin()) {
            return $actor->isSysadmin() && ! $actor->is($this);
        }
        if ($this->hasRole('dueno')) {
            return $actor->isSysadmin();
        }

        // Nadie gestiona (ni cambia la contraseña) a quien tiene más acceso que él: sería una forma de tomar su cuenta.
        return $actor->isSysadmin()
            || $this->getAllPermissions()->pluck('name')->diff($actor->getAllPermissions()->pluck('name'))->isEmpty();
    }

    public function hasTwoFactorEnabled(): bool
    {
        return $this->two_factor_secret !== null && $this->two_factor_confirmed_at !== null;
    }

    /** Alta de 2FA empezada pero sin confirmar con un primer código. */
    public function hasPendingTwoFactor(): bool
    {
        return $this->two_factor_secret !== null && $this->two_factor_confirmed_at === null;
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ResetPasswordLink($token));
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'invited_at' => 'datetime',
            'digest_sent_on' => 'date',
            'digest_team_sent_on' => 'date',
            'last_seen_at' => 'datetime',
            'last_active_at' => 'datetime',
            'geo_at' => 'datetime',
            'geo_enabled' => 'boolean',
            'is_active' => 'boolean',
            'password' => 'hashed',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
            'notification_prefs' => 'array',
        ];
    }
}
