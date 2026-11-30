<?php

namespace App\Support;

use App\Models\Activity;
use App\Models\Certification;
use App\Models\Education;
use App\Models\Experience;
use App\Models\HomeSection;
use App\Models\LegalPage;
use App\Models\Media;
use App\Models\Message;
use App\Models\Post;
use App\Models\Profile;
use App\Models\Project;
use App\Models\Service;
use App\Models\Setting;
use App\Models\SkillGroup;
use App\Models\Subscriber;
use App\Models\Testimonial;
use App\Models\UiLabel;
use Illuminate\Support\Facades\DB;

/**
 * Assemble les données de la base dans la forme attendue par les applications Vue.
 */
class Portfolio
{
    /** Collections éditables depuis l'administration (clé front => modèle). */
    public const COLLECTIONS = [
        'projects' => Project::class,
        'posts' => Post::class,
        'experiences' => Experience::class,
        'education' => Education::class,
        'services' => Service::class,
        'certifications' => Certification::class,
        'testimonials' => Testimonial::class,
        'skillGroups' => SkillGroup::class,
        'legalPages' => LegalPage::class,
    ];

    /** Éléments pouvant passer par la corbeille (clé => [modèle, libellé]). */
    public const TRASHABLE = [
        'projects' => [Project::class, 'Projet'],
        'posts' => [Post::class, 'Article'],
        'experiences' => [Experience::class, 'Expérience'],
        'education' => [Education::class, 'Formation'],
        'services' => [Service::class, 'Service'],
        'certifications' => [Certification::class, 'Certification'],
        'testimonials' => [Testimonial::class, 'Témoignage'],
        'skillGroups' => [SkillGroup::class, 'Groupe de compétences'],
        'messages' => [Message::class, 'Message'],
        'subscribers' => [Subscriber::class, 'Inscrit newsletter'],
        'legalPages' => [LegalPage::class, 'Page légale'],
        'media' => [Media::class, 'Fichier'],
    ];

    /** Durée de conservation dans la corbeille avant purge automatique. */
    public const TRASH_DAYS = 30;

    /** Réglages techniques stockés en clé / valeur. */
    public const SETTINGS = ['seo', 'settings', 'menus'];

    /** En maintenance, seuls le profil (nom, e-mail) et les textes de l'interface sont envoyés : aucun contenu publié. */
    public static function public(): array
    {
        // L'administratrice connectée voit le site malgré la maintenance (avec un bandeau) ; les visiteurs, non.
        $maintenance = self::maintenance() && ! auth()->check();
        $data = [];
        foreach (self::COLLECTIONS as $key => $model) {
            if ($maintenance) {
                $data[$key] = [];

                continue;
            }
            $q = $model::query()->ordered();
            $q = $key === 'skillGroups' ? $q->where('visible', true) : $q->published();
            // toPublic() quand il existe : pas de fichier original (photo de certificat) côté public.
            $data[$key] = $q->get()->map(fn ($m) => method_exists($m, 'toPublic') ? $m->toPublic() : $m->toFront())->values()->all();
        }
        $data['profile'] = self::profile(publicOnly: true);
        $data['home'] = self::home();
        $data['labels'] = UiLabel::dictionary();
        $data['seo'] = Setting::get('seo');
        $data['menus'] = Setting::get('menus');
        $settings = Setting::get('settings');
        $data['settings'] = [
            'siteName' => $settings['siteName'] ?? '',
            'maintenance' => $maintenance,
            'maintenancePreview' => ! $maintenance && self::maintenance(),
            'tracking' => ($settings['analytics']['provider'] ?? '') === 'local',
        ];
        $data['captcha'] = Captcha::forPublic();
        $data['thumbs'] = $maintenance ? [] : Thumbs::map();

        return $data;
    }

    /**
     * Champs longs chargés à la demande par le site public (collection => champs) : texte des articles,
     * récit des études de cas, texte des pages légales. Les listes et les cartes n'en ont pas besoin.
     */
    public const DETAILS = [
        'posts' => ['body'],
        'projects' => ['context', 'problem', 'contribution', 'solution', 'results'],
        'legalPages' => ['body'],
    ];

    /**
     * Données publiques allégées pour une page : les champs de DETAILS sont retirés, sauf pour l'élément
     * affiché ($current = [collection, id]). Un élément allégé porte « lazy » : le site charge son contenu
     * (details()) quand on l'ouvre.
     */
    public static function slim(array $data, ?array $current = null): array
    {
        foreach (self::DETAILS as $key => $fields) {
            foreach ($data[$key] ?? [] as $i => $item) {
                if ($current && $current[0] === $key && $current[1] === $item['id']) {
                    continue;
                }
                $data[$key][$i] = array_diff_key($item, array_flip($fields)) + ['lazy' => true];
            }
        }

        return $data;
    }

    /** Contenu long d'un élément publié (voir DETAILS) ; null s'il n'existe pas, n'est pas publié ou si le site est en maintenance. */
    public static function details(string $key, int $id): ?array
    {
        if (! isset(self::DETAILS[$key]) || (self::maintenance() && ! auth()->check())) {
            return null;
        }
        $model = self::COLLECTIONS[$key]::query()->published()->find($id);
        if (! $model) {
            return null;
        }
        $item = method_exists($model, 'toPublic') ? $model->toPublic() : $model->toFront();

        return array_intersect_key($item, array_flip(self::DETAILS[$key]));
    }

    public static function admin(): array
    {
        $data = [];
        foreach (self::COLLECTIONS as $key => $model) {
            $data[$key] = $model::query()->ordered()->get()->map->toFront()->values()->all();
        }
        $data['profile'] = self::profile();
        $data['home'] = self::home();
        foreach (self::SETTINGS as $key) {
            $data[$key] = Setting::get($key);
        }
        $data['messages'] = Message::with('replies')->latest()->get()->map->toFront()->all();
        $data['mail'] = MailSettings::forAdmin();
        $data['captcha'] = Captcha::forAdmin();
        $data['logErrors'] = \App\Http\Controllers\Admin\LogController::recentErrors();
        $data['subscribers'] = Subscriber::latest()->get()->map->toFront()->all();
        $data['media'] = Media::latest()->get()->map->toFront()->all();
        $data['activity'] = Activity::latest('id')->limit(30)->get()
            ->map(fn ($a) => ['ts' => $a->created_at->getTimestampMs(), 'msg' => $a->msg])->all();
        $data['labels'] = UiLabel::forAdmin();
        $data['trashCount'] = self::trashCount();

        return $data;
    }

    public static function profile(bool $publicOnly = false): array
    {
        $profile = Profile::current()->toFront();
        if ($publicOnly) {
            $profile['socials'] = array_values(array_filter($profile['socials'], fn ($s) => $s['visible'] && $s['url']));
        }

        return $profile;
    }

    public static function home(): array
    {
        $p = Profile::query()->first(['cta_primary', 'cta_secondary']);

        return [
            'ctaPrimary' => $p?->cta_primary ?? [],
            'ctaSecondary' => $p?->cta_secondary ?? [],
            'sections' => HomeSection::orderBy('position')->get()->map->toFront()->all(),
        ];
    }

    /** Enregistre les CTA et l'ordre / l'affichage des sections de l'accueil. */
    public static function saveHome(array $home): void
    {
        DB::transaction(function () use ($home) {
            Profile::query()->first()?->update(array_filter([
                'cta_primary' => $home['ctaPrimary'] ?? null,
                'cta_secondary' => $home['ctaSecondary'] ?? null,
            ]));
            foreach (array_values($home['sections'] ?? []) as $i => $s) {
                HomeSection::updateOrCreate(['type' => $s['type']], ['enabled' => (bool) $s['enabled'], 'position' => $i]);
            }
        });
    }

    public static function maintenance(): bool
    {
        return (bool) (Setting::get('settings')['maintenance'] ?? false);
    }

    public static function trashCount(): int
    {
        return collect(self::TRASHABLE)->sum(fn ($t) => $t[0]::onlyTrashed()->count());
    }

    /** Traduction d'un champ { fr, en } (ou chaîne simple). */
    public static function tx(mixed $v, string $lang = 'fr'): string
    {
        if (is_array($v)) {
            return (string) (($v[$lang] ?? '') ?: ($v['fr'] ?? '') ?: ($v['en'] ?? ''));
        }

        return (string) ($v ?? '');
    }
}
