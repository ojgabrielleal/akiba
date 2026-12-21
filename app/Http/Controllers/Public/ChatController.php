<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\ChatMessage;
use App\Services\ChatService;
use App\Support\AuthenticatedMember;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ChatController extends Controller
{
    public function __construct(
        private readonly ChatService $chatService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $member = AuthenticatedMember::fromRequest($request);
        $afterId = max(0, (int) $request->query('after_id', 0));

        $messages = $this->chatService->list($afterId, 60, $member);
        $lastId = count($messages) > 0
            ? end($messages)['id']
            : $afterId;

        return response()->json([
            'messages' => $messages,
            'last_id' => $lastId,
            'can_send' => (bool) $member,
            'viewer_role' => $this->chatService->resolveRoleLabel($member),
            'online_users' => $this->chatService->touchOnline($member),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $member = AuthenticatedMember::fromRequest($request);

        if (! $member) {
            return response()->json([
                'message' => 'Entre com sua conta para enviar mensagens.',
            ], 401);
        }

        if ($this->chatService->isBanned($member)) {
            return response()->json([
                'message' => 'Você foi banido do chat.',
            ], 403);
        }

        if ($this->chatService->isMuted($member)) {
            return response()->json([
                'message' => 'Você está silenciado no chat no momento.',
            ], 403);
        }

        $validated = $request->validate([
            'message' => ['required', 'string', 'min:1', 'max:500'],
        ]);

        $message = $this->chatService->store($member, $validated['message']);

        return response()->json([
            'message' => $message,
        ], 201);
    }

    public function destroy(Request $request, ChatMessage $chatMessage): JsonResponse
    {
        $member = AuthenticatedMember::fromRequest($request);

        if (! $this->chatService->canDelete($chatMessage, $member)) {
            return response()->json([
                'message' => 'Você não tem permissão para remover esta mensagem.',
            ], 403);
        }

        $this->chatService->delete($chatMessage);

        return response()->json([
            'deleted' => $chatMessage->uuid,
        ]);
    }

    public function clear(Request $request): JsonResponse
    {
        $member = AuthenticatedMember::fromRequest($request);

        if (! ($member instanceof \App\Models\User)) {
            return response()->json([
                'message' => 'Apenas a equipe pode limpar o chat.',
            ], 403);
        }

        $deletedCount = $this->chatService->clearAll();

        return response()->json([
            'cleared' => true,
            'deleted_count' => $deletedCount,
        ]);
    }

    public function mute(Request $request): JsonResponse
    {
        $member = AuthenticatedMember::fromRequest($request);

        if (! ($member instanceof \App\Models\User)) {
            return response()->json([
                'message' => 'Apenas a equipe pode silenciar usuários.',
            ], 403);
        }

        $validated = $request->validate([
            'member_key' => ['required', 'string', 'max:255'],
            'action' => ['nullable', 'string', 'in:mute,unmute'],
            'minutes' => ['nullable', 'integer', 'min:1', 'max:1440'],
        ]);

        if ($validated['member_key'] === $this->chatService->memberKey($member)) {
            return response()->json([
                'message' => 'Você não pode silenciar a si mesmo.',
            ], 422);
        }

        $action = $validated['action'] ?? 'mute';
        $minutes = (int) ($validated['minutes'] ?? 15);

        if ($action === 'unmute') {
            $this->chatService->unmuteUser($validated['member_key']);
        } else {
            $this->chatService->muteUser($validated['member_key'], $minutes);
        }

        return response()->json([
            'muted' => $action !== 'unmute',
            'online_users' => $this->chatService->touchOnline($member),
        ]);
    }

    public function ban(Request $request): JsonResponse
    {
        $member = AuthenticatedMember::fromRequest($request);

        if (! ($member instanceof \App\Models\User)) {
            return response()->json([
                'message' => 'Apenas a equipe pode banir usuários.',
            ], 403);
        }

        $validated = $request->validate([
            'member_key' => ['required', 'string', 'max:255'],
            'action' => ['nullable', 'string', 'in:ban,unban'],
        ]);

        if ($validated['member_key'] === $this->chatService->memberKey($member)) {
            return response()->json([
                'message' => 'Você não pode banir a si mesmo.',
            ], 422);
        }

        $action = $validated['action'] ?? 'ban';

        if ($action === 'unban') {
            $this->chatService->unbanUser($validated['member_key']);
        } else {
            $this->chatService->banUser($validated['member_key']);
        }

        return response()->json([
            'banned' => $action !== 'unban',
            'online_users' => $this->chatService->touchOnline($member),
        ]);
    }
}
