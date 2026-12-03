<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LogtoLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['hub.logto' => ['issuer' => 'https://sso.example.org/oidc', 'client_id' => 'cid', 'client_secret' => 'sekret', 'timeout' => 5]]);
    }

    private function start(): array
    {
        $location = $this->get(route('login.logto'))->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith('https://sso.example.org/oidc/auth?', $location);
        parse_str(parse_url($location, PHP_URL_QUERY), $q);
        $this->assertSame('S256', $q['code_challenge_method']);
        $this->assertSame(route('login.logto.callback'), $q['redirect_uri']);

        return $q;
    }

    private function fakeLogto(array $me): void
    {
        Http::fake([
            'sso.example.org/oidc/token' => Http::response(['access_token' => 'AT', 'token_type' => 'Bearer']),
            'sso.example.org/oidc/me' => Http::response($me),
        ]);
    }

    public function test_existing_user_logs_in_with_verified_email(): void
    {
        $user = User::factory()->create(['email' => 'admin@feer.org.pl']);
        $this->get(route('login'))->assertOk()->assertSee('Zaloguj się przez FEER SSO')->assertSee('Logowanie hasłem panelu');

        $q = $this->start();
        $this->fakeLogto(['sub' => 'u1', 'email' => 'Admin@feer.org.pl', 'email_verified' => true]);
        $this->get(route('login.logto.callback', ['code' => 'C', 'state' => $q['state']]))->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);

        Http::assertSent(function (Request $r) {
            if (! str_ends_with($r->url(), '/token')) {
                return false;
            }

            return $r['code'] === 'C' && strlen($r['code_verifier']) === 64 && $r->hasHeader('Authorization', 'Basic '.base64_encode('cid:sekret'));
        });
    }

    public function test_unknown_or_unverified_account_and_bad_state_are_refused(): void
    {
        User::factory()->create(['email' => 'admin@feer.org.pl']);

        $q = $this->start();
        $this->fakeLogto(['sub' => 'u2', 'email' => 'inny@feer.org.pl', 'email_verified' => true]);
        $this->get(route('login.logto.callback', ['code' => 'C', 'state' => $q['state']]))
            ->assertRedirect(route('login'))->assertSessionHas('error', 'To konto nie ma dostępu do panelu licencji.');
        $this->assertGuest();

        $q = $this->start();
        $this->fakeLogto(['sub' => 'u1', 'email' => 'admin@feer.org.pl', 'email_verified' => false]);
        $this->get(route('login.logto.callback', ['code' => 'C', 'state' => $q['state']]))->assertRedirect(route('login'));
        $this->assertGuest();

        $this->start();
        $this->get(route('login.logto.callback', ['code' => 'C', 'state' => 'zly']))
            ->assertRedirect(route('login'))->assertSessionHas('error', 'Sesja logowania wygasła. Spróbuj jeszcze raz.');
        $this->assertGuest();
    }

    public function test_password_login_can_be_turned_off(): void
    {
        config(['hub.password_login' => false]);
        $this->get(route('login'))->assertOk()->assertSee('FEER SSO')->assertDontSee('Logowanie hasłem panelu');
        $this->post(route('login.attempt'), ['email' => 'a@b.pl', 'password' => 'x'])->assertNotFound();

        config(['hub.logto.client_id' => '']);
        $this->get(route('login'))->assertOk()->assertDontSee('FEER SSO')->assertSee('Hasło');
        $this->get(route('login.logto'))->assertNotFound();
    }
}
