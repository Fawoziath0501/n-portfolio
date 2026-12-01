<?php

namespace App\Models;

use App\Models\Concerns\Trashable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\Storage;

class Media extends Model
{
    use Trashable;

    protected $table = 'media';

    protected $fillable = ['name', 'path', 'url', 'kind', 'width', 'height', 'size'];

    protected static function booted(): void
    {
        // Le fichier n'est effacé du disque qu'à la suppression définitive.
        static::forceDeleted(function (Media $media) {
            if ($media->path) {
                Storage::disk('public')->delete([$media->path, ...\App\Support\Thumbs::paths($media)]);
            }
        });
    }

    protected function casts(): array
    {
        return ['variants' => 'array'];
    }

    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class, 'project_media');
    }

    /**
     * Retrouve (ou référence) un fichier à partir de son adresse.
     * Un fichier en corbeille est renvoyé tel quel : le lien est conservé, sans le restaurer.
     * Une adresse incomplète (saisie en cours) ne crée rien.
     */
    public static function fromUrl(?string $url): ?self
    {
        $url = trim((string) $url);
        if ($url === '') {
            return null;
        }
        if ($found = static::withTrashed()->where('url', $url)->orderBy('deleted_at')->first()) {
            return $found;
        }
        if (! filter_var($url, FILTER_VALIDATE_URL) && ! preg_match('#^/[^/]#', $url)) {
            return null;
        }

        return static::create([
            'name' => basename(parse_url($url, PHP_URL_PATH) ?: '') ?: $url,
            'url' => $url,
            'kind' => preg_match('/\.pdf($|\?)/i', $url) ? 'doc' : 'image',
        ]);
    }

    public function isUsed(): bool
    {
        return $this->projects()->exists()
            || Profile::where('photo_id', $this->id)->orWhere('cv_id', $this->id)->orWhere('cv_en_id', $this->id)->exists();
    }

    public function trashLabel(): string
    {
        return $this->name;
    }

    public function trashMeta(): string
    {
        return $this->kind === 'doc' ? 'PDF' : 'Image';
    }

    public function toFront(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'src' => $this->url,
            'kind' => $this->kind,
            'w' => $this->width,
            'h' => $this->height,
            'size' => $this->size,
            'date' => $this->created_at?->format('Y-m-d'),
        ];
    }
}
