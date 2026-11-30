<?php

use App\Models\Media;
use App\Support\ImageFit;
use App\Support\Thumbs;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Storage;

/**
 * Images déjà importées au-delà de ImageFit::MAX px (photo de 8000 × 6000 px du 30/11, qui a fait échouer
 * l'import) : réduites comme le sont désormais les nouveaux imports, puis versions allégées recalculées.
 */
return new class extends Migration
{
    public function up(): void
    {
        $disk = Storage::disk('public');
        foreach (Media::query()->where('kind', 'image')->get() as $media) {
            if (! $media->path || ! $disk->exists($media->path) || max((int) $media->width, (int) $media->height) <= ImageFit::MAX) {
                continue;
            }
            $size = ImageFit::fit($disk->path($media->path));
            if (! $size) {
                continue;
            }
            $media->forceFill(['width' => $size[0], 'height' => $size[1], 'size' => $disk->size($media->path)])->saveQuietly();
            Thumbs::make($media);
        }
    }

    public function down(): void
    {
        //
    }
};
