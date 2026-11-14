<?php

namespace Tests\Feature;

use App\Filament\Pages\LeagueManagement;
use App\Filament\Resources\RaceResource\Pages\ManageRaceResults;
use App\Models\PlayerTeam;
use App\Models\Race;
use App\Models\RaceLineup;
use App\Models\RaceResult;
use App\Models\Rider;
use App\Models\RiderCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DistributeCreditsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private PlayerTeam $team;
    private Race $race;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['email' => config('app.admin_email')]);
        $this->team = PlayerTeam::create([
            'user_id' => User::factory()->create()->id,
            'name' => 'Team Rocket',
            'balance' => 500,
        ]);

        $rider = Rider::create([
            'name' => 'Pogacar Tadej',
            'rider_category_id' => RiderCategory::create(['name' => 'GC'])->id,
            'initial_value' => 100,
            'player_team_id' => $this->team->id,
        ]);

        $this->race = Race::create([
            'name' => 'Milano-Sanremo',
            'date' => now(),
            'type' => 'classica',
            'lineup_size' => 3,
            'status' => 'in_progress',
        ]);

        $lineup = RaceLineup::create(['race_id' => $this->race->id, 'player_team_id' => $this->team->id]);
        $lineup->riders()->attach($rider->id);

        RaceResult::create([
            'race_id' => $this->race->id,
            'rider_id' => $rider->id,
            'position' => 1,
            'credits_earned' => 100,
        ]);
    }

    private function distribute(): void
    {
        Livewire::actingAs($this->admin)
            ->test(ManageRaceResults::class, ['record' => $this->race->id])
            ->call('distributeCredits');
    }

    public function test_credits_are_added_once_and_race_is_marked(): void
    {
        $this->distribute();

        $this->assertSame(600, $this->team->fresh()->balance);
        $this->race->refresh();
        $this->assertSame('completed', $this->race->status);
        $this->assertNotNull($this->race->credits_distributed_at);
    }

    public function test_second_distribution_does_not_add_credits_again(): void
    {
        $this->distribute();
        $this->distribute();

        $this->assertSame(600, $this->team->fresh()->balance);
    }

    public function test_race_manually_completed_can_still_be_distributed(): void
    {
        $this->race->update(['status' => 'completed']);

        $this->distribute();

        $this->assertSame(600, $this->team->fresh()->balance);
    }

    public function test_deleting_race_data_clears_the_distribution_mark(): void
    {
        $this->distribute();

        Livewire::actingAs($this->admin)
            ->test(LeagueManagement::class)
            ->call('deleteAllRaceData');

        $this->race->refresh();
        $this->assertSame('upcoming', $this->race->status);
        $this->assertNull($this->race->credits_distributed_at);
    }
}
