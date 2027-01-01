<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Google_Service_Calendar;
use Illuminate\Foundation\Auth\AuthenticatesUsers;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Modules\User\Entities\User;

class LoginController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Login Controller
    |--------------------------------------------------------------------------
    |
    | This controller handles authenticating users for the application and
    | redirecting them to your home screen. The controller uses a trait
    | to conveniently provide its functionality to your applications.
    |
     */

    use AuthenticatesUsers;

    /**
     * Where to redirect users after login.
     *
     * @var string
     */
    protected $redirectTo = '/home';

    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct()
    {
        $this->middleware('guest')->except('logout');
    }

    /**
     * Redirect the user to the OAuth Provider.
     */
    public function redirectToProvider($provider)
    {
        switch ($provider) {
            case 'google':
                return Socialite::driver($provider)
                    ->with(['access_type' => 'offline',  'hd' => config('constants.gsuite.client-hd'), 'prompt' => 'consent select_account'])
                    ->scopes([Google_Service_Calendar::CALENDAR])
                    ->redirect();

            default:
                return Socialite::driver($provider)->redirect();
        }
    }

    /**
     * Obtain the user information from provider.  Check if the user already exists in our
     * database by looking up their provider_id in the database.
     * If the user exists, log them in. Otherwise, create a new user then log them in. After that
     * redirect them to the authenticated users homepage.
     */
    public function handleProviderCallback($provider)
    {
        abort_unless($provider === 'google', 404);

        $user = Socialite::driver($provider)->user();

        if (! $this->isCompanyAccount($user)) {
            return redirect('login')->withErrors(['email' => 'Please sign in with your company Google account.']);
        }

        $authUser = $this->findOrCreateUser($user, $provider);

        if ($authUser->trashed()) {
            return redirect('login');
        }

        Auth::login($authUser, true);
        /*
         * Update user avatar to keep it update with gmail
         */
        $authUser->update(['avatar' => $user->avatar_original]);

        if (session('saml_request_for_website')) {
            if (! $authUser->website_user_role) {
                Auth::logout();

                return redirect('login');
            }

            return redirect(config('constants.website_admin_url'));
        }

        return redirect('home');
    }

    /**
     * If a user has registered before using social auth, return the user
     * else, create a new user object.
     *
     * @return User
     */
    public function findOrCreateUser($user, $provider)
    {
        $authUser = User::withTrashed()
        ->where('provider_id', $user->id)
        ->orWhere('email', $user->email)
        ->first();

        if ($authUser) {
            $authUser->provider_id = $user->id;
            $authUser->save();

            return $authUser;
        }
        $user = User::create([
            'name' => $user->name,
            'email' => $user->email,
            'provider' => $provider,
            'provider_id' => $user->id,
            'avatar' => '',
        ]);
        $role = DB::table('roles')->select('id')->where('name', 'book-manager')->first();
        $user->roles()->attach($role);

        return $user;
    }

    /**
     * The domain sent to Google only filters its list of accounts. A person can still pick any account there,
     * so check the account that comes back.
     */
    private function isCompanyAccount($user): bool
    {
        $companyDomain = strtolower(trim((string) config('constants.gsuite.client-hd')));

        if ($companyDomain === '') {
            return app()->environment('local');
        }

        $account = $user->user;
        $emailDomain = strtolower(Str::afterLast((string) $user->email, '@'));
        $accountDomain = strtolower($account['hd'] ?? $companyDomain);

        return $emailDomain === $companyDomain
            && $accountDomain === $companyDomain
            && filter_var($account['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN);
    }
}
