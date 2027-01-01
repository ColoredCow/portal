<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use Modules\User\Entities\User;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class GoogleSignInTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['constants.gsuite.client-hd' => 'example.com']);
        Role::firstOrCreate(['name' => 'book-manager', 'guard_name' => 'web']);
    }

    #[DataProvider('companyAccounts')]
    public function test_company_account_can_sign_in(array $account)
    {
        $this->signInAs($account)->assertRedirect('home');

        $this->assertAuthenticated();
        $this->assertSame(1, User::where('email', $account['email'])->count());
    }

    public static function companyAccounts()
    {
        return [
            'normal' => [['email' => 'person@example.com', 'hd' => 'example.com', 'email_verified' => true]],
            'domain in capitals' => [['email' => 'person@Example.COM', 'hd' => 'EXAMPLE.com', 'email_verified' => true]],
            'Google sends no account domain' => [['email' => 'person@example.com', 'email_verified' => true]],
        ];
    }

    public function test_existing_company_user_can_sign_in_again()
    {
        $account = ['email' => 'person@example.com', 'hd' => 'example.com', 'email_verified' => true];
        $this->signInAs($account);
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->assertGuest();

        $this->signInAs($account)->assertRedirect('home');

        $this->assertAuthenticated();
        $this->assertSame(1, User::where('email', $account['email'])->count());
    }

    #[DataProvider('otherAccounts')]
    public function test_other_account_is_refused(array $account)
    {
        $this->signInAs($account)->assertRedirect('login')->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertSame(0, User::where('email', $account['email'])->count());
    }

    public static function otherAccounts()
    {
        return [
            'personal account' => [['email' => 'person@gmail.com', 'email_verified' => true]],
            'another company' => [['email' => 'person@example.org', 'hd' => 'example.org', 'email_verified' => true]],
            'domain that ends the same' => [['email' => 'person@notexample.com', 'email_verified' => true]],
            'domain that starts the same' => [['email' => 'person@example.com.example.org', 'email_verified' => true]],
            'subdomain' => [['email' => 'person@mail.example.com', 'email_verified' => true]],
            'account of another company' => [['email' => 'person@example.com', 'hd' => 'example.org', 'email_verified' => true]],
            'email not verified' => [['email' => 'person@example.com', 'hd' => 'example.com', 'email_verified' => false]],
            'email without a verified mark' => [['email' => 'person@example.com', 'hd' => 'example.com']],
            'no email' => [['email' => null, 'email_verified' => true]],
        ];
    }

    public function test_existing_user_with_another_account_is_refused()
    {
        User::create(['name' => 'Person', 'email' => 'person@gmail.com', 'provider' => 'google', 'provider_id' => '1001', 'avatar' => '']);

        $this->signInAs(['email' => 'person@gmail.com', 'email_verified' => true])->assertRedirect('login');

        $this->assertGuest();
    }

    public function test_nobody_can_sign_in_when_the_company_domain_is_not_set()
    {
        config(['constants.gsuite.client-hd' => '']);

        $this->signInAs(['email' => 'person@gmail.com', 'email_verified' => true])->assertRedirect('login');

        $this->assertGuest();
    }

    public function test_only_google_can_sign_people_in()
    {
        $this->get('auth/github/callback')->assertNotFound();
    }

    public function test_the_login_page_shows_why_the_account_was_refused()
    {
        $this->followingRedirects();

        $this->signInAs(['email' => 'person@gmail.com', 'email_verified' => true])
            ->assertSee('Please sign in with your company Google account.');
    }

    private function signInAs(array $account)
    {
        $user = (new GoogleUser())->setRaw($account)->map([
            'id' => '1001',
            'name' => 'Person',
            'email' => $account['email'],
            'avatar' => 'https://example.com/avatar.png',
            'avatar_original' => 'https://example.com/avatar.png',
        ]);
        Socialite::shouldReceive('driver->user')->andReturn($user);

        return $this->get('auth/google/callback');
    }
}
