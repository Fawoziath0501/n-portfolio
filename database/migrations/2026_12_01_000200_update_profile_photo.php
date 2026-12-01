<?php

use App\Models\Profile;
use App\Support\SeedAssets;
use Illuminate\Database\Migrations\Migration;

/**
 * Nouvelle photo de profil (décembre 2026) : ajoutée à la médiathèque et placée sur le profil.
 * L'ancienne photo reste dans la médiathèque.
 */
return new class extends Migration
{
    public function up(): void
    {
        $profile = Profile::query()->first();
        if (! $profile || ($url = SeedAssets::file('portrait-fawoziath-salou-2026-12.jpg', 'image')) === '') {
            return;
        }
        $profile->saveFromFront(['photo' => $url]);
    }

    public function down(): void
    {
        //
    }
};
