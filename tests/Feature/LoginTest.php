<?php

namespace Tests\Feature;

use App\Exceptions\LdapUnavailableException;
use App\Models\User;
use App\Services\LdapAuthenticator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get(route('esg.dashboard'))->assertRedirect(route('login'));
        $this->get(route('login'))->assertOk()->assertSee('Masuk');
    }

    public function test_valid_ldap_credentials_create_and_log_in_user(): void
    {
        $this->mock(LdapAuthenticator::class, fn (MockInterface $mock) => $mock
            ->expects('authenticate')->with('budi.santoso', 'rahasia')
            ->andReturn(['name' => 'Budi Santoso', 'email' => 'budi.santoso@menpan.go.id']));

        $this->post(route('login.store'), ['username' => 'Budi.Santoso@menpan.go.id', 'password' => 'rahasia'])
            ->assertRedirect(route('esg.index'));

        $user = User::sole();
        $this->assertAuthenticatedAs($user);
        $this->assertSame('budi.santoso@menpan.go.id', $user->email);
        $this->assertSame('Budi Santoso', $user->name);
    }

    public function test_existing_user_is_reused_on_next_login(): void
    {
        $user = User::factory()->create(['email' => 'budi.santoso@menpan.go.id', 'name' => 'budi.santoso']);
        $this->mock(LdapAuthenticator::class, fn (MockInterface $mock) => $mock
            ->expects('authenticate')
            ->andReturn(['name' => 'Budi Santoso', 'email' => 'budi.santoso@menpan.go.id']));

        $this->post(route('login.store'), ['username' => 'budi.santoso', 'password' => 'rahasia']);

        $this->assertAuthenticatedAs($user);
        $this->assertSame(1, User::count());
        $this->assertSame('Budi Santoso', $user->fresh()->name);
    }

    public function test_wrong_credentials_are_rejected(): void
    {
        $this->mock(LdapAuthenticator::class, fn (MockInterface $mock) => $mock
            ->expects('authenticate')->andReturnNull());

        $this->post(route('login.store'), ['username' => 'budi.santoso', 'password' => 'salah'])
            ->assertSessionHasErrors('username');

        $this->assertGuest();
        $this->assertSame(0, User::count());
    }

    public function test_foreign_domain_and_injection_usernames_never_reach_ldap(): void
    {
        $this->mock(LdapAuthenticator::class, fn (MockInterface $mock) => $mock->shouldNotReceive('authenticate'));

        foreach (['budi@gmail.com', 'budi,ou=admins', 'budi)(uid=*', '*'] as $username) {
            $this->post(route('login.store'), ['username' => $username, 'password' => 'rahasia'])
                ->assertSessionHasErrors('username');
        }

        $this->assertGuest();
    }

    public function test_empty_password_is_rejected(): void
    {
        $this->mock(LdapAuthenticator::class, fn (MockInterface $mock) => $mock->shouldNotReceive('authenticate'));

        $this->post(route('login.store'), ['username' => 'budi.santoso', 'password' => ''])
            ->assertSessionHasErrors('password');

        $this->assertGuest();
        $this->assertNull((new LdapAuthenticator)->authenticate('budi.santoso', ''));
    }

    public function test_login_is_throttled_after_repeated_failures(): void
    {
        $this->mock(LdapAuthenticator::class, fn (MockInterface $mock) => $mock
            ->expects('authenticate')->times(5)->andReturnNull());

        foreach (range(1, 5) as $attempt) {
            $this->post(route('login.store'), ['username' => 'budi.santoso', 'password' => 'salah']);
        }

        $this->post(route('login.store'), ['username' => 'budi.santoso', 'password' => 'salah'])
            ->assertSessionHasErrors(['username' => trans('auth.throttle', ['seconds' => 60])]);
        $this->assertGuest();
    }

    public function test_unreachable_ldap_shows_unavailable_message(): void
    {
        $this->mock(LdapAuthenticator::class, fn (MockInterface $mock) => $mock
            ->expects('authenticate')->andThrow(new LdapUnavailableException('down')));

        $this->post(route('login.store'), ['username' => 'budi.santoso', 'password' => 'rahasia'])
            ->assertSessionHasErrors(['username' => 'Layanan autentikasi sedang tidak tersedia. Coba lagi nanti.']);
    }

    public function test_user_can_log_out(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('logout'))
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }
}
