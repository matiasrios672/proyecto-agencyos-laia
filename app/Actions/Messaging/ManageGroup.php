<?php

namespace App\Actions\Messaging;

use App\Events\ConversationChanged;
use App\Models\Conversation;
use App\Models\User;
use App\Support\Messaging\Attachments;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Grupos. Reglas:
 *  - quien lo crea lo administra (cambiar nombre, agregar y sacar); cualquiera puede salir;
 *  - si quien administra sale, pasa al miembro más antiguo; si sale el último, el grupo y sus archivos se borran;
 *  - quien entra ve el historial (igual que en los hilos de clientes) y arranca sin pendientes de leer.
 */
class ManageGroup
{
    public function __construct(private readonly Attachments $attachments) {}

    /** @param  list<int>  $userIds */
    public function create(User $creator, string $name, array $userIds): Conversation
    {
        $members = $this->eligible($userIds, except: $creator->id);
        $this->assertSize(count($members) + 1);

        $group = DB::transaction(function () use ($creator, $name, $members) {
            // last_message_at: así un grupo recién creado aparece arriba en la bandeja de todos.
            $group = Conversation::create(['type' => Conversation::GROUP, 'name' => $this->cleanName($name), 'owner_id' => $creator->id, 'last_message_at' => now()]);
            // De a uno: el orden de las filas define quién hereda la administración.
            foreach ([$creator->id, ...$members] as $id) {
                $group->participants()->attach($id);
            }

            return $group;
        });

        $this->changed($group, [$creator->id, ...$members]);

        return $group;
    }

    public function rename(Conversation $group, string $name): void
    {
        $group->update(['name' => $this->cleanName($name)]);
        $this->changed($group, $group->participants()->pluck('users.id')->all());
    }

    /** @param  list<int>  $userIds */
    public function add(Conversation $group, array $userIds): void
    {
        DB::transaction(function () use ($group, $userIds) {
            $this->lock($group);
            $current = $group->participants()->pluck('users.id')->all();
            $new = array_values(array_diff($this->eligible($userIds), $current));
            $this->assertSize(count($current) + count($new));
            $lastId = (int) $group->messages()->withTrashed()->max('id') ?: null;
            foreach ($new as $id) {
                $group->participants()->attach($id, ['last_read_message_id' => $lastId]);
            }
        });

        $this->changed($group, $group->participants()->pluck('users.id')->all());
    }

    /** Sacar a alguien o salir. */
    public function remove(Conversation $group, int $userId): void
    {
        $paths = [];
        $remaining = DB::transaction(function () use ($group, $userId, &$paths) {
            $this->lock($group);
            $group->participants()->detach($userId);
            $remaining = $group->participants()->orderBy('conversation_user.id')->pluck('users.id')->all();

            if ($remaining === []) {
                $paths = DB::table('message_attachments')->join('messages', 'messages.id', '=', 'message_attachments.message_id')
                    ->where('messages.conversation_id', $group->id)->pluck('message_attachments.path')->all();
                $group->delete();

                return [];
            }

            $group->owner_id = $group->owner_id === $userId ? $group->adminId() : $group->owner_id;
            $group->channel_version++;
            $group->save();

            return $remaining;
        });

        $this->attachments->delete($paths);
        $this->changed($group, [...$remaining, $userId]);
    }

    private function lock(Conversation $group): void
    {
        $fresh = Conversation::query()->lockForUpdate()->findOrFail($group->id);
        $group->setRawAttributes($fresh->getAttributes(), true);
    }

    private function cleanName(string $name): string
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', (string) preg_replace('/\p{C}+/u', ' ', $name)));
        if ($name === '') {
            throw ValidationException::withMessages(['name' => 'Ponele un nombre al grupo.']);
        }

        return mb_substr($name, 0, 80);
    }

    /**
     * Solo entran compañeros activos con permiso de mensajería (por permiso, no por rol).
     *
     * @param  list<int>  $ids
     * @return list<int>
     */
    private function eligible(array $ids, ?int $except = null): array
    {
        $ids = array_values(array_diff(array_unique(array_map('intval', $ids)), [$except]));
        $ok = User::where('is_active', true)->whereIn('id', $ids)->orderBy('name')->get()->filter(fn (User $u) => $u->can('messages.use'));

        if ($ids === [] || $ok->count() !== count($ids)) {
            throw ValidationException::withMessages(['user_ids' => 'Elegí compañeros activos del equipo.']);
        }

        return $ok->pluck('id')->values()->all();
    }

    private function assertSize(int $total): void
    {
        if ($total > Conversation::MAX_MEMBERS) {
            throw ValidationException::withMessages(['user_ids' => 'Un grupo puede tener hasta '.Conversation::MAX_MEMBERS.' personas.']);
        }
    }

    /** @param  list<int>  $userIds */
    private function changed(Conversation $group, array $userIds): void
    {
        foreach (array_unique($userIds) as $id) {
            event(new ConversationChanged($id, $group->id));
        }
    }
}
