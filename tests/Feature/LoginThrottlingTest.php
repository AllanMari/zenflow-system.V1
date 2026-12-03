<?php

namespace Tests\Feature;

use App\Models\LoginAttempt;
use App\Models\Role;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class LoginThrottlingTest extends TestCase
{
    use RefreshDatabase;

    /** Fixed IP so every request in a test shares the same rate-limit bucket. */
    private const IP = '203.0.113.10';

    private const USERNAME = 'throttle.user';

    private const PASSWORD = 'ValidPassword!2026';

    private User $user;

    private string $rateKey;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withServerVariables(['REMOTE_ADDR' => self::IP]);

        $this->user = User::factory()->create([
            'username' => self::USERNAME,
            'password' => Hash::make(self::PASSWORD),
            'is_active' => true,
        ]);
        $this->user->roles()->attach(Role::firstOrCreate(['name' => 'admin']));

        // Mirrors LoginController: 'login:' . $request->ip() . ':' . strtolower(username).
        $this->rateKey = 'login:'.self::IP.':'.self::USERNAME;
        RateLimiter::clear($this->rateKey);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        RateLimiter::clear($this->rateKey);
        parent::tearDown();
    }

    private function postLogin(string $password): TestResponse
    {
        return $this->post('/login', [
            'username' => self::USERNAME,
            'password' => $password,
        ]);
    }

    private function failLoginTimes(int $times): void
    {
        for ($i = 1; $i <= $times; $i++) {
            $this->postLogin('WrongPassword!'.$i)
                ->assertSessionHasErrors(['username' => 'Invalid credentials.']);
        }
    }

    public function test_five_consecutive_failed_logins_record_failed_attempts_and_fail_normally(): void
    {
        $this->failLoginTimes(5);

        // One audit row per failed POST, all for the same IP/username and reason.
        $attempts = LoginAttempt::where('username', self::USERNAME)->get();
        $this->assertCount(5, $attempts);
        $this->assertTrue($attempts->every(fn (LoginAttempt $attempt) => $attempt->success === false));
        $this->assertTrue($attempts->every(fn (LoginAttempt $attempt) => $attempt->reason === 'invalid_password'));
        $this->assertTrue($attempts->every(fn (LoginAttempt $attempt) => $attempt->ip_address === self::IP));
        $this->assertTrue($attempts->every(fn (LoginAttempt $attempt) => $attempt->user_id === $this->user->id));
        $this->assertSame(0, LoginAttempt::where('reason', 'rate_limited')->count());

        // Each of the five requests passed the pre-request throttle check and
        // failed normally; the 5th hit arms the lockout for the next request.
        $this->assertSame(5, RateLimiter::attempts($this->rateKey));
        $this->assertTrue(RateLimiter::tooManyAttempts($this->rateKey, 5));
        $this->assertGuest();
    }

    public function test_sixth_login_with_valid_credentials_is_throttled_and_logged_as_rate_limited(): void
    {
        $this->failLoginTimes(5);

        $response = $this->postLogin(self::PASSWORD);

        // The valid password is never evaluated: the rate limiter short-circuits.
        $response->assertSessionHasErrors('username');
        $this->assertStringStartsWith(
            'Too many login attempts.',
            session('errors')->first('username')
        );
        $this->assertGuest();
        $this->assertSame(5, RateLimiter::attempts($this->rateKey), 'A throttled request must not register another hit.');

        $attempts = LoginAttempt::where('username', self::USERNAME)->get();
        $this->assertCount(6, $attempts);

        $throttled = $attempts->firstWhere('reason', 'rate_limited');
        $this->assertNotNull($throttled);
        $this->assertNull($throttled->user_id);
        $this->assertSame(self::IP, $throttled->ip_address);
        $this->assertFalse($throttled->success);
        $this->assertSame(5, LoginAttempt::where('reason', 'invalid_password')->count());
    }

    public function test_successful_login_before_lockout_clears_the_throttle(): void
    {
        $this->failLoginTimes(4);
        $this->assertSame(4, RateLimiter::attempts($this->rateKey));

        $this->postLogin(self::PASSWORD)->assertRedirect('/admin-dashboard');
        $this->assertAuthenticatedAs($this->user);
        $this->assertSame(0, RateLimiter::attempts($this->rateKey));

        // With the key cleared, an immediate further request is judged normally
        // instead of being rejected as "Too many login attempts".
        Auth::logout();
        $this->postLogin('WrongPassword!after-success')
            ->assertSessionHasErrors(['username' => 'Invalid credentials.']);
        $this->assertSame(1, RateLimiter::attempts($this->rateKey));
        $this->assertSame(1, LoginAttempt::where('reason', 'success')->count());
    }

    public function test_throttle_decays_after_decay_minutes_and_allows_login_again(): void
    {
        $this->failLoginTimes(5);
        $this->assertTrue(RateLimiter::tooManyAttempts($this->rateKey, 5));

        // LoginController::DECAY_MINUTES is 1; move past that window.
        Carbon::setTestNow(Carbon::now()->addMinutes(2));

        $this->assertSame(0, RateLimiter::attempts($this->rateKey));
        $this->assertFalse(RateLimiter::tooManyAttempts($this->rateKey, 5));

        $this->postLogin(self::PASSWORD)->assertRedirect('/admin-dashboard');
        $this->assertAuthenticatedAs($this->user);
        $this->assertSame(1, LoginAttempt::where('reason', 'success')->count());
        $this->assertSame(0, LoginAttempt::where('reason', 'rate_limited')->count());
    }
}
