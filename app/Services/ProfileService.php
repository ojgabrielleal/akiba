<?php

namespace App\Services;

use App\Models\Anime;
use App\Models\User;
use App\Processing\ImageProcess;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ProfileService
{
    public function __construct(
        private ImageProcess $image,
    ) {}

    public function update(User $user, array $data, ?UploadedFile $avatar = null): User
    {
        return DB::transaction(function () use ($user, $data, $avatar) {
            $user->fill([
                'avatar' => $this->image->store('users', $avatar, $user->avatar, maxWidth: 480),
                'is_virtual' => $data['is_virtual'] ?? $user->is_virtual,
                'name' => $data['name'],
                'nickname' => $data['nickname'],
                'gender' => $data['gender'],
                'birth_date' => $data['birth_date'],
                'city' => $data['city'],
                'state' => $data['state'],
                'country' => $data['country'],
                'bibliography' => $data['bibliography'],
            ]);

            if ($user->isDirty()) {
                $user->save();
            }

            if (!empty($data['socials'])) {
                foreach ($data['socials'] as $social) {
                    if (!empty($social['uuid'])) {
                        $user->socials()->where('uuid', $social['uuid'])->update([
                            'name' => $social['name'],
                            'url' => $social['url'],
                        ]);
                    } else {
                        $user->socials()->updateOrCreate(
                            ['name' => $social['name']],
                            ['url' => $social['url']],
                        );
                    }
                }
            }

            if (!empty($data['preferences'])) {
                $likes = $data['preferences']['likes'] ?? [];
                $unlikes = $data['preferences']['unlikes'] ?? [];

                foreach (collect($likes)->merge($unlikes) as $preference) {
                    $user->preferences()->where('uuid', $preference['uuid'])->update([
                        'content' => $preference['content'],
                    ]);
                }
            }

            if (!empty($data['favorites'])) {
                foreach ($data['favorites'] as $favorite) {
                    $user->favorites()->where('uuid', $favorite['uuid'])->update([
                        'name' => $favorite['name'],
                        'image' => $favorite['image'],
                    ]);
                }
            }

            if (!empty($data['top_animes'])) {
                foreach ($data['top_animes'] as $anime) {
                    if (blank($anime['name'] ?? null)) {
                        $user->topAnimes()->where('position', $anime['position'])->delete();

                        continue;
                    }

                    $storedAnime = $this->storeAnime($anime);

                    $user->topAnimes()->updateOrCreate(
                        ['position' => $anime['position']],
                        [
                            'anime_id' => $storedAnime->id,
                            'anime_theme_list_id' => $anime['anime_theme_list_id'] ?? null,
                            'slug' => $anime['slug'] ?? null,
                            'name' => $anime['name'],
                            'image' => $anime['image'] ?? null,
                            'metadata' => $anime['metadata'] ?? null,
                        ],
                    );
                }
            }

            return $user;
        });
    }

    public function updatePublicMemberProfile(User $user, array $data, ?UploadedFile $avatar = null): User
    {
        return DB::transaction(function () use ($user, $data, $avatar) {
            $user->fill([
                'avatar' => $this->image->store('users', $avatar, $user->avatar, maxWidth: 480),
                'nickname' => $data['nickname'],
                'birth_date' => $data['birth_date'],
                'city' => $data['city'],
                'state' => $data['state'],
                'country' => $data['country'],
                'bibliography' => $data['bio'] ?? null,
            ]);

            if ($user->isDirty()) {
                $user->save();
            }

            return $user;
        });
    }

    public function updateUser(User $user, array $data): User
    {
        return DB::transaction(function () use ($user, $data,) {
            $user->fill([
                'avatar' => $this->image->store('users', $data['avatar'], $user->avatar, maxWidth: 480),
                'is_virtual' => $data['is_virtual'],
                'name' => $data['name'],
                'nickname' => $data['nickname'],
                'gender' => $data['gender'],
                'birth_date' => $data['birth_date'],
                'city' => $data['city'],
                'state' => $data['state'],
                'country' => $data['country'],
                'bibliography' => $data['bibliography'],
            ]);

            if ($user->isDirty()) {
                $user->save();
            }

            if (!empty($data['socials'])) {
                foreach ($data['socials'] as $social) {
                    $user->socials()->where('uuid', $social['uuid'])->update([
                        'name' => $social['name'],
                        'url' => $social['url'],
                    ]);
                }
            }

            if (!empty($data['preferences'])) {
                $preferences = $data['preferences'];

                $likes = $preferences['likes'];
                $unlikes = $preferences['unlikes'];

                foreach (collect($likes)->merge($unlikes) as $preference) {
                    $user->preferences()->where('uuid', $preference['uuid'])->update([
                        'content' => $preference['content']
                    ]);
                }
            }

            if (!empty($data['favorites'])) {
                foreach ($data['favorites'] as $favorite) {
                    $user->favorites()->where('uuid', $favorite['uuid'])->update([
                        'name' => $favorite['name'],
                        'image' => $favorite['image'],
                    ]);
                }
            }

            return $user;
        });

    }

    private function storeAnime(array $data): Anime
    {
        $slug = filled($data['slug'] ?? null)
            ? $data['slug']
            : (Str::slug($data['name']) ?: Str::uuid()->toString());

        $anime = Anime::firstOrNew(['slug' => $slug]);

        $anime->fill([
            'name' => $data['name'],
            'slug' => $slug,
            'image' => $data['image'] ?? $anime->image,
        ]);

        if (! $anime->exists || $anime->isDirty()) {
            $anime->save();
        }

        return $anime;
    }

    private function updateTopAnime(User $user, ?array $anime): void
    {
        if (! $anime) {
            return;
        }

        if (blank($anime['name'] ?? null)) {
            $user->topAnimes()->where('position', 1)->delete();

            return;
        }

        $storedAnime = $this->storeAnime($anime);

        $user->topAnimes()->updateOrCreate(
            ['position' => 1],
            [
                'anime_id' => $storedAnime->id,
                'anime_theme_list_id' => $anime['anime_theme_list_id'] ?? null,
                'slug' => $anime['slug'] ?? null,
                'name' => $anime['name'],
                'image' => $anime['image'] ?? null,
                'metadata' => $anime['metadata'] ?? null,
            ],
        );
    }
}
