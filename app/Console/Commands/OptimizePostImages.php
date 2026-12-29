<?php

namespace App\Console\Commands;

use App\Models\Post;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;

class OptimizePostImages extends Command
{
    protected $signature = 'posts:optimize-images
        {--image-width=480 : Largura maxima em pixels para imagens de destaque (image)}
        {--cover-width=1200 : Largura maxima em pixels para capas (cover)}
        {--dry-run : Apenas simula e mostra o que seria movido/redimensionado}';

    protected $description = 'Separa imagens de posts em images/posts/images e images/posts/covers e redimensiona conforme o contexto.';

    public function handle(): int
    {
        $imageWidth = (int) $this->option('image-width');
        $coverWidth = (int) $this->option('cover-width');
        $dryRun = (bool) $this->option('dry-run');

        if ($imageWidth <= 0 || $coverWidth <= 0) {
            $this->error('As larguras maximas devem ser numeros positivos.');

            return self::FAILURE;
        }

        $disk = Storage::disk('public');
        $manager = new ImageManager(new Driver());

        $processed = 0;
        $skipped = 0;
        $failed = 0;
        $bytesSaved = 0;

        Post::query()
            ->select(['id', 'image', 'cover'])
            ->chunkById(100, function ($posts) use (
                $disk,
                $manager,
                $imageWidth,
                $coverWidth,
                $dryRun,
                &$processed,
                &$skipped,
                &$failed,
                &$bytesSaved,
            ) {
                foreach ($posts as $post) {
                    $dirty = false;

                    foreach ([
                        'image' => ['folder' => 'images/posts/images', 'maxWidth' => $imageWidth],
                        'cover' => ['folder' => 'images/posts/covers', 'maxWidth' => $coverWidth],
                    ] as $field => $config) {
                        $currentUrl = $post->{$field};

                        if (! is_string($currentUrl) || ! str_starts_with($currentUrl, '/storage/images/posts/')) {
                            $skipped++;
                            continue;
                        }

                        $relativePath = ltrim(str_replace('/storage/', '', $currentUrl), '/');

                        if (! $disk->exists($relativePath)) {
                            $this->warn("Post #{$post->id} ({$field}): arquivo nao encontrado ({$relativePath}).");
                            $skipped++;
                            continue;
                        }

                        $filename = basename($relativePath);
                        $targetPath = $config['folder'] . '/' . $filename;
                        $needsMove = $relativePath !== $targetPath;

                        try {
                            $fullPath = $disk->path($relativePath);
                            $originalSize = $disk->size($relativePath);

                            $image = $manager->read($fullPath);
                            $width = $image->width();
                            $height = $image->height();
                            $needsResize = $width > $config['maxWidth'];

                            if (! $needsMove && ! $needsResize) {
                                $skipped++;
                                continue;
                            }

                            if ($dryRun) {
                                $actions = [];
                                if ($needsMove) {
                                    $actions[] = "mover -> {$targetPath}";
                                }
                                if ($needsResize) {
                                    $actions[] = "redimensionar {$width}x{$height} -> max {$config['maxWidth']}px";
                                }
                                $this->line("[dry-run] Post #{$post->id} ({$field}): " . implode(' | ', $actions));
                                $processed++;
                                continue;
                            }

                            if ($needsResize) {
                                $encoded = (string) $image
                                    ->scaleDown(width: $config['maxWidth'])
                                    ->toWebp(78);

                                $disk->put($targetPath, $encoded);

                                if ($needsMove) {
                                    $disk->delete($relativePath);
                                }

                                $newSize = strlen($encoded);
                                $bytesSaved += max(0, $originalSize - $newSize);

                                $this->line(sprintf(
                                    'Post #%d (%s): %s (%dx%d -> %dx%d | %.1f KiB -> %.1f KiB)',
                                    $post->id,
                                    $field,
                                    $targetPath,
                                    $width,
                                    $height,
                                    $image->width(),
                                    $image->height(),
                                    $originalSize / 1024,
                                    $newSize / 1024,
                                ));
                            } else {
                                $disk->move($relativePath, $targetPath);
                                $this->line("Post #{$post->id} ({$field}): movido -> {$targetPath}");
                            }

                            if ($needsMove) {
                                $post->{$field} = '/storage/' . $targetPath;
                                $dirty = true;
                            }

                            $processed++;
                        } catch (\Throwable $e) {
                            $failed++;
                            $this->warn("Post #{$post->id} ({$field}) falhou: {$e->getMessage()}");
                        }
                    }

                    if (! $dryRun && $dirty) {
                        $post->saveQuietly();
                    }
                }
            });

        $this->newLine();
        $this->info(sprintf(
            'Concluido: %d %s, %d ignorado(s), %d falha(s)%s.',
            $processed,
            $dryRun ? 'para processar' : 'processado(s)',
            $skipped,
            $failed,
            $dryRun ? '' : sprintf(', %.1f KiB economizados', $bytesSaved / 1024),
        ));

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
