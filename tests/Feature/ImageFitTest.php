<?php

namespace Tests\Feature;

use App\Models\Media;
use App\Support\ImageFit;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Images trop grandes pour le web : réduites à l'import (l'import d'une photo de 8000 × 6000 px faisait tomber PHP). */
class ImageFitTest extends TestCase
{
    public function test_large_upload_is_reduced_and_gets_variants(): void
    {
        Storage::fake('public');

        $this->admin()->post('/api/admin/media', ['files' => [UploadedFile::fake()->image('grande.jpg', 3200, 1800)]], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('0.w', ImageFit::MAX)
            ->assertJsonPath('0.h', 1440);

        $media = Media::latest('id')->first();
        [$w, $h] = getimagesize(Storage::disk('public')->path($media->path));
        $this->assertSame([ImageFit::MAX, 1440], [$w, $h]);
        $this->assertSame(Storage::disk('public')->size($media->path), $media->size);
        $this->assertArrayHasKey(960, (array) $media->variants);
    }

    public function test_small_upload_is_left_untouched(): void
    {
        Storage::fake('public');

        $this->admin()->post('/api/admin/media', ['files' => [UploadedFile::fake()->image('petite.png', 800, 600)]], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('0.w', 800)->assertJsonPath('0.h', 600);
    }

    public function test_safety_limit_for_in_memory_processing(): void
    {
        $this->assertTrue(ImageFit::safe(4000, 3000));
        $this->assertFalse(ImageFit::safe(8000, 6000));
    }
}
