<?php

use App\Models\Profile;
use App\Support\SeedAssets;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CV en anglais (proposé sur les pages en anglais), puis nouveaux CV de décembre 2026 (FR et EN) placés sur le profil.
 * Les anciens fichiers restent dans la médiathèque.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('profiles', 'cv_en_id')) {
            Schema::table('profiles', function (Blueprint $table) {
                $table->foreignId('cv_en_id')->nullable()->after('cv_id')->constrained('media')->nullOnDelete();
            });
        }

        $profile = Profile::query()->first();
        if (! $profile) {
            return;
        }
        $fr = SeedAssets::file('CV-Fawoziath-SALOU-FR.pdf', 'doc');
        $en = SeedAssets::file('CV-Fawoziath-SALOU-EN.pdf', 'doc');
        if ($fr !== '' && $en !== '') {
            $profile->saveFromFront(['cv' => $fr, 'cvEn' => $en]);
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('profiles', 'cv_en_id')) {
            Schema::table('profiles', function (Blueprint $table) {
                $table->dropConstrainedForeignId('cv_en_id');
            });
        }
    }
};
