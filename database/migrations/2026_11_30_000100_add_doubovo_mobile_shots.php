<?php

use App\Models\Project;
use App\Support\SeedAssets;
use Illuminate\Database\Migrations\Migration;

/**
 * Ajoute au projet Doubovo des sites installés les captures de l'application livreur (doubovo-2, doubovo-3),
 * à la suite des images déjà en place. Les images ajoutées depuis l'administration sont conservées.
 */
return new class extends Migration
{
    public function up(): void
    {
        $project = Project::firstWhere('slug', 'doubovo');
        if (! $project) {
            return;
        }
        $current = $project->images->pluck('url')->all();
        $shots = array_filter([
            SeedAssets::file('projects/doubovo-2.jpg', 'image'),
            SeedAssets::file('projects/doubovo-3.jpg', 'image'),
        ]);
        $project->saveFromFront(['images' => array_values(array_unique([...$current, ...$shots]))]);
    }

    public function down(): void
    {
        //
    }
};
