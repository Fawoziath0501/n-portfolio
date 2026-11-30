<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\Media;
use App\Support\ImageFit;
use App\Support\Portfolio;
use App\Support\Thumbs;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class MediaController extends Controller
{
    public function upload(Request $request)
    {
        $request->validate([
            'files' => 'required|array|max:20',
            'files.*' => 'file|mimes:jpg,jpeg,png,webp,gif,pdf|max:8192',
        ]);

        // Images géantes (photos de 8000 × 6000 px…) réduites à ImageFit::MAX px avant tout traitement ;
        // celles qu'on ne peut pas réduire sans risque sont refusées avec un message, pas une erreur serveur.
        $disk = Storage::disk('public');
        $created = [];
        foreach ($request->file('files') as $file) {
            $isDoc = strtolower($file->getClientOriginalExtension()) === 'pdf';
            $path = $file->store('media', 'public');
            [$w, $h] = [0, 0];
            if (! $isDoc) {
                $size = ImageFit::fit($disk->path($path));
                if ($size === null) {
                    [$ow, $oh] = @getimagesize($disk->path($path)) ?: [0, 0];
                    $disk->delete($path);
                    if ($created) {
                        Activity::log(count($created).' fichier(s) importé(s)');
                    }

                    throw ValidationException::withMessages(['files' => '« '.$file->getClientOriginalName().' » est trop grande ('.$ow.' × '.$oh.' px) : '
                        .'réduisez-la à '.ImageFit::MAX.' px de côté au maximum, puis importez-la de nouveau.'
                        .($created ? ' Les fichiers précédents ont bien été importés.' : '')]);
                }
                [$w, $h] = $size;
            }
            $media = Media::create([
                'name' => $file->getClientOriginalName(),
                'path' => $path,
                // Adresse relative : indépendante du domaine (APP_URL, local, production).
                'url' => '/storage/'.$path,
                'kind' => $isDoc ? 'doc' : 'image',
                'width' => $w,
                'height' => $h,
                'size' => $disk->size($path),
            ]);
            Thumbs::make($media); // versions allégées pour le site (WebP 480 et 960 px)
            $created[] = $media->toFront();
        }
        Activity::log(count($created).' fichier(s) importé(s)');

        return response()->json($created, 201);
    }

    public function addUrl(Request $request)
    {
        $request->validate(['url' => 'required|url|max:500']);
        $media = Media::fromUrl($request->input('url'));
        Activity::log('Fichier ajouté');

        return response()->json($media->toFront(), 201);
    }

    /** Fichier placé dans la corbeille ; il n'est effacé du disque qu'à la suppression définitive. */
    public function destroy(Media $media)
    {
        $media->delete();
        Activity::log('Fichier placé dans la corbeille');

        return response()->json(['trashCount' => Portfolio::trashCount()]);
    }
}
