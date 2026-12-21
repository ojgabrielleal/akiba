<?php

namespace App\Services;

use App\Models\ChatMessage;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class ChatService
{
    private const ONLINE_CACHE_KEY = 'chat:online_users';
    private const ONLINE_TTL_SECONDS = 35;
    private const MUTED_CACHE_KEY = 'chat:muted_users';
    private const BANNED_CACHE_KEY = 'chat:banned_users';
    private const DEFAULT_MUTE_MINUTES = 15;

    public function memberKey(Model $member): string
    {
        return $member->getMorphClass().':'.$member->getKey();
    }

    /**
     * @return array<string, int>
     */
    private function getMutedMap(): array
    {
        $now = now()->timestamp;
        /** @var array<string, int> $muted */
        $muted = Cache::get(self::MUTED_CACHE_KEY, []);

        $active = array_filter($muted, fn ($until) => (int) $until > $now);
        if (count($active) !== count($muted)) {
            Cache::put(self::MUTED_CACHE_KEY, $active, now()->addDays(7));
        }

        return $active;
    }

    /**
     * @return array<string, int>
     */
    private function getBannedMap(): array
    {
        /** @var array<string, int> $banned */
        $banned = Cache::get(self::BANNED_CACHE_KEY, []);

        return is_array($banned) ? $banned : [];
    }

    public function isMuted(Model $member): bool
    {
        $muted = $this->getMutedMap();

        return isset($muted[$this->memberKey($member)]);
    }

    public function isBanned(Model $member): bool
    {
        $banned = $this->getBannedMap();

        return isset($banned[$this->memberKey($member)]);
    }

    public function muteUser(string $memberKey, int $minutes = self::DEFAULT_MUTE_MINUTES): void
    {
        $muted = $this->getMutedMap();
        $muted[$memberKey] = now()->addMinutes($minutes)->timestamp;
        Cache::put(self::MUTED_CACHE_KEY, $muted, now()->addDays(7));
    }

    public function unmuteUser(string $memberKey): void
    {
        $muted = $this->getMutedMap();
        unset($muted[$memberKey]);
        Cache::put(self::MUTED_CACHE_KEY, $muted, now()->addDays(7));
    }

    public function banUser(string $memberKey): void
    {
        $banned = $this->getBannedMap();
        $banned[$memberKey] = now()->timestamp;
        Cache::put(self::BANNED_CACHE_KEY, $banned, now()->addDays(30));
    }

    public function unbanUser(string $memberKey): void
    {
        $banned = $this->getBannedMap();
        unset($banned[$memberKey]);
        Cache::put(self::BANNED_CACHE_KEY, $banned, now()->addDays(30));
    }

    public function touchOnline(?Model $member): array
    {
        $now = now()->timestamp;
        $cutoff = $now - self::ONLINE_TTL_SECONDS;
        $muted = $this->getMutedMap();
        $banned = $this->getBannedMap();

        /** @var array<string, array<string, mixed>> $users */
        $users = Cache::get(self::ONLINE_CACHE_KEY, []);

        $users = array_filter(
            $users,
            fn (array $entry) => ($entry['last_seen'] ?? 0) >= $cutoff
        );

        if ($member) {
            $key = $this->memberKey($member);
            $isInternal = $member instanceof User;

            if ($isInternal && ! $member->relationLoaded('roles')) {
                $member->load('roles:id,public_label,label,name,weight');
            }

            $users[$key] = [
                'key' => $key,
                'name' => $member->nickname
                    ?: $member->username
                    ?: $member->name
                    ?: 'Ouvinte',
                'avatar' => $member->avatar ?: '/img/placeholders/avatar.webp',
                'is_internal' => $isInternal,
                'role' => $this->resolveRoleLabel($member),
                'last_seen' => $now,
            ];
        }

        Cache::put(self::ONLINE_CACHE_KEY, $users, now()->addMinutes(2));

        return array_values(array_map(function (array $entry, string $key) use ($muted, $banned) {
            unset($entry['last_seen']);
            $entry['key'] = $entry['key'] ?? $key;
            $entry['is_muted'] = isset($muted[$entry['key']]);
            $entry['is_banned'] = isset($banned[$entry['key']]);

            return $entry;
        }, $users, array_keys($users)));
    }
    public function list(int $afterId = 0, int $limit = 60, ?Model $viewer = null): array
    {
        $query = ChatMessage::query()->with('author');

        if ($afterId > 0) {
            $messages = $query
                ->where('id', '>', $afterId)
                ->orderBy('id')
                ->limit($limit)
                ->get();
        } else {
            $messages = $query
                ->orderByDesc('id')
                ->limit($limit)
                ->get()
                ->reverse()
                ->values();
        }

        $messages->loadMorph('author', [
            User::class => ['roles:id,public_label,label,name,weight'],
        ]);

        return $messages
            ->map(fn (ChatMessage $chatMessage) => $this->format($chatMessage, $viewer))
            ->values()
            ->all();
    }

    public function store(Model $author, string $message): array
    {
        $chatMessage = ChatMessage::create([
            'author_type' => $author->getMorphClass(),
            'author_id' => $author->getKey(),
            'message' => trim($message),
        ]);

        $chatMessage->setRelation('author', $author);

        return $this->format($chatMessage, $author);
    }

    public function delete(ChatMessage $chatMessage): void
    {
        $chatMessage->delete();
    }

    public function clearAll(): int
    {
        return ChatMessage::query()->delete();
    }

    public function canDelete(ChatMessage $chatMessage, ?Model $member): bool
    {
        if (! $member) {
            return false;
        }

        if ($member instanceof User) {
            return true;
        }

        return $chatMessage->author_type === $member->getMorphClass()
            && (int) $chatMessage->author_id === (int) $member->getKey();
    }

    public function resolveRoleLabel(?Model $author): string
    {
        if (! ($author instanceof User)) {
            return 'Ouvinte';
        }

        $topRole = $author->relationLoaded('roles')
            ? $author->roles->sortByDesc('weight')->first()
            : $author->roles()->orderByDesc('weight')->first(['public_label', 'label', 'name', 'weight']);

        return $topRole?->public_label
            ?: $topRole?->label
            ?: $topRole?->name
            ?: 'Equipe Akiba';
    }

    public function format(ChatMessage $chatMessage, ?Model $viewer = null): array
    {
        $author = $chatMessage->author;
        $isInternal = $author instanceof User;
        $name = $author?->nickname
            ?: $author?->username
            ?: $author?->name
            ?: 'Ouvinte';

        return [
            'id' => $chatMessage->id,
            'uuid' => $chatMessage->uuid,
            'message' => $chatMessage->message,
            'time' => $chatMessage->created_at?->format('H:i') ?? '',
            'day' => $chatMessage->created_at?->format('Y-m-d') ?? '',
            'created_at' => $chatMessage->created_at?->toISOString(),
            'can_delete' => $this->canDelete($chatMessage, $viewer),
            'is_mine' => $viewer
                ? ($chatMessage->author_type === $viewer->getMorphClass()
                    && (int) $chatMessage->author_id === (int) $viewer->getKey())
                : false,
            'author' => [
                'name' => $name,
                'avatar' => $author?->avatar ?: '/img/placeholders/avatar.webp',
                'is_internal' => $isInternal,
                'role' => $this->resolveRoleLabel($author),
            ],
        ];
    }
}
