<?php

namespace Tests\Feature;

use App\Filament\Pages\LeagueManagement;
use App\Filament\Resources\RaceResource\Pages\ManageRaceResults;
use App\Filament\Resources\StageRaceResource\Pages\CreateStageRace;
use App\Filament\Resources\StageRaceResource\Pages\EditStageRace;
use App\Filament\Resources\StageRaceResource\RelationManagers\RacesRelationManager;
use App\Models\PlayerTeam;
use App\Models\Race;
use App\Models\RaceBonus;
use App\Models\RaceResult;
use App\Models\Rider;
use App\Models\RiderCategory;
use App\Models\StageRace;
use App\Models\User;
use Database\Seeders\RaceCreditRuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class StageRaceTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $player;
    private PlayerTeam $team;
    private Rider $pogacar;
    private Rider $vingegaard;
    private StageRace $tour;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RaceCreditRuleSeeder::class);

        $this->admin = User::factory()->create(['email' => config('app.admin_email')]);
        $this->player = User::factory()->create();
        $this->team = PlayerTeam::create(['user_id' => $this->player->id, 'name' => 'Team Rocket', 'balance' => 500]);

        $category = RiderCategory::create(['name' => 'GC']);
        $this->pogacar = Rider::create(['name' => 'Pogacar Tadej', 'rider_category_id' => $category->id, 'initial_value' => 100, 'player_team_id' => $this->team->id]);
        $this->vingegaard = Rider::create(['name' => 'Vingegaard Jonas', 'rider_category_id' => $category->id, 'initial_value' => 90, 'player_team_id' => $this->team->id]);

        $this->tour = StageRace::create([
            'name' => 'Tour de France 2027',
            'pcs_slug' => 'tour-de-france/2027',
            'stages_count' => 3,
            'start_date' => '2027-07-03',
            'lineup_size' => 8,
            'lineup_deadline' => now()->addDay(),
            'importance' => 1.5,
        ]);
        $this->tour->generateStages();
    }

    private function stage(int $n): Race
    {
        return $this->tour->stages()->where('stage_number', $n)->sole();
    }

    private function pcsPage(array $names): string
    {
        $rows = '';
        foreach ($names as $i => $name) {
            $rows .= '<tr><td>' . ($i + 1) . '</td><td><a href="rider/x' . $i . '">' . $name . '</a></td></tr>';
        }

        return '<table class="results"><tbody>' . $rows . '</tbody></table>';
    }

    public function test_generation_creates_stages_and_final_once(): void
    {
        $this->assertSame(3, $this->tour->stages()->count());
        $this->assertSame(4, $this->tour->races()->count());

        $stage2 = $this->stage(2);
        $this->assertSame('tappa', $stage2->type);
        $this->assertSame('2027-07-04', $stage2->date->toDateString());
        $this->assertSame(1.5, $stage2->importance);
        $this->assertSame(8, $stage2->lineup_size);

        $final = $this->tour->finalRace;
        $this->assertSame(StageRace::FINAL_TYPE, $final->type);
        $this->assertTrue($final->isStageRaceFinal());

        $this->assertSame(0, $this->tour->generateStages());
        $this->assertSame(4, $this->tour->races()->count());
    }

    public function test_editing_the_stage_race_updates_its_stages(): void
    {
        $this->tour->update(['importance' => 2, 'lineup_size' => 6]);

        $this->assertSame(2.0, $this->stage(1)->importance);
        $this->assertSame(6, $this->tour->finalRace->lineup_size);
    }

    public function test_one_lineup_is_written_to_every_stage_and_the_final(): void
    {
        $this->actingAs($this->player)
            ->post(route('stage-races.lineup.save', $this->tour), ['riders' => [$this->pogacar->id, $this->vingegaard->id]])
            ->assertRedirect(route('stage-races.show', $this->tour));

        foreach ($this->tour->races as $race) {
            $this->assertEqualsCanonicalizing(
                [$this->pogacar->id, $this->vingegaard->id],
                $race->getLineupForTeam($this->team)->riders->pluck('id')->all()
            );
        }
    }

    public function test_lineup_is_locked_after_the_deadline(): void
    {
        $this->actingAs($this->player)
            ->post(route('stage-races.lineup.save', $this->tour), ['riders' => [$this->pogacar->id]]);

        $this->tour->update(['lineup_deadline' => now()->subMinute()]);

        $this->actingAs($this->player)
            ->post(route('stage-races.lineup.save', $this->tour), ['riders' => [$this->vingegaard->id]])
            ->assertSessionHas('error');

        $this->assertSame([$this->pogacar->id], $this->stage(3)->getLineupForTeam($this->team)->riders->pluck('id')->all());
    }

    public function test_lineup_rejects_riders_of_other_teams_and_single_stage_lineups(): void
    {
        $other = Rider::create(['name' => 'Evenepoel Remco', 'rider_category_id' => $this->pogacar->rider_category_id, 'initial_value' => 80]);

        $this->actingAs($this->player)
            ->post(route('stage-races.lineup.save', $this->tour), ['riders' => [$other->id]])
            ->assertSessionHas('error');
        $this->assertNull($this->stage(1)->getLineupForTeam($this->team));

        // La singola tappa rimanda alla formazione della corsa
        $this->actingAs($this->player)
            ->get(route('races.lineup', $this->stage(1)))
            ->assertRedirect(route('stage-races.lineup', $this->tour));
        $this->actingAs($this->player)
            ->post(route('races.lineup.save', $this->stage(1)), ['riders' => [$this->pogacar->id]])
            ->assertSessionHas('error');
        $this->assertNull($this->stage(1)->getLineupForTeam($this->team));
    }

    public function test_stage_credits_add_result_and_leader_bonus(): void
    {
        $this->tour->saveLineup($this->team, [$this->pogacar->id]);
        $stage = $this->stage(1);

        // Vince la tappa (50 × 1,5 = 75) e prende la maglia gialla (5 × 1,5 = 7,5 → 8)
        RaceResult::create(['race_id' => $stage->id, 'rider_id' => $this->pogacar->id, 'position' => 1, 'credits_earned' => $stage->creditsForPosition(1)]);
        RaceBonus::create(['race_id' => $stage->id, 'rider_id' => $this->pogacar->id, 'classification' => 'generale', 'position' => 1, 'credits' => $stage->bonusCreditsFor('generale', 1)]);

        $this->assertSame(75, $stage->creditsForPosition(1));
        $this->assertSame(8, $stage->bonusCreditsFor('generale', 1));
        $this->assertSame(5, $stage->bonusCreditsFor('punti', 1));
        $this->assertSame(0, $stage->bonusCreditsFor('punti', 2));
        $this->assertSame(83, $stage->getLineupForTeam($this->team)->calculateCreditsEarned());

        Livewire::actingAs($this->admin)
            ->test(ManageRaceResults::class, ['record' => $stage->id])
            ->call('distributeCredits');
        $this->assertSame(583, $this->team->fresh()->balance);

        $teams = $this->actingAs($this->player)->withoutVite()->get(route('leaderboard.index'))->viewData('teams');
        $this->assertSame(83, $teams->firstWhere('team.id', $this->team->id)['total_credits']);
    }

    public function test_final_classifications_use_their_tables(): void
    {
        $final = $this->tour->finalRace;

        $this->assertSame(300, $final->creditsForPosition(1));   // generale 200 × 1,5
        $this->assertSame(18, $final->creditsForPosition(20));   // 12 × 1,5
        $this->assertSame(60, $final->bonusCreditsFor('scalatori', 2)); // 40 × 1,5
        $this->assertSame(0, $final->bonusCreditsFor('giovani', 4));
        $this->assertSame(['punti' => 3, 'scalatori' => 3, 'giovani' => 3], $final->bonusClassifications());
        $this->assertSame(['generale' => 1, 'punti' => 1, 'scalatori' => 1, 'giovani' => 1], $this->stage(1)->bonusClassifications());
    }

    public function test_pcs_links_are_built_from_the_slug(): void
    {
        $base = 'https://www.procyclingstats.com/race/tour-de-france/2027';

        $this->assertSame("{$base}/stage-2", $this->stage(2)->pcsResultsUrl());
        $this->assertSame("{$base}/stage-2-kom", $this->tour->pcsUrl(2, 'scalatori'));
        $this->assertSame("{$base}/gc", $this->tour->finalRace->pcsResultsUrl());
        $this->assertSame("{$base}/youth", $this->tour->pcsUrl(null, 'giovani'));

        Livewire::actingAs($this->admin)
            ->test(ManageRaceResults::class, ['record' => $this->stage(2)->id])
            ->assertSet('pcsUrl', "{$base}/stage-2");
    }

    public function test_stage_leaders_are_imported_from_pcs(): void
    {
        $base = 'www.procyclingstats.com/race/tour-de-france/2027/stage-1';
        Http::fake([
            "{$base}-gc" => Http::response($this->pcsPage(['POGAČAR Tadej', 'VINGEGAARD Jonas'])),
            "{$base}-points" => Http::response($this->pcsPage(['PHILIPSEN Jasper', 'POGAČAR Tadej'])),
            "{$base}-kom" => Http::response($this->pcsPage(['VINGEGAARD Jonas'])),
            "{$base}-youth" => Http::response('blocked', 403),
        ]);
        $stage = $this->stage(1);

        $page = Livewire::actingAs($this->admin)
            ->test(ManageRaceResults::class, ['record' => $stage->id])
            ->call('loadBonusesFromPcs');

        // Solo i leader (posizione 1); la classifica giovani bloccata viene segnalata
        $preview = collect($page->get('bonusPreview'));
        $this->assertCount(3, $preview);
        $this->assertSame($this->pogacar->id, $preview->firstWhere('classification', 'generale')['rider_id']);
        $this->assertNull($preview->firstWhere('classification', 'punti')['rider_id']);
        $this->assertSame(5, $preview->firstWhere('classification', 'scalatori')['credits']);

        $page->call('confirmBonuses')->assertSet('bonusPreview', []);

        $this->assertSame(2, $stage->bonuses()->count());
        $this->assertSame($this->vingegaard->id, $stage->bonuses()->where('classification', 'scalatori')->value('rider_id'));
    }

    public function test_final_podiums_are_imported_from_pasted_text(): void
    {
        $final = $this->tour->finalRace;

        Livewire::actingAs($this->admin)
            ->test(ManageRaceResults::class, ['record' => $final->id])
            ->set('bonusTexts.scalatori', "1\tVINGEGAARD Jonas\tVisma\n2\tPOGAČAR Tadej\tUAE\n3\tSOMEONE Else\tX\n4\tOTHER Rider\tY")
            ->call('loadBonusesFromText')
            ->assertCount('bonusPreview', 3)
            ->call('confirmBonuses');

        $this->assertSame(90, $final->bonuses()->where('rider_id', $this->vingegaard->id)->value('credits')); // 60 × 1,5
        $this->assertSame(60, $final->bonuses()->where('rider_id', $this->pogacar->id)->value('credits'));   // 40 × 1,5
        $this->assertSame(2, $final->bonuses()->count());
    }

    public function test_reimporting_a_classification_replaces_its_bonuses(): void
    {
        $stage = $this->stage(1);
        RaceBonus::create(['race_id' => $stage->id, 'rider_id' => $this->pogacar->id, 'classification' => 'generale', 'position' => 1, 'credits' => 8]);
        RaceBonus::create(['race_id' => $stage->id, 'rider_id' => $this->pogacar->id, 'classification' => 'punti', 'position' => 1, 'credits' => 5]);

        Livewire::actingAs($this->admin)
            ->test(ManageRaceResults::class, ['record' => $stage->id])
            ->set('bonusTexts.generale', "1\tVINGEGAARD Jonas\tVisma")
            ->call('loadBonusesFromText')
            ->call('confirmBonuses');

        $this->assertSame($this->vingegaard->id, $stage->bonuses()->where('classification', 'generale')->value('rider_id'));
        $this->assertSame($this->pogacar->id, $stage->bonuses()->where('classification', 'punti')->value('rider_id'));
    }

    public function test_player_pages_show_the_stage_race(): void
    {
        $this->withoutVite();
        $this->tour->saveLineup($this->team, [$this->pogacar->id]);
        $stage = $this->stage(1);
        RaceResult::create(['race_id' => $stage->id, 'rider_id' => $this->pogacar->id, 'position' => 1, 'credits_earned' => 75]);
        RaceBonus::create(['race_id' => $stage->id, 'rider_id' => $this->pogacar->id, 'classification' => 'generale', 'position' => 1, 'credits' => 8]);
        $stage->update(['status' => 'completed']);

        $this->actingAs($this->player)->get(route('races.index'))
            ->assertOk()
            ->assertSee('Tour de France 2027')
            ->assertDontSee('Tour de France 2027 - Tappa 1');

        $this->actingAs($this->player)->get(route('stage-races.show', $this->tour))
            ->assertOk()
            ->assertSee('Classifiche finali')
            ->assertSee('+83M')
            ->assertSee('Crediti finora: 83M');

        $this->actingAs($this->player)->get(route('stage-races.lineup', $this->tour))
            ->assertOk()
            ->assertSee('Pogacar Tadej');

        $this->actingAs($this->player)->get(route('races.show', $stage))
            ->assertOk()
            ->assertSee('Leader delle classifiche dopo la tappa')
            ->assertSee('Classifica generale');

        $this->actingAs($this->player)->get(route('leaderboard.team', $this->team))
            ->assertOk()
            ->assertSee('Classifica generale');
    }

    public function test_admin_creates_a_stage_race_and_generates_its_stages(): void
    {
        Livewire::actingAs($this->admin)
            ->test(CreateStageRace::class)
            ->fillForm([
                'name' => 'Giro d\'Italia 2027',
                'pcs_slug' => 'giro-d-italia/2027',
                'stages_count' => 21,
                'start_date' => '2027-05-08',
                'lineup_size' => 9,
                'lineup_deadline' => '2027-05-08 12:00:00',
                'importance' => 1.5,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $giro = StageRace::where('pcs_slug', 'giro-d-italia/2027')->sole();

        Livewire::actingAs($this->admin)
            ->test(EditStageRace::class, ['record' => $giro->id])
            ->callAction('generateStages');

        $this->assertSame(22, $giro->races()->count());

        Livewire::actingAs($this->admin)
            ->test(CreateStageRace::class)
            ->fillForm(['name' => 'X', 'pcs_slug' => 'https://wrong', 'stages_count' => 3, 'start_date' => '2027-01-01', 'lineup_size' => 9, 'lineup_deadline' => '2027-01-01 10:00:00', 'importance' => 4])
            ->call('create')
            ->assertHasFormErrors(['pcs_slug', 'importance']);
    }

    public function test_admin_stage_list_shows_stages_and_final(): void
    {
        Livewire::actingAs($this->admin)
            ->test(RacesRelationManager::class, ['ownerRecord' => $this->tour, 'pageClass' => EditStageRace::class])
            ->assertOk()
            ->assertCanSeeTableRecords($this->tour->races)
            ->assertSee('Finale');

        // Una tappa si può trasformare in cronometro dall'elenco
        Livewire::actingAs($this->admin)
            ->test(RacesRelationManager::class, ['ownerRecord' => $this->tour, 'pageClass' => EditStageRace::class])
            ->call('updateTableColumnState', 'type', (string) $this->stage(2)->id, 'cronometro');

        $this->assertSame('cronometro', $this->stage(2)->type);
        $this->assertSame(60, $this->stage(2)->creditsForPosition(1)); // 40 × 1,5
    }

    public function test_deleting_race_data_also_clears_bonuses(): void
    {
        RaceBonus::create(['race_id' => $this->stage(1)->id, 'rider_id' => $this->pogacar->id, 'classification' => 'generale', 'position' => 1, 'credits' => 8]);

        Livewire::actingAs($this->admin)
            ->test(LeagueManagement::class)
            ->call('deleteAllRaceData');

        $this->assertSame(0, RaceBonus::count());
    }
}
