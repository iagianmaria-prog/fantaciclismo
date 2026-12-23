<?php

namespace Tests\Feature;

use App\Filament\Resources\RaceCreditRuleResource\Pages\CreateRaceCreditRule;
use App\Filament\Resources\RaceCreditRuleResource\Pages\EditRaceCreditRule;
use App\Filament\Resources\RaceCreditRuleResource\Pages\ListRaceCreditRules;
use App\Filament\Resources\RaceResource\Pages\CreateRace;
use App\Filament\Resources\RaceResource\Pages\ListRaces;
use App\Filament\Resources\RaceResource\Pages\ManageRaceResults;
use App\Models\Race;
use App\Models\RaceCreditRule;
use App\Models\RaceResult;
use App\Models\Rider;
use App\Models\RiderCategory;
use App\Models\User;
use Database\Seeders\RaceCreditRuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class RaceCreditRulesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RaceCreditRuleSeeder::class);
        $this->admin = User::factory()->create(['email' => config('app.admin_email')]);
    }

    private function makeRace(string $type, ?float $importance = null): Race
    {
        $data = [
            'name' => 'Gara test',
            'date' => now(),
            'type' => $type,
            'lineup_size' => 3,
            'status' => 'in_progress',
        ];

        if ($importance !== null) {
            $data['importance'] = $importance;
        }

        return Race::create($data)->refresh();
    }

    public function test_importance_multiplies_the_base_table(): void
    {
        $this->assertSame(150, $this->makeRace('classica', 1.5)->creditsForPosition(1));
        $this->assertSame(100, $this->makeRace('classica', 1)->creditsForPosition(1));
        $this->assertSame(35, $this->makeRace('classica', 0.5)->creditsForPosition(3));
        $this->assertSame(300, $this->makeRace('classica', 3)->creditsForPosition(1));
        $this->assertSame(0, $this->makeRace('classica', 1.5)->creditsForPosition(99));
    }

    public function test_new_races_default_to_importance_one(): void
    {
        $race = $this->makeRace('tappa');

        $this->assertSame(1.0, $race->importance);
        $this->assertSame(50, $race->creditsForPosition(1));
    }

    public function test_import_preview_applies_importance(): void
    {
        $rider = Rider::create([
            'name' => 'Pogacar Tadej',
            'rider_category_id' => RiderCategory::create(['name' => 'GC'])->id,
            'initial_value' => 100,
        ]);
        $race = $this->makeRace('classica', 1.5);

        Livewire::actingAs($this->admin)
            ->test(ManageRaceResults::class, ['record' => $race->id])
            ->set('pcsText', "1\t1\tPOGAČAR Tadej\tUAE\n")
            ->call('loadFromText')
            ->assertSet('preview.0.credits', 150)
            ->call('confirmImport');

        $this->assertSame(150, RaceResult::where('race_id', $race->id)->where('rider_id', $rider->id)->value('credits_earned'));
    }

    public function test_race_form_accepts_minor_race_importance(): void
    {
        Livewire::actingAs($this->admin)
            ->test(CreateRace::class)
            ->fillForm([
                'name' => 'Gara minore',
                'date' => now()->toDateString(),
                'type' => 'classica',
                'importance' => 0.5,
                'lineup_size' => 9,
                'status' => 'upcoming',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame(0.5, Race::where('name', 'Gara minore')->sole()->importance);
    }

    public function test_race_form_saves_importance(): void
    {
        Livewire::actingAs($this->admin)
            ->test(CreateRace::class)
            ->fillForm([
                'name' => 'Giro delle Fiandre',
                'date' => now()->toDateString(),
                'type' => 'classica',
                'importance' => 1.5,
                'lineup_size' => 9,
                'status' => 'upcoming',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $race = Race::where('name', 'Giro delle Fiandre')->sole();
        $this->assertSame(1.5, $race->importance);

        Livewire::actingAs($this->admin)
            ->test(ListRaces::class)
            ->assertCanSeeTableRecords([$race])
            ->assertSee('×1,5');
    }

    public function test_race_form_rejects_importance_outside_half_to_three(): void
    {
        foreach ([0.4, 3.5] as $importance) {
            Livewire::actingAs($this->admin)
                ->test(CreateRace::class)
                ->fillForm([
                    'name' => "Gara {$importance}",
                    'date' => now()->toDateString(),
                    'type' => 'classica',
                    'importance' => $importance,
                    'lineup_size' => 9,
                    'status' => 'upcoming',
                ])
                ->call('create')
                ->assertHasFormErrors(['importance']);
        }

        $this->assertSame(0, Race::count());
    }

    public function test_out_of_range_importance_is_clamped_by_migration(): void
    {
        $low = $this->makeRace('classica', 0.2);
        $high = $this->makeRace('classica', 4);
        $minor = $this->makeRace('classica', 0.5);

        $migration = require database_path('migrations/2026_12_23_000000_clamp_race_importance_to_range.php');
        $migration->up();

        $this->assertSame(0.5, $low->fresh()->importance);
        $this->assertSame(3.0, $high->fresh()->importance);
        $this->assertSame(0.5, $minor->fresh()->importance);
    }

    public function test_admin_can_list_and_edit_rules(): void
    {
        $rule = RaceCreditRule::where('race_type', 'classica')->where('position', 1)->sole();

        Livewire::actingAs($this->admin)
            ->test(ListRaceCreditRules::class)
            ->assertCanSeeTableRecords([$rule]);

        Livewire::actingAs($this->admin)
            ->test(EditRaceCreditRule::class, ['record' => $rule->id])
            ->fillForm(['credits' => 120])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(120, $rule->fresh()->credits);
        $this->assertSame(120, $this->makeRace('classica', 1)->creditsForPosition(1));
    }

    public function test_admin_can_add_a_position_but_not_a_duplicate(): void
    {
        Livewire::actingAs($this->admin)
            ->test(CreateRaceCreditRule::class)
            ->fillForm(['race_type' => 'classica', 'position' => 21, 'credits' => 4])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame(4, $this->makeRace('classica', 1)->creditsForPosition(21));

        Livewire::actingAs($this->admin)
            ->test(CreateRaceCreditRule::class)
            ->fillForm(['race_type' => 'classica', 'position' => 1, 'credits' => 999])
            ->call('create')
            ->assertHasFormErrors(['position' => 'unique']);

        // La stessa posizione su un altro tipo di gara è permessa
        Livewire::actingAs($this->admin)
            ->test(CreateRaceCreditRule::class)
            ->fillForm(['race_type' => 'cronometro', 'position' => 11, 'credits' => 10])
            ->call('create')
            ->assertHasNoFormErrors();
    }

    public function test_restore_defaults_resets_edited_values(): void
    {
        RaceCreditRule::where('race_type', 'classica')->where('position', 1)->update(['credits' => 1]);

        Livewire::actingAs($this->admin)
            ->test(ListRaceCreditRules::class)
            ->callAction('restoreDefaults');

        $this->assertSame(100, $this->makeRace('classica', 1)->creditsForPosition(1));
    }
}
