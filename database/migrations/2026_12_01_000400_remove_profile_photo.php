<?php

use App\Models\Profile;
use Illuminate\Database\Migrations\Migration;

/**
 * Photo retirée du profil pour l'instant (une photo plus professionnelle viendra) : l'accueil montre l'illustration seule.
 * Le fichier reste dans la médiathèque ; on remet une photo avec Médiathèque → « Utiliser comme portrait ».
 */
return new class extends Migration
{
    public function up(): void
    {
        Profile::query()->first()?->saveFromFront(['photo' => '']);
    }

    public function down(): void
    {
        //
    }
};
