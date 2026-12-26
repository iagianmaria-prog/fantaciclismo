<?php

namespace Tests\Feature;

use App\Filament\Pages\LeagueManagement;
use App\Filament\Resources\UserResource;
use App\Filament\Resources\UserResource\Pages\CreateUser;
use App\Filament\Resources\UserResource\Pages\EditUser;
use App\Filament\Resources\UserResource\Pages\ListUsers;
use App\Models\PlayerTeam;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class UserActivityTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['email' => config('app.admin_email')]);
    }

    public function test_visiting_a_page_records_last_activity_at_most_once_a_minute(): void
    {
        $this->withoutVite();
        $player = User::factory()->create();
        PlayerTeam::create(['user_id' => $player->id, 'name' => 'Team A', 'balance' => 100]);

        $this->travelTo(now()->setTime(20, 0));
        $this->actingAs($player)->get(route('dashboard'))->assertOk();
        $this->assertEquals(now(), $player->fresh()->last_seen_at);

        // Entro un minuto non riscrive
        $this->travel(30)->seconds();
        $this->actingAs($player->fresh())->get(route('dashboard'));
        $this->assertEquals(now()->subSeconds(30), $player->fresh()->last_seen_at);

        $this->travel(2)->minutes();
        $this->actingAs($player->fresh())->get(route('dashboard'));
        $this->assertEquals(now(), $player->fresh()->last_seen_at);
    }

    public function test_guests_are_not_tracked(): void
    {
        $this->withoutVite();
        $this->get('/login')->assertOk();

        $this->assertSame(0, User::whereNotNull('last_seen_at')->count());
    }

    public function test_last_activity_labels(): void
    {
        $this->assertSame('Mai entrato', UserResource::formatLastSeen(null));
        $this->assertSame('Collegato ora', UserResource::formatLastSeen(now()->subMinutes(2)));
        $this->assertSame('3 ore fa', UserResource::formatLastSeen(now()->subHours(3)));
    }

    public function test_users_list_shows_activity_and_league_page_shows_who_is_online(): void
    {
        $online = User::factory()->create(['name' => 'Mario Online', 'last_seen_at' => now()->subMinute()]);
        $away = User::factory()->create(['name' => 'Luigi Lontano', 'last_seen_at' => now()->subDay()]);
        $never = User::factory()->create(['name' => 'Peach Mai']);

        Livewire::actingAs($this->admin)->test(ListUsers::class)
            ->assertCanSeeTableRecords([$online, $away, $never])
            ->assertSee('Collegato ora')
            ->assertSee('Mai entrato')
            ->assertSee('1 giorno fa');

        Livewire::actingAs($this->admin)->test(LeagueManagement::class)
            ->assertSee('Collegati ora (1)')
            ->assertSee('Mario Online')
            ->assertDontSee('Luigi Lontano');
    }

    public function test_editing_a_user_without_password_keeps_the_old_one(): void
    {
        $player = User::factory()->create(['name' => 'Vecchio Nome', 'password' => 'password-segreta']);

        Livewire::actingAs($this->admin)->test(EditUser::class, ['record' => $player->id])
            ->fillForm(['name' => 'Nuovo Nome', 'password' => ''])
            ->call('save')
            ->assertHasNoFormErrors();

        $player->refresh();
        $this->assertSame('Nuovo Nome', $player->name);
        $this->assertTrue(Hash::check('password-segreta', $player->password));

        Livewire::actingAs($this->admin)->test(EditUser::class, ['record' => $player->id])
            ->fillForm(['password' => 'nuova-password-1'])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertTrue(Hash::check('nuova-password-1', $player->fresh()->password));
    }

    public function test_creating_a_user_still_requires_a_password(): void
    {
        Livewire::actingAs($this->admin)->test(CreateUser::class)
            ->fillForm(['name' => 'Nuovo', 'email' => 'nuovo@test.com', 'password' => ''])
            ->call('create')
            ->assertHasFormErrors(['password' => 'required']);
    }

    public function test_reset_password_sets_a_new_temporary_password(): void
    {
        $player = User::factory()->create(['password' => 'password-segreta']);

        Livewire::actingAs($this->admin)->test(ListUsers::class)
            ->callTableAction('resetPassword', $player)
            ->assertNotified();

        $this->assertFalse(Hash::check('password-segreta', $player->fresh()->password));
    }
}
