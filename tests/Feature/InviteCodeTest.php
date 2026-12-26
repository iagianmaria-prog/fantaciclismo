<?php

namespace Tests\Feature;

use App\Filament\Pages\LeagueManagement;
use App\Models\User;
use App\Services\RegistrationGate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class InviteCodeTest extends TestCase
{
    use RefreshDatabase;

    private function register(array $extra = [])
    {
        return $this->post('/register', array_merge([
            'name' => 'Nuovo Giocatore',
            'email' => 'nuovo@test.com',
            'password' => 'password-lunga-1',
            'password_confirmation' => 'password-lunga-1',
        ], $extra));
    }

    public function test_without_a_code_registration_stays_open(): void
    {
        $this->register()->assertRedirect();

        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', ['email' => 'nuovo@test.com']);
    }

    public function test_with_a_code_registration_requires_it(): void
    {
        RegistrationGate::setCode('CICLO-2027');

        $this->register()->assertSessionHasErrors('invite_code');
        $this->register(['invite_code' => 'SBAGLIATO'])->assertSessionHasErrors('invite_code');

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'nuovo@test.com']);
    }

    public function test_the_code_ignores_case_and_surrounding_spaces(): void
    {
        RegistrationGate::setCode('CICLO-2027');

        $this->register(['invite_code' => '  ciclo-2027 '])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('users', ['email' => 'nuovo@test.com']);
    }

    public function test_admin_sets_generates_and_clears_the_code(): void
    {
        $admin = User::factory()->create(['email' => config('app.admin_email')]);

        $page = Livewire::actingAs($admin)->test(LeagueManagement::class)
            ->assertSee('Registrazione aperta')
            ->set('inviteCode', 'abc')
            ->call('saveInviteCode');
        $this->assertFalse(RegistrationGate::requiresCode()); // troppo corto, non salvato

        $page->set('inviteCode', ' CICLO-2027 ')->call('saveInviteCode');
        $this->assertSame('CICLO-2027', RegistrationGate::code());

        $page->call('generateInviteCode');
        $this->assertStringStartsWith('CICLO-', RegistrationGate::code());
        $this->assertNotSame('CICLO-2027', RegistrationGate::code());

        $page->set('inviteCode', '')->call('saveInviteCode');
        $this->assertFalse(RegistrationGate::requiresCode());
    }

    public function test_the_form_shows_the_code_field_only_when_needed(): void
    {
        $this->withoutVite();
        $this->get('/register')->assertOk()->assertDontSee('Codice di invito');

        RegistrationGate::setCode('CICLO-2027');
        $this->get('/register')->assertOk()->assertSee('Codice di invito')->assertDontSee('CICLO-2027');
    }

    public function test_registration_attempts_are_rate_limited(): void
    {
        RegistrationGate::setCode('CICLO-2027');

        for ($i = 0; $i < 10; $i++) {
            $this->register(['invite_code' => "tentativo-{$i}"]);
        }

        $this->register(['invite_code' => 'CICLO-2027'])->assertStatus(429);
    }
}
