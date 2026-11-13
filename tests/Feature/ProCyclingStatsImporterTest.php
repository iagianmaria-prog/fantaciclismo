<?php

namespace Tests\Feature;

use App\Filament\Resources\RaceResource\Pages\ManageRaceResults;
use App\Models\Race;
use App\Models\RaceResult;
use App\Models\Rider;
use App\Models\RiderCategory;
use App\Models\User;
use App\Services\ProCyclingStatsImporter;
use Database\Seeders\RaceCreditRuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class ProCyclingStatsImporterTest extends TestCase
{
    use RefreshDatabase;

    private ProCyclingStatsImporter $importer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->importer = new ProCyclingStatsImporter();
    }

    private function fixture(): string
    {
        return file_get_contents(base_path('tests/Fixtures/pcs_result.html'));
    }

    private function makeRider(string $name): Rider
    {
        $category = RiderCategory::firstOrCreate(['name' => 'GC']);

        return Rider::create([
            'name' => $name,
            'rider_category_id' => $category->id,
            'initial_value' => 10,
        ]);
    }

    public function test_parse_html_reads_first_results_table_and_skips_dnf(): void
    {
        $rows = $this->importer->parseHtml($this->fixture());

        $this->assertCount(4, $rows);
        $this->assertSame(['position' => 1, 'name' => 'POGAČAR Tadej'], $rows[0]);
        $this->assertSame(['position' => 2, 'name' => 'VAN DER POEL Mathieu'], $rows[1]);
        $this->assertNotContains('EVENEPOEL Remco', array_column($rows, 'name'));
    }

    public function test_parse_text_from_browser_copy(): void
    {
        $text = "Rnk\tBIB\tRider\tTeam\tTime\n"
            . "1\t1\tPOGAČAR Tadej\tUAE Team Emirates\t6:22:41\n"
            . "2\t11\tVAN DER POEL Mathieu\tAlpecin-Deceuninck\t,,\n"
            . "DNF\t41\tEVENEPOEL Remco\tRed Bull\t\n";

        $rows = $this->importer->parseText($text);

        $this->assertSame([
            ['position' => 1, 'name' => 'POGAČAR Tadej'],
            ['position' => 2, 'name' => 'VAN DER POEL Mathieu'],
        ], $rows);
    }

    public function test_parse_text_plain_lines(): void
    {
        $rows = $this->importer->parseText("1 Pogacar Tadej\n2. Philipsen Jasper\n");

        $this->assertSame([1, 2], array_column($rows, 'position'));
        $this->assertSame('Pogacar Tadej', $rows[0]['name']);
    }

    public function test_match_riders_ignores_accents_case_and_word_order(): void
    {
        $pogacar = $this->makeRider('Pogacar Tadej');
        $vdp = $this->makeRider('Van der Poel Mathieu');

        $matched = $this->importer->matchRiders([
            ['position' => 1, 'name' => 'POGAČAR Tadej'],
            ['position' => 2, 'name' => 'Mathieu VAN DER POEL'],
            ['position' => 3, 'name' => 'NOT IN League'],
        ]);

        $this->assertSame($pogacar->id, $matched[0]['rider_id']);
        $this->assertSame($vdp->id, $matched[1]['rider_id']);
        $this->assertNull($matched[2]['rider_id']);
    }

    public function test_match_riders_falls_back_to_subset_of_words(): void
    {
        $pidcock = $this->makeRider('Pidcock Thomas');

        $matched = $this->importer->matchRiders([
            ['position' => 4, 'name' => 'PIDCOCK Thomas Q36.5 Pro Cycling'],
        ]);

        $this->assertSame($pidcock->id, $matched[0]['rider_id']);
    }

    public function test_fetch_rejects_other_hosts(): void
    {
        $this->expectException(RuntimeException::class);
        $this->importer->fetch('https://example.com/race/milano-sanremo/2026/result');
    }

    public function test_fetch_returns_page_body(): void
    {
        Http::fake(['www.procyclingstats.com/*' => Http::response($this->fixture(), 200)]);

        $html = $this->importer->fetch('https://www.procyclingstats.com/race/milano-sanremo/2026/result');

        $this->assertCount(4, $this->importer->parseHtml($html));
    }

    public function test_fetch_reports_block_with_readable_message(): void
    {
        Http::fake(['www.procyclingstats.com/*' => Http::response('blocked', 403)]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Incolla testo');
        $this->importer->fetch('https://www.procyclingstats.com/race/milano-sanremo/2026/result');
    }

    public function test_admin_page_imports_pasted_results_with_credits(): void
    {
        $this->seed(RaceCreditRuleSeeder::class);
        $admin = User::factory()->create(['email' => config('app.admin_email')]);
        $pogacar = $this->makeRider('Pogacar Tadej');
        $race = Race::create([
            'name' => 'Milano-Sanremo',
            'date' => now(),
            'type' => 'classica',
            'lineup_size' => 3,
            'status' => 'in_progress',
        ]);

        Livewire::actingAs($admin)
            ->test(ManageRaceResults::class, ['record' => $race->id])
            ->set('pcsText', "1\t1\tPOGAČAR Tadej\tUAE\n2\t11\tSOMEONE Else\tTeam\n")
            ->call('loadFromText')
            ->assertSet('preview.0.rider_id', $pogacar->id)
            ->assertSet('preview.1.rider_id', null)
            ->call('confirmImport')
            ->assertSet('preview', []);

        $result = RaceResult::where('race_id', $race->id)->sole();
        $this->assertSame($pogacar->id, $result->rider_id);
        $this->assertSame(1, $result->position);
        $this->assertSame(100, $result->credits_earned);
    }

    public function test_credits_follow_race_type_rules(): void
    {
        $this->seed(RaceCreditRuleSeeder::class);

        $this->assertSame(100, RaceResult::calculateCredits('classica', 1));
        $this->assertSame(50, RaceResult::calculateCredits('tappa', 1));
        $this->assertSame(0, RaceResult::calculateCredits('classica', 99));
    }
}
