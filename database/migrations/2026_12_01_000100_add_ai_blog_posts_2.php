<?php

use App\Models\Post;
use App\Models\Profile;
use App\Support\SeedAssets;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Quatre articles sur l’IA (injection de prompt, coût et latence des API, IA en local, évaluation d’un LLM) : ajoutés depuis
 * les données de départ s'ils n'y sont pas encore (reconnus par leur adresse), sans toucher aux articles existants,
 * puis couverture livrée (assets/posts/{slug}.jpg) pour les articles qui n'en ont pas.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Profile::query()->exists()) {
            return;
        }
        $posts = json_decode(file_get_contents(database_path('seeders/data/portfolio.json')), true)['posts'] ?? [];

        DB::transaction(function () use ($posts) {
            $next = (int) Post::withTrashed()->max('position') + 1;
            foreach ($posts as $item) {
                $slug = $item['slug'] ?? Str::slug($item['title']['fr'] ?? '');
                if ($slug === '' || Post::withTrashed()->where('slug', $slug)->exists()) {
                    continue;
                }
                unset($item['id']);
                (new Post)->saveFromFront($item + ['position' => $next++]);
            }
        });

        foreach (glob(database_path('seeders/assets/posts/*.jpg')) ?: [] as $file) {
            $post = Post::withTrashed()->firstWhere('slug', basename($file, '.jpg'));
            if ($post && ! $post->cover_id && ($url = SeedAssets::file('posts/'.basename($file), 'image')) !== '') {
                $post->saveFromFront(['cover' => $url]);
            }
        }
    }

    public function down(): void
    {
        //
    }
};
