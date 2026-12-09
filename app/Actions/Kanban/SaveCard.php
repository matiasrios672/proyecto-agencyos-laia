<?php

namespace App\Actions\Kanban;

use App\Models\Client;
use App\Models\KanbanBoard;
use App\Models\KanbanCard;
use App\Models\KanbanColumn;
use App\Models\User;
use App\Notifications\CardAssigned;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Alta y edición de tarjetas. Los responsables (uno o varios) deben ser gente activa del equipo asignado al cliente. */
class SaveCard
{
    /** @param  array{title: string, description?: ?string, assigned_user_ids?: ?array<int, int>, due_date?: ?string, priority: string, column_id?: ?int}  $data */
    public function create(KanbanBoard $board, User $actor, array $data): KanbanCard
    {
        $ids = $this->ids($data);

        $card = DB::transaction(function () use ($board, $actor, $data, $ids) {
            // Mismo bloqueo que MoveCard: el alta al final de la columna no choca con un movimiento simultáneo.
            $cards = KanbanCard::where('board_id', $board->id)->orderBy('id')->lockForUpdate()->get();

            $column = $this->column($board, $data['column_id'] ?? null);
            $this->assertAssignable($board->client, $ids);

            $card = KanbanCard::create([
                'board_id' => $board->id,
                'column_id' => $column->id,
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'due_date' => $data['due_date'] ?? null,
                'priority' => $data['priority'],
                'position' => $cards->where('column_id', $column->id)->count(),
                'created_by' => $actor->id,
                'completed_at' => $column->key === MoveCard::DONE_COLUMN_KEY ? now() : null,
            ]);
            $card->assignees()->sync($ids);

            activity('kanban')->performedOn($card)->causedBy($actor)
                ->withProperties(['client_id' => $board->client_id, 'column' => $column->name])
                ->log('Tarjeta creada');

            return $card;
        });

        $this->notify($card, $actor, $ids);

        return $card;
    }

    /** @param  array{title: string, description?: ?string, assigned_user_ids?: ?array<int, int>, due_date?: ?string, priority: string}  $data */
    public function update(KanbanCard $card, User $actor, array $data): KanbanCard
    {
        $ids = $this->ids($data);
        $previous = $card->assignees()->pluck('users.id')->map(fn ($id) => (int) $id)->all();
        $added = array_values(array_diff($ids, $previous));

        DB::transaction(function () use ($card, $actor, $data, $ids, $added) {
            // Solo se revalida a quienes se suman (alguien dado de baja que ya estaba no bloquea editar el resto de la tarjeta).
            $this->assertAssignable($card->board->client, $added);

            $card->update([
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'due_date' => $data['due_date'] ?? null,
                'priority' => $data['priority'],
            ]);
            $card->assignees()->sync($ids);

            activity('kanban')->performedOn($card)->causedBy($actor)
                ->withProperties(['client_id' => $card->board->client_id, 'assignees' => User::whereIn('id', $ids)->pluck('name')->all()])
                ->log('Tarjeta editada');
        });

        $this->notify($card, $actor, $added);

        return $card;
    }

    /** @return array<int, int> ids únicos y sin vacíos */
    private function ids(array $data): array
    {
        return array_values(array_unique(array_map('intval', array_filter($data['assigned_user_ids'] ?? []))));
    }

    private function column(KanbanBoard $board, ?int $columnId): KanbanColumn
    {
        $column = $columnId === null
            ? $board->columns()->first()
            : $board->columns()->whereKey($columnId)->first();

        if ($column === null) {
            throw ValidationException::withMessages(['column_id' => 'La columna no pertenece a este tablero.']);
        }

        return $column;
    }

    /** @param  array<int, int>  $userIds */
    private function assertAssignable(Client $client, array $userIds): void
    {
        if ($userIds === []) {
            return;
        }

        $valid = $client->users()->where('users.is_active', true)->whereIn('users.id', $userIds)->count();

        if ($valid !== count(array_unique($userIds))) {
            throw ValidationException::withMessages(['assigned_user_ids' => 'Elegí solo gente activa del equipo asignado a este cliente.']);
        }
    }

    /**
     * Aviso a quienes se suman a la tarjeta (nunca a uno mismo).
     *
     * @param  array<int, int>  $newIds
     */
    private function notify(KanbanCard $card, User $actor, array $newIds): void
    {
        foreach (User::whereIn('id', $newIds)->where('id', '!=', $actor->id)->get() as $user) {
            $user->notify(new CardAssigned($card, $card->board->client, $actor->name));
        }
    }
}
