<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;

class Conversation extends Model
{
    public const DIRECT = 'direct';

    public const THREAD = 'thread';

    public const GROUP = 'group';

    public const MAX_MEMBERS = 50;

    /** Sujetos permitidos para los hilos contextuales (lista blanca: nunca una clase arbitraria del request). */
    public const SUBJECTS = ['client' => Client::class];

    protected $fillable = ['type', 'subject_type', 'subject_id', 'direct_key', 'last_message_at', 'name', 'owner_id', 'channel_version'];

    protected function casts(): array
    {
        return ['last_message_at' => 'datetime', 'owner_id' => 'integer', 'channel_version' => 'integer'];
    }

    public function participants(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot(['last_read_at', 'last_read_message_id'])->withTimestamps();
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public function latestMessage(): HasOne
    {
        return $this->hasOne(Message::class)->latestOfMany();
    }

    public function isDirect(): bool
    {
        return $this->type === self::DIRECT;
    }

    public function isThread(): bool
    {
        return $this->type === self::THREAD;
    }

    public function isGroup(): bool
    {
        return $this->type === self::GROUP;
    }

    /** Canal privado de tiempo real (cambia de nombre cuando alguien sale del grupo). */
    public function channelName(): string
    {
        return "conversations.{$this->id}".($this->channel_version ? ".v{$this->channel_version}" : '');
    }

    /**
     * Quién administra el grupo: quien lo creó (o a quien se le pasó). Si esa persona ya no puede usarlo
     * (baja, sin permiso o fuera del grupo), lo administra el miembro más antiguo.
     */
    public function adminId(): ?int
    {
        if (! $this->isGroup()) {
            return null;
        }
        $members = $this->members();

        return $members->contains('id', $this->owner_id) ? $this->owner_id : $members->first()?->id;
    }

    /** @return Collection<int, User> miembros activos con permiso, del más antiguo al más nuevo. */
    public function members(): Collection
    {
        return $this->participants()->where('is_active', true)->orderBy('conversation_user.id')->get()
            ->filter(fn (User $u) => $u->can('messages.use'))->values();
    }

    /**
     * «Ver como» es para mirar el sistema, no la correspondencia de otra persona: los chats directos y los grupos
     * quedan cerrados mientras dura.
     */
    public static function privateHidden(): bool
    {
        return (bool) request()->attributes->get('view_as');
    }

    /** El cliente del hilo (null si no es un hilo, si el tipo no está permitido o si el cliente fue eliminado). */
    public function subject(): ?Model
    {
        $class = self::SUBJECTS[$this->subject_type] ?? null;

        return $this->isThread() && $class ? $class::find($this->subject_id) : null;
    }

    /**
     * Quién puede leer y escribir:
     *  - chat directo: solo sus dos participantes (ni siquiera el sysadmin: son mensajes privados);
     *  - grupo: solo sus miembros actuales (tampoco el sysadmin). Quien entra ve el historial completo;
     *    quien sale o es sacado pierde el acceso a todo;
     *  - hilo de cliente: quien tenga acceso a ese cliente (equipo asignado, Dirección y sysadmin).
     */
    public function isAccessibleBy(User $user): bool
    {
        if (! $user->is_active || ! $user->can('messages.use')) {
            return false;
        }

        if ($this->isDirect() || $this->isGroup()) {
            return ! self::privateHidden() && $this->participants()->whereKey($user->id)->exists();
        }

        if (! $this->isThread()) {
            return false;
        }

        $subject = $this->subject();

        return $subject instanceof Client && $user->can('view', $subject);
    }

    /** @return Collection<int, User> personas activas con acceso a la conversación (candidatos a mención y destinatarios). */
    public function eligibleUsers(): Collection
    {
        if ($this->isDirect()) {
            return $this->participants()->where('is_active', true)->get();
        }

        if ($this->isGroup()) {
            return $this->members();
        }

        return User::query()->where('is_active', true)->get()->filter(fn (User $u) => $this->isAccessibleBy($u))->values();
    }
}
