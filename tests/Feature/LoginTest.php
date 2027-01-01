<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Facades\Socialite;
use Modules\User\Entities\User;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMix();
    }

    public function test_the_login_page_offers_google_only()
    {
        $this->get('/home')->assertRedirect(route('login'));

        $this->get(route('login'))
            ->assertOk()
            ->assertSee(url('auth/google'))
            ->assertDontSee('name="email"', false)
            ->assertDontSee('name="password"', false);
    }

    public function test_people_sign_in_with_google()
    {
        $user = User::factory()->create(['provider' => 'google', 'provider_id' => '123']);
        Socialite::shouldReceive('driver->user')->andReturn((object) [
            'id' => '123', 'name' => $user->name, 'email' => $user->email, 'avatar_original' => 'https://example.com/a.png',
        ]);

        $this->get('auth/google/callback')->assertRedirect('home');

        $this->assertAuthenticatedAs($user);
    }

    public function test_an_email_and_password_do_not_sign_anyone_in()
    {
        $user = User::factory()->create(['password' => bcrypt('test-password')]);

        $this->post('/login', ['email' => $user->email, 'password' => 'test-password'])->assertStatus(405);

        $this->assertGuest();
    }

    public function test_the_password_pages_are_closed()
    {
        $this->get('/password/reset')->assertNotFound();
        $this->post('/password/email', ['email' => 'a@example.com'])->assertNotFound();
        $this->get('/password/reset/token')->assertNotFound();
        $this->post('/password/reset')->assertNotFound();

        $this->signIn();
        $this->get('/register')->assertNotFound();
        $this->post('/register')->assertNotFound();
    }

    public function test_people_can_sign_out()
    {
        $this->signIn();

        // The single sign-on package finishes the sign-out at this address.
        $this->post(route('logout'))->assertRedirect('saml/logout');
    }
}
