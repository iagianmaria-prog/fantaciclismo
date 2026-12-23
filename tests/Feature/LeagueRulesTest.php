<?php

namespace Tests\Feature;

use App\Filament\Pages\LeagueManagement;
use App\Filament\Resources\RiderCategoryResource\Pages\CreateRiderCategory;
use App\Filament\Resources\SettingResource\Pages\EditSetting;
use App\Filament\Resources\SettingResource\Pages\ListSettings;
use App\Models\Auction;
use App\Models\PlayerTeam;
use App\Models\Rider;
use App\Models\RiderCategory;
use App\Models\RosterMove;
use App\Models\Setting;
use App\Models\Trade;
use App\Models\User;
use App\Services\LeagueRules;
use App\Services\SettingManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class LeagueRulesTest extends TestCase
{
    use RefreshDatabase;

    private User $userA;
    private User $userB;
    private PlayerTeam $teamA;
    private PlayerTeam $teamB;
    private RiderCategory $gc;
    private Auction $auction;

    protected function setUp(): void
    {
        parent::setUp();
        SettingManager::ensureSpecialKeysExist();

        $this->userA = User::factory()->create();
        $this->userB = User::factory()->create();
        $this->teamA = PlayerTeam::create(['user_id' => $this->userA->id, 'name' => 'Team A', 'balance' => 500]);
        $this->teamB = PlayerTeam::create(['user_id' => $this->userB->id, 'name' => 'Team B', 'balance' => 500]);
        $this->gc = RiderCategory::create(['name' => 'GC']);
        $this->auction = Auction::create([
            'name' => 'Asta',
            'type' => 'initial',
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addHour(),
            'status' => 'open',
        ]);
    }

    private function rider(?PlayerTeam $team = null, int $value = 10, ?RiderCategory $category = null): Rider
    {
        return Rider::create([
            'name' => 'Rider ' . uniqid(),
            'rider_category_id' => ($category ?? $this->gc)->id,
            'initial_value' => $value,
            'player_team_id' => $team?->id,
        ]);
    }

    private function buy(User $user, Rider $rider)
    {
        return $this->actingAs($user)->post(route('auction.buy', $rider));
    }

    private function trade(PlayerTeam $from, PlayerTeam $to, array $offered, array $requested): Trade
    {
        $trade = Trade::create(['offering_team_id' => $from->id, 'receiving_team_id' => $to->id, 'money_adjustment' => 0, 'status' => 'pending']);
        foreach ($offered as $rider) {
            $trade->riders()->attach($rider->id, ['direction' => 'offering']);
        }
        foreach ($requested as $rider) {
            $trade->riders()->attach($rider->id, ['direction' => 'receiving']);
        }

        return $trade;
    }

    public function test_migration_moves_limits_from_settings_to_categories(): void
    {
        $migration = require database_path('migrations/2026_12_24_000000_add_league_rules_support.php');
        $migration->down();

        DB::table('rider_categories')->insert([['name' => 'Velocisti'], ['name' => 'Velocista'], ['name' => 'Next_Gen']]);
        Setting::updateOrCreate(['key' => 'max_gc'], ['value' => '6']);

        $migration->up();

        $limits = RiderCategory::pluck('max_riders', 'name');
        $this->assertSame(6, $limits['GC']);            // valore salvato nelle impostazioni
        $this->assertSame(7, $limits['Velocisti']);     // valore predefinito che valeva finora
        $this->assertSame(8, $limits['Next_Gen']);
        $this->assertNull($limits['Velocista']);        // nome senza regola: nessun limite, come prima
    }

    public function test_category_limit_comes_from_the_category(): void
    {
        $this->gc->update(['max_riders' => 1]);
        $this->rider($this->teamA);

        $this->buy($this->userA, $free = $this->rider())->assertSessionHas('error');
        $this->assertNull($free->fresh()->player_team_id);

        // Una categoria senza limite non blocca
        $under25 = RiderCategory::create(['name' => 'Under 25']);
        $this->rider($this->teamA, 10, $under25);
        $this->buy($this->userA, $young = $this->rider(null, 10, $under25))->assertSessionHas('status');
        $this->assertSame($this->teamA->id, $young->fresh()->player_team_id);
    }

    public function test_roster_size_blocks_purchases(): void
    {
        SettingManager::set('team_size', 2);
        $this->rider($this->teamA);
        $this->rider($this->teamA);

        $this->buy($this->userA, $free = $this->rider())->assertSessionHas('error', 'Hai già la rosa al completo (2 corridori).');

        SettingManager::set('team_size', 0);
        $this->buy($this->userA, $free)->assertSessionHas('status');
    }

    public function test_repair_signings_are_limited_per_season(): void
    {
        SettingManager::set('max_new_signings_from_free_agents', 1);

        // L'asta iniziale non conta
        $this->buy($this->userA, $this->rider())->assertSessionHas('status');

        $this->auction->update(['type' => 'repair']);
        $this->buy($this->userA, $this->rider())->assertSessionHas('status');
        $this->buy($this->userA, $blocked = $this->rider())->assertSessionHas('error');
        $this->assertNull($blocked->fresh()->player_team_id);

        LeagueRules::advanceSeason();
        $this->buy($this->userA, $blocked)->assertSessionHas('status');
    }

    public function test_rebuying_a_released_rider_costs_a_penalty_in_the_same_season(): void
    {
        $rider = $this->rider($this->teamA, 40);

        $this->actingAs($this->userA)->post(route('roster.release', $rider));   // +20 (50% a stagione in corso)
        $this->assertSame(520, $this->teamA->fresh()->balance);

        $this->buy($this->userA, $rider)->assertSessionHas('status');            // 40 + 25 di multa
        $this->assertSame(455, $this->teamA->fresh()->balance);
        $this->assertSame(65, RosterMove::where('type', RosterMove::PURCHASE_INITIAL)->value('amount'));

        // Un'altra squadra non paga la multa
        $other = $this->rider($this->teamA, 30);
        $this->actingAs($this->userA)->post(route('roster.release', $other));
        $this->buy($this->userB, $other);
        $this->assertSame(470, $this->teamB->fresh()->balance);

        // Nella stagione successiva non c'è multa
        $this->actingAs($this->userA)->post(route('roster.release', $rider));
        LeagueRules::advanceSeason();
        $before = $this->teamA->fresh()->balance;
        $this->buy($this->userA, $rider);
        $this->assertSame($before - 40, $this->teamA->fresh()->balance);
    }

    public function test_release_recovery_depends_on_the_season_phase(): void
    {
        LeagueRules::setPhase(LeagueRules::PHASE_PRE_SEASON);
        $this->actingAs($this->userA)->post(route('roster.release', $this->rider($this->teamA, 40)));
        $this->assertSame(540, $this->teamA->fresh()->balance);

        LeagueRules::setPhase(LeagueRules::PHASE_IN_SEASON);
        $this->actingAs($this->userA)->post(route('roster.release', $this->rider($this->teamA, 40)));
        $this->assertSame(560, $this->teamA->fresh()->balance);
    }

    public function test_trades_are_limited_per_season_for_both_teams(): void
    {
        SettingManager::set('max_trades_per_team', 1);

        $first = $this->trade($this->teamA, $this->teamB, [$this->rider($this->teamA)], [$this->rider($this->teamB)]);
        $this->actingAs($this->userB)->post(route('market.accept', $first))->assertSessionHas('status');
        $this->assertSame(LeagueRules::season(), $first->fresh()->season);

        $second = $this->trade($this->teamA, $this->teamB, [$this->rider($this->teamA)], []);
        $this->actingAs($this->userB)->post(route('market.accept', $second))
            ->assertSessionHas('error', 'La tua squadra ha già raggiunto il limite di 1 scambi in questa stagione.');
        $this->assertSame('pending', $second->fresh()->status);

        LeagueRules::advanceSeason();
        $this->actingAs($this->userB)->post(route('market.accept', $second))->assertSessionHas('status');
    }

    public function test_trade_cannot_push_a_roster_over_the_maximum(): void
    {
        SettingManager::set('team_size', 2);
        $this->rider($this->teamB);
        $this->rider($this->teamB);

        $trade = $this->trade($this->teamA, $this->teamB, [$this->rider($this->teamA)], []);
        $this->actingAs($this->userB)->post(route('market.accept', $trade))
            ->assertSessionHas('error', 'La tua squadra supererebbe il massimo di 2 corridori in rosa (ne avrebbe 3).');

        // Uno scambio alla pari non cambia la dimensione della rosa
        $even = $this->trade($this->teamA, $this->teamB, [$this->rider($this->teamA)], [$this->teamB->riders()->first()]);
        $this->actingAs($this->userB)->post(route('market.accept', $even))->assertSessionHas('status');
    }

    public function test_end_of_season_advances_season_and_phase(): void
    {
        $admin = User::factory()->create(['email' => config('app.admin_email')]);
        $this->assertSame(1, LeagueRules::season());

        Livewire::actingAs($admin)->test(LeagueManagement::class)->call('endSeason');
        $this->assertSame(2, LeagueRules::season());
        $this->assertTrue(LeagueRules::isPreSeason());

        Livewire::actingAs($admin)->test(LeagueManagement::class)
            ->assertSee('Stagione 2 · Pre-stagione')
            ->call('startSeason');
        $this->assertFalse(LeagueRules::isPreSeason());
    }

    public function test_settings_panel_shows_status_and_validates_numbers(): void
    {
        $admin = User::factory()->create(['email' => config('app.admin_email')]);

        Livewire::actingAs($admin)->test(ListSettings::class)
            ->assertSee('team_size')
            ->assertSee('Non ancora attiva')
            ->assertDontSee('max_gc');

        $setting = Setting::where('key', 'team_size')->sole();
        Livewire::actingAs($admin)->test(EditSetting::class, ['record' => $setting->id])
            ->fillForm(['value' => 'tanti'])
            ->call('save')
            ->assertHasFormErrors(['value']);
    }

    public function test_admin_sets_a_category_limit(): void
    {
        $admin = User::factory()->create(['email' => config('app.admin_email')]);

        Livewire::actingAs($admin)->test(CreateRiderCategory::class)
            ->fillForm(['name' => 'Under 25', 'max_riders' => 4])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame(4, RiderCategory::where('name', 'Under 25')->value('max_riders'));
    }

    public function test_auction_page_shows_the_team_limits(): void
    {
        $this->withoutVite();
        SettingManager::set('team_size', 45);
        $this->gc->update(['max_riders' => 8]);
        $this->rider($this->teamA);

        $this->actingAs($this->userA)->get(route('auction.show'))
            ->assertOk()
            ->assertSee('La tua rosa: 1 / 45 corridori')
            ->assertSee('GC: 1 / 8');
    }
}
