<?php

namespace App\Services;

use App\Integrations\DiscordWebhookService;
use App\Models\Post;
use App\Models\PostReaction;
use App\Models\User;
use App\Processing\ImageProcess;
use App\Processing\SocialArtworkProcess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class PostService
{
    public function __construct(
        private ImageProcess $image,
        private PushNotificationService $pushNotification,
        private DiscordWebhookService $discord,
        private SocialPublicationScheduleService $socialPublication,
        private SocialArtworkDataService $socialArtworkData,
        private SocialArtworkProcess $socialArtwork,
    ) {}

    public function publicContentVersion(): string
    {
        $summary = Post::query()
            ->active()
            ->withStatus('published')
            ->selectRaw('COUNT(*) as total, MAX(updated_at) as last_updated, COALESCE(SUM(id), 0) as identifiers')
            ->toBase()
            ->first();

        return hash('sha256', json_encode($summary, JSON_THROW_ON_ERROR));
    }

    public function deactivate(Post $post): Post
    {
        $post = DB::transaction(function () use ($post) {
            $post->update(['is_active' => false]);

            return $post;
        });

        return $post;
    }

    public function storeReaction(Post $post, Model $reactor, string $name): ?PostReaction
    {
        $reaction = DB::transaction(function () use ($post, $reactor, $name) {
            $identifiers = [
                'reactor_type' => $reactor->getMorphClass(),
                'reactor_id' => $reactor->getKey(),
            ];

            $reaction = $post->reactions()
                ->where($identifiers)
                ->first();

            if ($reaction?->name === $name) {
                $reaction->delete();

                return null;
            }

            return $post->reactions()->updateOrCreate(
                $identifiers,
                ['name' => $name],
            );
        });

        return $reaction;
    }

    public function store(User $user, array $data, ?UploadedFile $image = null, ?UploadedFile $cover = null): Post
    {
        $post = DB::transaction(function () use ($user, $data, $image, $cover) {
            $post = $this->storeStorePost($user, $data, $image, $cover);
            $this->storeStoreTags($post, $data['tags'] ?? [], $post->module);
            if (($data['module'] ?? 'post') !== 'review') {
                $this->storeStoreReferences($post, $data['references'] ?? []);
            }
            $this->storeStoreReview($post, $user, $data['review'] ?? []);

            return $post;
        });

        if ($this->shouldSendPublishedNotification($post)) {
            $this->handlePublished($post);
        }

        return $post;
    }

    private function storeStorePost(User $user, array $data, ?UploadedFile $image = null, ?UploadedFile $cover = null): Post
    {
        $metadata = $this->normalizeMetadata($data);
        $module = $data['module'] ?? 'post';

        return Post::create([
            'user_id' => $user->id,
            'title' => $data['title'] ?? 'Rascunho sem título',
            'status' => $this->storePostStatus($data, $module),
            'content' => $data['content'] ?? null,
            'image' => $this->image->store('posts/images', $image, maxWidth: 480),
            'cover' => $this->image->store('posts/covers', $cover, maxWidth: 1200),
            'module' => $module,
            'metadata' => $metadata,
            'social' => $this->normalizeSocial($data['social'] ?? null),
        ]);
    }

    private function storePostStatus(array $data, string $module): string
    {
        if ($module === 'review') {
            return $data['review']['status'] ?? 'draft';
        }

        return $data['status'] ?? 'published';
    }

    private function storeStoreTags(Post $post, array $tags, string $module): void
    {
        $tags = $this->normalizeTags($tags, $module)
            ->map(fn (array $tag) => ['name' => $tag['name']])
            ->all();

        if (! empty($tags)) {
            $post->tags()->createMany($tags);
        }
    }

    private function storeStoreReferences(Post $post, array $references): void
    {
        $references = collect($references)
            ->filter(fn (array $reference) => filled($reference['name'] ?? null) && filled($reference['url'] ?? null))
            ->all();

        if (! empty($references)) {
            $post->references()->createMany($references);
        }
    }

    private function storeStoreReview(Post $post, User $user, array $review): void
    {
        if (empty($review)) {
            return;
        }

        $post->reviews()->create([
            'user_id' => $user->id,
            'status' => $review['status'],
            'content' => $review['content'] ?? '',
        ]);
    }

    public function toggleLike(Post $post, ?Model $liker, string $visitorToken): bool
    {
        $liked = DB::transaction(function () use ($post, $liker, $visitorToken) {
            $query = $post->likes();

            if ($liker) {
                $query
                    ->where('liker_type', $liker->getMorphClass())
                    ->where('liker_id', $liker->getKey());
            } else {
                $query->where('visitor_token', $visitorToken);
            }

            $like = $query->first();

            if ($like) {
                $like->delete();

                return false;
            }

            $like = $post->likes()->make([
                'visitor_token' => $liker ? null : $visitorToken,
            ]);

            if ($liker) {
                $like->liker()->associate($liker);
            }

            $like->save();

            return true;
        });

        return $liked;
    }

    public function update(Post $post, User $user, array $data, ?UploadedFile $image = null, ?UploadedFile $cover = null): Post
    {
        $wasPublished = $post->status === 'published';

        $post = DB::transaction(function () use ($post, $user, $data, $image, $cover) {
            $this->updateUpdatePost($post, $user, $data, $image, $cover);
            $this->updateSyncTags($post, $data['tags'] ?? [], $post->module);
            if ($post->module !== 'review' && array_key_exists('references', $data)) {
                $this->updateSyncReferences($post, $data['references'] ?? []);
            }
            $this->updateUpdateReview($post, $user, $data['review'] ?? []);

            return $post;
        });

        if (! $wasPublished && $this->shouldSendPublishedNotification($post)) {
            $this->handlePublished($post);
        }

        return $post;
    }

    public function publish(Post $post): Post
    {
        $wasPublished = $post->status === 'published';

        $post = DB::transaction(function () use ($post) {
            $post->update(['status' => 'published']);

            if ($post->module === 'review') {
                $post->reviews()
                    ->where('status', 'revision')
                    ->latest()
                    ->limit(1)
                    ->update(['status' => 'published']);
            }

            return $post->refresh();
        });

        if (! $wasPublished && $this->shouldSendPublishedNotification($post)) {
            $this->handlePublished($post);
        }

        return $post;
    }

    private function shouldSendPublishedNotification(Post $post): bool
    {
        return $post->status === 'published';
    }

    private function handlePublished(Post $post): void
    {
        $this->sendPublishedNotification($post);
        $this->socialPublication->schedulePost($post);
    }

    private function sendPublishedNotification(Post $post): void
    {
        $url = $this->publishedNotificationUrl($post);

        $this->pushNotification->sendToUserOrAll(null, [
            'title' => $this->publishedNotificationTitle($post),
            'body' => $post->title,
            'url' => $url,
            'icon' => '/favicon.ico',
            'banner' => $post->cover,
        ]);

        $this->discord->sendPostPublishedHook($post, $url, $this->discordArtwork($post));
    }

    private function discordArtwork(Post $post): ?string
    {
        if (! $this->discord->postNotificationsEnabled()) {
            return null;
        }

        try {
            return $this->socialArtwork->generate(
                'discord-post',
                $this->socialArtworkData->map($post),
                $post->uuid,
                'discord-'.Str::uuid(),
            )->path;
        } catch (Throwable $exception) {
            Log::warning('Discord post artwork generation failed; the cover fallback will be used.', [
                'post_uuid' => $post->uuid,
                'exception' => $exception::class,
            ]);

            return null;
        }
    }

    private function publishedNotificationTitle(Post $post): string
    {
        return match ($post->module) {
            'review' => 'Review nova na Akiba',
            'event' => 'Evento novo na Akiba',
            default => 'Matéria nova na Akiba',
        };
    }

    private function publishedNotificationUrl(Post $post): string
    {
        return match ($post->module) {
            'review' => route('review.read', $post->slug),
            'event' => route('event.read', $post->slug),
            default => route('post.read', $post->slug),
        };
    }

    private function updateUpdatePost(Post $post, User $user, array $data, ?UploadedFile $image = null, ?UploadedFile $cover = null): void
    {
        $module = $data['module'] ?? $post->module;
        $metadata = $this->normalizeMetadata($data, $module);

        $post->fill([
            'title' => $data['title'] ?? $post->title,
            'status' => $this->updatePostStatus($post, $user, $data, $module),
            'content' => $data['content'] ?? null,
            'image' => $this->image->store('posts/images', $image, $post->image, maxWidth: 480),
            'cover' => $this->image->store('posts/covers', $cover, $post->cover, maxWidth: 1200),
            'module' => $module,
            'metadata' => $metadata,
            'social' => array_key_exists('social', $data)
                ? $this->normalizeSocial(
                    $data['social'],
                    $post->social,
                )
                : $post->social,
        ]);

        if ($post->isDirty()) {
            $post->save();
        }
    }

    private function updatePostStatus(Post $post, User $user, array $data, string $module): string
    {
        if ($module !== 'review') {
            return $data['status'] ?? $post->status;
        }

        $reviewStatus = $data['review']['status'] ?? $post->status;

        if ($reviewStatus === 'published') {
            return 'published';
        }

        if ($this->hasOtherPublishedReview($post, $user, $data['review'] ?? [])) {
            return 'published';
        }

        return $reviewStatus;
    }

    private function hasOtherPublishedReview(Post $post, User $user, array $review): bool
    {
        return $post->reviews()
            ->where('status', 'published')
            ->when(
                filled($review['uuid'] ?? null),
                fn (Builder $query) => $query->where('uuid', '!=', $review['uuid']),
                fn (Builder $query) => $query->where('user_id', '!=', $user->id)
            )
            ->exists();
    }

    private function updateSyncTags(Post $post, array $tags, string $module): void
    {
        $syncedUuids = [];

        foreach ($this->normalizeTags($tags, $module) as $tag) {
            $syncedTag = filled($tag['uuid'] ?? null)
                ? $post->tags()->updateOrCreate(
                    ['uuid' => $tag['uuid']],
                    ['name' => $tag['name']]
                )
                : $post->tags()->firstOrCreate(['name' => $tag['name']]);

            $syncedUuids[] = $syncedTag->uuid;
        }

        $post->tags()
            ->when(
                ! empty($syncedUuids),
                fn (Builder $query) => $query->whereNotIn('uuid', $syncedUuids)
            )
            ->delete();
    }

    private function normalizeTags(array $tags, string $module): \Illuminate\Support\Collection
    {
        if ($module === 'event') {
            return collect([['name' => 'event']]);
        }

        return collect($tags)
            ->filter(fn (array $tag) => filled($tag['name'] ?? null))
            ->unique(fn (array $tag) => $tag['name'])
            ->values();
    }

    private function updateSyncReferences(Post $post, array $references): void
    {
        $syncedUuids = [];

        foreach ($references as $reference) {
            if (! filled($reference['name'] ?? null) || ! filled($reference['url'] ?? null)) {
                if (filled($reference['uuid'] ?? null)) {
                    $post->references()->where('uuid', $reference['uuid'])->delete();
                }

                continue;
            }

            $syncedReference = $post->references()->updateOrCreate(
                ['uuid' => $reference['uuid'] ?? null],
                ['name' => $reference['name'], 'url' => $reference['url']]
            );

            $syncedUuids[] = $syncedReference->uuid;
        }

        $post->references()
            ->when(
                ! empty($syncedUuids),
                fn (Builder $query) => $query->whereNotIn('uuid', $syncedUuids)
            )
            ->delete();
    }

    private function updateUpdateReview(Post $post, User $user, array $review): void
    {
        if (empty($review)) {
            return;
        }

        if (! filled($review['uuid'] ?? null) && ! filled($review['content'] ?? null)) {
            return;
        }

        $attributes = filled($review['uuid'] ?? null)
            ? ['uuid' => $review['uuid']]
            : ['user_id' => $user->id];

        $values = [
            'status' => $review['status'] ?? $post->status,
        ];

        if (array_key_exists('content', $review)) {
            $values['content'] = $review['content'] ?? '';
        }

        if (! filled($review['uuid'] ?? null)) {
            $values['user_id'] = $user->id;
        }

        $post->reviews()->updateOrCreate($attributes, $values);
    }

    private function normalizeMetadata(array $data, ?string $module = null): ?array
    {
        $metadata = $data['metadata'] ?? null;

        if (! is_array($metadata)) {
            return null;
        }

        if (($module ?? $data['module'] ?? 'post') === 'review' && isset($metadata['date_of_release'])) {
            $metadata['date_of_release'] = Carbon::parse($metadata['date_of_release'])->toDateString();
            unset($metadata['year_of_release']);
        }

        if (($module ?? $data['module'] ?? 'post') === 'review') {
            $metadata['studio'] = $data['studio'] ?? $metadata['studio'] ?? null;
        }

        return $metadata;
    }

    private function normalizeSocial(mixed $social, mixed $existingSocial = null): ?array
    {
        if (! is_array($social)) {
            return null;
        }

        $existingSocial = is_array($existingSocial)
            ? $existingSocial
            : (is_string($existingSocial) ? ['artwork_cover' => $existingSocial] : []);

        $social['hashtags'] = collect($social['hashtags'] ?? [])
            ->map(fn (string $hashtag): string => ltrim($hashtag, '#'))
            ->values()
            ->all();

        foreach (['artwork_cover', 'artwork_cover_feed', 'artwork_cover_story'] as $key) {
            $incoming = $social[$key] ?? null;
            $existing = is_string($existingSocial[$key] ?? null) ? $existingSocial[$key] : null;

            if ($incoming instanceof UploadedFile) {
                $social[$key] = $this->image->store(
                    'temporary/social-artworks',
                    $incoming,
                    $existing,
                );
            } elseif (is_string($incoming) && filled($incoming)) {
                $social[$key] = $incoming;
            } elseif (filled($existing)) {
                $social[$key] = $existing;
            } else {
                unset($social[$key]);
            }
        }

        $social['channels'] = [
            'instagram' => true,
            'facebook' => true,
        ];

        return $social;
    }

    public function accessReport(array $filters = []): LengthAwarePaginator
    {
        $now = now();
        $todayStartsAt = $now->copy()->startOfDay();
        $tomorrowStartsAt = $todayStartsAt->copy()->addDay();
        $period = $filters['period'] ?? null;
        $type = $filters['type'] ?? 'all';
        $viewFilter = function ($query) use ($period, $type, $todayStartsAt, $tomorrowStartsAt): void {
            if ($period === 'today') {
                $query
                    ->where('created_at', '>=', $todayStartsAt)
                    ->where('created_at', '<', $tomorrowStartsAt);
            } elseif ($period) {
                $query->where('created_at', '>=', now()->subDays((int) $period));
            }
            if ($type === 'recognized') {
                $query->whereNotNull('actor_id');
            } elseif ($type === 'anonymous') {
                $query->whereNull('actor_id');
            }
        };

        return Post::query()
            ->select(['id', 'uuid', 'title', 'slug', 'module', 'status', 'is_active'])
            ->whereIn('module', ['post', 'review', 'event'])
            ->where('status', 'published')
            ->when($filters['search'] ?? '', function (Builder $query, string $search): void {
                collect(preg_split('/\s+/u', trim($search), -1, PREG_SPLIT_NO_EMPTY))
                    ->unique()
                    ->take(10)
                    ->each(fn (string $term) => $query
                        ->where('title', 'like', '%'.addcslashes($term, '\\%_').'%'));
            })
            ->whereHas('views', $viewFilter)
            ->with(['views' => function ($query) use ($viewFilter): void {
                $viewFilter($query);
                $query->with('actor')->latest('created_at')->limit(1);
            }])
            ->withCount([
                'views' => $viewFilter,
                'views as recognized_views' => fn (Builder $query) => $viewFilter($query->whereNotNull('actor_id')),
                'views as anonymous_views' => fn (Builder $query) => $viewFilter($query->whereNull('actor_id')),
                'views as recognized_users' => fn (Builder $query) => $query
                    ->whereNotNull('actor_id')
                    ->select(DB::raw('COUNT(DISTINCT actor_type, actor_id)')),
                'views as distinct_ips' => fn (Builder $query) => $query
                    ->select(DB::raw('COUNT(DISTINCT ip_address)')),
                'reactions',
                'likes',
                'comments',
                'views as views_week' => fn (Builder $query) => $query
                    ->where('created_at', '>=', $now->copy()->subDays(7)),
                'views as views_month' => fn (Builder $query) => $query
                    ->where('created_at', '>=', $now->copy()->subDays(30)),
            ])
            ->withMax(['views' => $viewFilter], 'created_at')
            ->when(
                ($filters['sort'] ?? '') === 'interactions',
                fn (Builder $query) => $query->orderByRaw('(reactions_count + likes_count + comments_count) DESC'),
                fn (Builder $query) => $query->orderByDesc(
                    ($filters['sort'] ?? '') === 'recent' ? 'views_max_created_at' : 'views_count'
                ),
            )
            ->orderByDesc('id')
            ->paginate(5, ['*'], 'posts_page')
            ->withQueryString()
            ->through(function (Post $post) {
                $lastView = $post->views->first();
                $actor = $lastView?->actor;

                return [
                    'uuid' => $post->uuid,
                    'title' => $post->title,
                    'module' => $post->module,
                    'url' => $post->is_active && $post->status === 'published'
                        ? route(match ($post->module) {
                            'review' => 'review.read',
                            'event' => 'event.read',
                            default => 'post.read',
                        }, $post->slug) : null,
                    'views' => (int) $post->views_count,
                    'recognized_views' => (int) $post->recognized_views,
                    'anonymous_views' => (int) $post->anonymous_views,
                    'recognized_users' => (int) $post->recognized_users,
                    'distinct_ips' => (int) $post->distinct_ips,
                    'reactions' => (int) $post->reactions_count,
                    'likes' => (int) $post->likes_count,
                    'comments' => (int) $post->comments_count,
                    'views_week' => (int) $post->views_week,
                    'views_month' => (int) $post->views_month,
                    'last_view' => $post->views_max_created_at
                        ? Carbon::parse($post->views_max_created_at)
                            ->setTimezone('America/Sao_Paulo')->format('d/m/Y H:i')
                        : null,
                    'last_viewer' => $actor?->nickname ?? $actor?->name ?? $actor?->username ?? 'Anônimo',
                ];
            });
    }

    public function filter(array $filters = []): Collection|LengthAwarePaginator
    {
        $user = $filters['user'] ?? null;
        $createdOn = $filters['created_on'] ?? '';
        $createdDate = is_string($createdOn) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $createdOn)
            ? \DateTimeImmutable::createFromFormat('!Y-m-d', $createdOn) : false;
        $validCreatedOn = $createdDate && $createdDate->format('Y-m-d') === $createdOn;

        $query = Post::query()
            ->when(
                array_key_exists('active', $filters),
                fn (Builder $query) => $query->where('is_active', $filters['active'])
            )
            ->when(
                $filters['status'] ?? null,
                fn (Builder $query, string $status) => $query->withStatus($status)
            )
            ->when(
                $validCreatedOn,
                fn (Builder $query) => $query->whereDate('created_at', $createdOn)
            )
            ->when(
                $filters['created_since'] ?? null,
                fn (Builder $query, $createdSince) => $query->where('created_at', '>=', $createdSince)
            )
            ->when(
                $filters['authored_by'] ?? null,
                fn (Builder $query, User $author) => $query->authoredBy($author)
            )
            ->when(
                $filters['module'] ?? null,
                fn (Builder $query, string $module) => $query->forModule($module)
            )
            ->when(
                $filters['event_date_from'] ?? null,
                fn (Builder $query, $date) => $query->whereRaw(
                    "JSON_UNQUOTE(JSON_EXTRACT(metadata, '$.event_date')) >= ?",
                    [$date]
                )
            )
            ->when(
                $filters['except'] ?? null,
                fn (Builder $query, Post $post) => $query->whereKeyNot($post->getKey())
            )
            ->when(
                $filters['tag'] ?? null,
                fn (Builder $query, string $tag) => $query->whereHas(
                    'tags',
                    fn (Builder $query) => $query->where('name', $tag)
                )
            )
            ->when(
                $filters['tags'] ?? null,
                fn (Builder $query, array $tags) => $query->whereHas(
                    'tags',
                    fn (Builder $query) => $query->whereIn('name', $tags)
                )
            )
            ->when(
                $filters['with_count'] ?? null,
                fn (Builder $query, array|string $relations) => $query->withCount($relations)
            )
            ->when(
                $filters['with'] ?? null,
                fn (Builder $query, array|string $relations) => $query->with($relations)
            )
            ->when(
                $filters['viewed_since'] ?? null,
                fn (Builder $query, $viewedSince) => $query
                    ->whereHas(
                        'views',
                        fn (Builder $viewsQuery) => $viewsQuery->where(
                            'created_at',
                            '>=',
                            $viewedSince
                        )
                    )
                    ->withCount([
                        'views' => fn (Builder $viewsQuery) => $viewsQuery->where(
                            'created_at',
                            '>=',
                            $viewedSince
                        ),
                    ])
            )
            ->when(
                $filters['interacted_since'] ?? null,
                fn (Builder $query, $interactedSince) => $query
                    ->where(function (Builder $query) use ($interactedSince) {
                        $query->whereHas(
                            'views',
                            fn (Builder $viewsQuery) => $viewsQuery->where(
                                'created_at',
                                '>=',
                                $interactedSince
                            )
                        )
                            ->orWhereHas(
                                'likes',
                                fn (Builder $likesQuery) => $likesQuery->where(
                                    'created_at',
                                    '>=',
                                    $interactedSince
                                )
                            )
                            ->orWhereHas(
                                'comments',
                                fn (Builder $commentsQuery) => $commentsQuery->where(
                                    'created_at',
                                    '>=',
                                    $interactedSince
                                )
                            );
                    })
                    ->withCount([
                        'views as views_count' => fn (Builder $viewsQuery) => $viewsQuery->where(
                            'created_at',
                            '>=',
                            $interactedSince
                        ),
                        'likes as likes_count' => fn (Builder $likesQuery) => $likesQuery->where(
                            'created_at',
                            '>=',
                            $interactedSince
                        ),
                        'comments as comments_count' => fn (Builder $commentsQuery) => $commentsQuery->where(
                            'created_at',
                            '>=',
                            $interactedSince
                        ),
                    ])
            )
            ->when(
                $filters['search'] ?? null,
                fn (Builder $query, string $search) => $query->where(function (Builder $query) use ($search) {
                    $normalizedSearch = trim($search);
                    $term = "%{$normalizedSearch}%";
                    $slugTerm = '%'.Str::slug($normalizedSearch).'%';
                    $tokens = Str::of($normalizedSearch)
                        ->lower()
                        ->replaceMatches('/[^\pL\pN]+/u', ' ')
                        ->explode(' ')
                        ->map(fn (string $token) => trim($token))
                        ->filter(fn (string $token) => Str::length($token) >= 3)
                        ->take(6)
                        ->values();

                    $query->whereLike('title', $term)
                        ->orWhereLike('slug', $slugTerm)
                        ->when(
                            $tokens->count() > 1,
                            fn (Builder $query) => $query->orWhereLike('content', $term)
                        )
                        ->orWhere(function (Builder $query) use ($tokens) {
                            $tokens->each(fn (string $token) => $query->where(function (Builder $query) use ($token) {
                                $tokenTerm = "%{$token}%";

                                $query->whereLike('title', $tokenTerm)
                                    ->orWhereLike('slug', $tokenTerm);
                            }));
                        });
                })
            )
            ->when(
                ($filters['order_by'] ?? null) === 'random',
                fn (Builder $query) => $query->inRandomOrder(),
                fn (Builder $query) => $this->filterApplyOrdering($query, $filters)
            )
            ->when(
                $filters['limit'] ?? null,
                fn (Builder $query, int $limit) => $query->limit($limit)
            )
            ->when(
                $this->filterShouldRestrictToOwnPosts($user, $filters),
                fn (Builder $query) => $query->where(function (Builder $query) use ($user) {
                    $query->where('user_id', $user->id)
                        ->orWhereHas(
                            'reviews',
                            fn (Builder $query) => $query->where('user_id', $user->id)
                        );
                })
            );

        return $query->when(
            $filters['paginate'] ?? null,
            fn (Builder $query, int $perPage) => $query->paginate($perPage)->withQueryString(),
            fn (Builder $query) => $query->get()
        );
    }

    private function filterShouldRestrictToOwnPosts(?User $user, array $filters): bool
    {
        return $user !== null
            && ! ($filters['ignore_authorization'] ?? false)
            && ! $user->hasPermission('post.list')
            && $user->hasPermission('post.list.own');
    }

    private function filterApplyOrdering(Builder $query, array $filters): Builder
    {
        $orderDirection = $filters['order_direction'] ?? 'desc';

        return match ($filters['order_by'] ?? 'id') {
            'interactions_count' => $query->orderByRaw(
                "(views_count + likes_count + comments_count) {$orderDirection}"
            ),
            'metadata_date_of_release' => $query->orderByRaw(
                "JSON_UNQUOTE(JSON_EXTRACT(metadata, '$.date_of_release')) {$orderDirection}"
            ),
            'metadata_event_date' => $query->orderByRaw(
                "JSON_UNQUOTE(JSON_EXTRACT(metadata, '$.event_date')) {$orderDirection}"
            ),
            default => $query->orderBy(
                $filters['order_by'] ?? 'id',
                $orderDirection
            ),
        };
    }
}
