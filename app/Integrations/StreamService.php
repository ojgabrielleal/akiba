<?php 

namespace App\Integrations;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class StreamService
{
    private const CACHE_KEY = 'radio.stream.metadata';
    private const REFRESHING_CACHE_KEY = 'radio.stream.metadata.refreshing';
    private const CACHE_TTL_SECONDS = 30;
    private const STALE_CACHE_TTL_SECONDS = 3600;

    protected $url;

    public function data()
    {
        if (Cache::has(self::CACHE_KEY . '.fresh')) {
            return Cache::get(self::CACHE_KEY . '.fresh');
        }

        try {
            $url = config('services.stream.metadata');

            if (!$url) {
                Log::warning('Radio API error: STREAM_METADATA is not configured in .env');
                return $this->cachedFallback();
            }

            $response = Http::connectTimeout(2)
                ->timeout(5)
                ->retry(2, 250, throw: false)
                ->acceptJson()
                ->withOptions([
                    'verify' => false,
                ])
                ->get($url);

            if ($response->failed()) {
                Log::warning('Radio API returned error status', [
                    'status' => $response->status(),
                    'url' => $url,
                    'body' => $response->body(),
                ]);

                return $this->cachedFallback();
            }

            $data = $response->json();

            if (!is_array($data)) {
                Log::warning('Radio API returned unexpected data format', [
                    'url' => $url,
                    'body' => $response->body(),
                ]);

                return $this->cachedFallback();
            }

            $stream = [
                'status' => ($data['status'] ?? null) === 'Ligado' ? 'Online' : 'Offline',
                'listeners' => $data['ouvintes_conectados'] ?? 0,
                'bitrate' => $data['plano_bitrate'] ?? 'N/A',
                'current_song' => [
                    'music' => $this->normalizeRadioMetadata($data['musica_atual'] ?? $data['musica_tocando'] ?? 'Desconhecido'),
                    'cover' => $this->normalizeRadioImage($data['capa_musica'] ?? $data['musica_atual'] ?? $data['musica_tocando'] ?? null),
                ],
                'next_song' => [
                    'music' => isset($data['proxima_musica']) ? $this->normalizeRadioMetadata($data['proxima_musica']) : null,
                ],
            ];

            Cache::put(self::CACHE_KEY, $stream, now()->addSeconds(self::STALE_CACHE_TTL_SECONDS));
            Cache::put(self::CACHE_KEY . '.fresh', $stream, now()->addSeconds(self::CACHE_TTL_SECONDS));

            return $stream;
        } catch (\Throwable $e) {
            Log::error('Radio API error', [
                'message' => $e->getMessage(),
                'url' => config('services.stream.metadata'),
            ]);

            return $this->cachedFallback();
        }
    }

    public function cachedData(): array
    {
        if (Cache::has(self::CACHE_KEY . '.fresh')) {
            return Cache::get(self::CACHE_KEY . '.fresh');
        }

        $cached = Cache::get(self::CACHE_KEY);

        if (Cache::add(self::REFRESHING_CACHE_KEY, true, now()->addSeconds(10))) {
            app()->terminating(function () {
                try {
                    $this->data();
                } finally {
                    Cache::forget(self::REFRESHING_CACHE_KEY);
                }
            });
        }

        return $cached ?? $this->fallbackData();
    }

    public function normalizeRadioMetadata(mixed $value): ?string
    {
        $value = $this->stringifyRadioMetadata($value);

        if ($value === null || !preg_match('/\\\\x[0-9A-Fa-f]{0,2}/i', $value)) {
            return $value;
        }

        $normalized = preg_replace_callback('/(?:\\\\x[0-9A-Fa-f]{2})+(?=\\\\x[0-9A-Fa-f]?$|$)/i', function (array $matches): string {
            $escapedBytes = $matches[0];
            $hex = str_ireplace('\x', '', $escapedBytes);
            $bytes = hex2bin($hex);

            if ($bytes === false) {
                return $escapedBytes;
            }

            if (preg_match('//u', $bytes) === 1) {
                return $bytes;
            }

            $validPrefix = '';
            $length = strlen($bytes);
            $index = 0;

            while ($index < $length) {
                if (preg_match('/\G(?:[\x00-\x7F]|[\xC2-\xDF][\x80-\xBF]|[\xE0-\xEF][\x80-\xBF]{2}|[\xF0-\xF4][\x80-\xBF]{3})/', $bytes, $charMatch, 0, $index) === 1) {
                    $validPrefix .= $charMatch[0];
                    $index += strlen($charMatch[0]);
                    continue;
                }

                break;
            }

            return $validPrefix !== '' ? $validPrefix : $escapedBytes;
        }, $value) ?? $value;

        $normalized = preg_replace_callback('/(?:\\\\x[0-9A-Fa-f]{2})+/i', function (array $matches): string {
            $escapedBytes = $matches[0];
            $hex = str_ireplace('\x', '', $escapedBytes);
            $bytes = hex2bin($hex);

            if ($bytes === false || preg_match('//u', $bytes) !== 1) {
                return $escapedBytes;
            }

            return $bytes;
        }, $normalized) ?? $normalized;

        return preg_replace('/\\\\x[0-9A-Fa-f]?$/i', '', $normalized) ?? $normalized;
    }

    private function stringifyRadioMetadata(mixed $value): ?string
    {
        if (is_string($value)) {
            return $value;
        }

        if (is_numeric($value)) {
            return (string) $value;
        }

        if (! is_array($value)) {
            return null;
        }

        $artist = $value['artista'] ?? $value['artist'] ?? null;
        $title = $value['musica'] ?? $value['music'] ?? $value['titulo'] ?? $value['title'] ?? null;

        if (is_scalar($artist) && is_scalar($title)) {
            return trim($artist . ' - ' . $title);
        }

        foreach (['artist_title', 'musica', 'music', 'titulo', 'title', 'nome', 'name'] as $key) {
            if (isset($value[$key]) && is_scalar($value[$key])) {
                return (string) $value[$key];
            }
        }

        return null;
    }

    private function normalizeRadioImage(mixed $value): ?string
    {
        if (is_string($value) && $value !== '') {
            return $value;
        }

        if (! is_array($value)) {
            return null;
        }

        foreach (['capa_musica', 'cover', 'capa', 'image', 'imagem', 'artwork'] as $key) {
            if (isset($value[$key]) && is_string($value[$key]) && $value[$key] !== '') {
                return $value[$key];
            }
        }

        return null;
    }

    protected function cachedFallback(): array
    {
        return Cache::get(self::CACHE_KEY, $this->fallbackData());
    }

    protected function fallbackData(): array
    {
        return [
            'status' => 'Offline',
            'listeners' => 0,
            'bitrate' => 'N/A',
            'current_song' => [
                'music' => null,
                'cover' => null,
            ],
            'next_song' => [
                'music' => null,
            ],
        ];
    }
}
