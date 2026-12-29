<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;

class OptimizeUserAvatars extends Command
{
    protected $signature = 'images:optimize-avatars
        {--width=480 : Largura maxima em pixels para os avatares}
        {--dry-run : Apenas simula e mostra o que seria redimensionado}';

    protected $description = 'Redimensiona avatares antigos em storage/app/public/images/users para a largura maxima definida.';

    public function handle(): int
    {
        $maxWidth = (int) $this->option('width');
        $dryRun = (bool) $this->option('dry-run');

        if ($maxWidth <= 0) {
            $this->error('A largura maxima deve ser um numero positivo.');

            return self::FAILURE;
        }

        $disk = Storage::disk('public');
        $files = $disk->files('images/users');

        if (empty($files)) {
            $this->info('Nenhum arquivo encontrado em images/users.');

            return self::SUCCESS;
        }

        $manager = new ImageManager(new Driver());

        $resized = 0;
        $skipped = 0;
        $failed = 0;
        $bytesSaved = 0;

        foreach ($files as $path) {
            try {
                $fullPath = $disk->path($path);
                $originalSize = $disk->size($path);

                $image = $manager->read($fullPath);
                $width = $image->width();
                $height = $image->height();

                if ($width <= $maxWidth) {
                    $skipped++;
                    continue;
                }

                if ($dryRun) {
                    $this->line("[dry-run] {$path}: {$width}x{$height} -> max width {$maxWidth}px");
                    $resized++;
                    continue;
                }

                $encoded = (string) $image
                    ->scaleDown(width: $maxWidth)
                    ->toWebp(78);

                $disk->put($path, $encoded);

                $newSize = strlen($encoded);
                $diff = $originalSize - $newSize;
                $bytesSaved += max(0, $diff);

                $this->line(sprintf(
                    'Otimizado: %s (%dx%d -> %dx%d | %.1f KiB -> %.1f KiB)',
                    $path,
                    $width,
                    $height,
                    $image->width(),
                    $image->height(),
                    $originalSize / 1024,
                    $newSize / 1024,
                ));

                $resized++;
            } catch (\Throwable $e) {
                $failed++;
                $this->warn("Falha ao processar {$path}: {$e->getMessage()}");
            }
        }

        $this->newLine();
        $this->info(sprintf(
            'Concluido: %d %s, %d ignorado(s), %d falha(s)%s.',
            $resized,
            $dryRun ? 'para otimizar' : 'otimizado(s)',
            $skipped,
            $failed,
            $dryRun ? '' : sprintf(', %.1f KiB economizados', $bytesSaved / 1024),
        ));

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
