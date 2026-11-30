<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Setting;
use Tests\TestCase;

/** Données intégrées aux pages : seul l'élément affiché arrive avec son contenu long, les autres le chargent à la demande. */
class SlimSiteDataTest extends TestCase
{
    private function embedded(string $url): array
    {
        $html = $this->get($url)->assertOk()->getContent();
        preg_match('/window\.__SITE__ = (.*?);<\/script>/s', $html, $m);

        return json_decode($m[1], true);
    }

    public function test_only_the_displayed_project_keeps_its_case_study(): void
    {
        $data = $this->embedded('/fr/projets/presentia');
        $projects = collect($data['projects'])->keyBy('slug');

        $this->assertArrayHasKey('solution', $projects['presentia']);
        $this->assertArrayNotHasKey('lazy', $projects['presentia']);
        $other = $projects->first(fn ($p) => $p['slug'] !== 'presentia');
        $this->assertTrue($other['lazy']);
        $this->assertArrayNotHasKey('solution', $other);
        $this->assertArrayHasKey('summary', $other);
    }

    public function test_list_pages_carry_no_long_content(): void
    {
        $data = $this->embedded('/fr');

        foreach (['posts' => 'body', 'projects' => 'context', 'legalPages' => 'body'] as $key => $field) {
            foreach ($data[$key] as $item) {
                $this->assertArrayNotHasKey($field, $item);
            }
        }
    }

    public function test_details_endpoint_returns_long_fields_of_published_items_only(): void
    {
        $project = Project::where('slug', 'presentia')->firstOrFail();

        $this->getJson('/api/site/projects/'.$project->id)->assertOk()
            ->assertJsonStructure(['context', 'problem', 'contribution', 'solution', 'results'])
            ->assertJsonMissingPath('title');

        $project->update(['published' => false]);
        $this->getJson('/api/site/projects/'.$project->id)->assertNotFound();
        $this->getJson('/api/site/messages/1')->assertNotFound();
    }

    public function test_details_are_hidden_during_maintenance(): void
    {
        $project = Project::where('slug', 'presentia')->firstOrFail();
        Setting::put('settings', ['maintenance' => true] + Setting::get('settings'));

        $this->getJson('/api/site/projects/'.$project->id)->assertNotFound();
    }
}
