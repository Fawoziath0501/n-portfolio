<?php

use App\Models\Post;
use App\Models\Profile;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Ajoute aux sites installés les articles des données de départ qui n'y sont pas encore (reconnus par leur adresse),
 * sans modifier les articles existants, leurs compteurs de lecture ni leur envoi à la newsletter.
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
    }

    public function down(): void
    {
        //
    }
};
