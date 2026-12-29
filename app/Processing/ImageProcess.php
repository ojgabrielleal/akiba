<?php

namespace App\Processing;

use Intervention\Image\Drivers\Gd\Driver;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\ImageManager;

class ImageProcess
{
    private const DISK = 'public';

    public function store(
        string $folder,
        ?UploadedFile $image,
        ?string $oldImage = null,
        int $maxWidth = 1200,
    ): string {
        if (! $image) {
            return $oldImage ?? '';
        }

        if ($oldImage) {
            $this->delete($oldImage);
        }

        $folder = 'images/' . trim($folder, '/');

        $manager = new ImageManager(new Driver());
        $imageContent = $manager->read($image)
            ->scaleDown(width: $maxWidth)
            ->toWebp(78);

        $name = (string) Str::uuid() . '.' . 'webp';
        $path = $folder . '/' . $name;

        Storage::disk(self::DISK)->put($path, (string) $imageContent);

        return '/storage/' . $path;
    }

    public function delete(string $imagePath): bool
    {
        if (! str_starts_with($imagePath, '/storage/')) {
            return false;
        }

        $filePath = str_replace('/storage/', '', $imagePath);

        if (Storage::disk(self::DISK)->exists($filePath)) {
            return Storage::disk(self::DISK)->delete($filePath);
        }

        return false;
    }
}
