<?php

namespace App\Http\Controllers\Messaging;

use App\Actions\Messaging\ManageGroup;
use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Models\User;
use App\Support\Messaging\Presenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GroupController extends Controller
{
    public function __construct(private readonly ManageGroup $groups) {}

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:80']] + $this->memberRules(),
            ['name.required' => 'Ponele un nombre al grupo.', 'user_ids.required' => 'Elegí al menos a una persona.']);

        return $this->json($this->groups->create($request->user(), $data['name'], $data['user_ids']), $request->user(), 201);
    }

    public function update(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorizeAdmin($request, $conversation);
        $data = $request->validate(['name' => ['required', 'string', 'max:80']], ['name.required' => 'Ponele un nombre al grupo.']);
        $this->groups->rename($conversation, $data['name']);

        return $this->json($conversation, $request->user());
    }

    public function addMembers(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorizeAdmin($request, $conversation);
        $data = $request->validate($this->memberRules(), ['user_ids.required' => 'Elegí al menos a una persona.']);
        $this->groups->add($conversation, $data['user_ids']);

        return $this->json($conversation, $request->user());
    }

    public function removeMember(Request $request, Conversation $conversation, int $user): JsonResponse
    {
        $this->authorizeAdmin($request, $conversation);
        // Para irse está «salir».
        abort_if($user === $request->user()->id, 422, 'Para irte usá «Salir del grupo».');
        abort_unless($conversation->participants()->whereKey($user)->exists(), 404);
        $this->groups->remove($conversation, $user);

        return $this->json($conversation, $request->user());
    }

    public function leave(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorizeMember($request, $conversation);
        $this->groups->remove($conversation, $request->user()->id);

        return response()->json(['ok' => true]);
    }

    private function memberRules(): array
    {
        return ['user_ids' => ['required', 'array', 'max:'.Conversation::MAX_MEMBERS], 'user_ids.*' => ['integer']];
    }

    private function authorizeMember(Request $request, Conversation $conversation): void
    {
        abort_unless($conversation->isGroup() && $conversation->isAccessibleBy($request->user()), 403);
    }

    private function authorizeAdmin(Request $request, Conversation $conversation): void
    {
        $this->authorizeMember($request, $conversation);
        abort_unless($conversation->adminId() === $request->user()->id, 403, 'Solo quien administra el grupo puede hacer esto.');
    }

    private function json(Conversation $group, User $viewer, int $status = 200): JsonResponse
    {
        return response()->json(['conversation' => Presenter::conversation($group, $viewer, detail: true)], $status)
            ->header('Cache-Control', 'no-store, private');
    }
}
