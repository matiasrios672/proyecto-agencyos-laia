<?php

namespace App\Models;

use App\Enums\LeadStatus;
use App\Models\Concerns\Audited;
use App\Support\Phone;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\URL;

/** Posible cliente: se carga a mano o por CSV y se lo contacta por email o WhatsApp. */
class Lead extends Model
{
    use Audited, SoftDeletes;

    protected $fillable = ['name', 'industry', 'location', 'source', 'email', 'phone', 'status', 'notes', 'created_by', 'follow_up_at', 'follow_up_note', 'follow_up_user_id', 'converted_client_id'];

    protected $attributes = ['status' => 'nuevo'];

    protected function casts(): array
    {
        return [
            'status' => LeadStatus::class,
            'last_contacted_at' => 'datetime',
            'unsubscribed_at' => 'datetime',
            'follow_up_at' => 'date',
            'follow_up_notified_on' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Lead $lead) {
            $lead->name = self::clean($lead->name) ?? '';
            $lead->industry = self::clean($lead->industry);
            $lead->location = self::clean($lead->location);
            $lead->email = $lead->email ? mb_strtolower(trim($lead->email)) : null;
            $lead->whatsapp = Phone::whatsapp($lead->phone);
        });
    }

    /**
     * Nombre y rubro terminan dentro de correos y suelen venir de listas ajenas: se quitan los signos con los
     * que se podría colar un enlace o un botón.
     */
    public static function clean(?string $value): ?string
    {
        $value = trim((string) preg_replace('/\s+/u', ' ', str_replace(['[', ']', '<', '>', '{', '}', '`', '|'], ' ', (string) $value)));

        return $value !== '' ? $value : null;
    }

    public function followUpUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'follow_up_user_id');
    }

    public function quotes(): HasMany
    {
        return $this->hasMany(Quote::class);
    }

    /** Cliente en el que terminó este lead (al aprobar y convertir su presupuesto). */
    public function convertedClient(): BelongsTo
    {
        return $this->belongsTo(Client::class, 'converted_client_id');
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(LeadContact::class);
    }

    /** Enlace de baja: firmado y sin vencimiento (tiene que funcionar aunque abran el correo meses después). */
    public function unsubscribeUrl(): string
    {
        return URL::signedRoute('leads.unsubscribe', ['lead' => $this->id]);
    }
}
