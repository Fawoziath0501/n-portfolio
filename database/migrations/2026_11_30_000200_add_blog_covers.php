<?php

use App\Models\Post;
use App\Support\SeedAssets;
use Illuminate\Database\Migrations\Migration;

/**
 * Couvertures des articles du blog (database/seeders/assets/posts/{slug}.jpg, 1200 × 630, sans texte :
 * valables en français et en anglais). Seuls les articles encore sans couverture en reçoivent une ;
 * une couverture choisie depuis l'administration est conservée.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (glob(database_path('seeders/assets/posts/*.jpg')) ?: [] as $file) {
            $post = Post::withTrashed()->firstWhere('slug', basename($file, '.jpg'));
            if (! $post || $post->cover_id) {
                continue;
            }
            $url = SeedAssets::file('posts/'.basename($file), 'image');
            if ($url !== '') {
                $post->saveFromFront(['cover' => $url]);
            }
        }
    }

    public function down(): void
    {
        //
    }
};
