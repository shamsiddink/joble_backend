<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\LoginCode;
use App\Models\SocialAccount;
use App\Models\User;
use App\Notifications\LoginCodeMail;
use App\Support\Jwt;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Вход: код на почту (сотрудники банков — только так) и соцсети соискателей (Google, GitHub, Apple, Telegram).
 * Провайдеры подменены Http::fake. Миграции завязаны на PostgreSQL, поэтому тест идёт только на нём:
 *   DB_CONNECTION=pgsql DB_DATABASE=<тестовая база> php artisan test --filter=SignInTest
 */
class SignInTest extends TestCase
{
    use DatabaseTransactions;

    private const SITE = 'http://site.test';

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Нужен PostgreSQL: DB_CONNECTION=pgsql DB_DATABASE=<тестовая база>.');
        }

        config([
            'jobflow.site_url' => self::SITE,
            'services.google' => ['client_id' => 'g-id', 'client_secret' => 'g-secret', 'redirect' => null],
            'services.github' => ['client_id' => 'gh-id', 'client_secret' => 'gh-secret', 'redirect' => null],
            'services.telegram' => ['bot_token' => '123:ABC', 'bot_username' => 'joble_test_bot'],
        ]);
        Http::preventStrayRequests();
    }

    // ---------- Код на почту ----------

    public function test_bank_staff_cannot_use_password_and_signs_in_with_code(): void
    {
        Notification::fake();
        $user = $this->bankStaff('hr@bank-test.uz', 'Password123');

        $this->postJson('/api/v1/auth/identify', ['email' => 'HR@bank-test.uz'])->assertOk()->assertJsonPath('data.method', 'code');
        $this->postJson('/api/v1/auth/login', ['email' => 'hr@bank-test.uz', 'password' => 'Password123'])
            ->assertStatus(422)->assertJsonPath('code', 'use_code');

        $this->postJson('/api/v1/auth/code/send', ['email' => 'hr@bank-test.uz'])->assertOk();
        $code = $this->sentCode('hr@bank-test.uz');

        $this->postJson('/api/v1/auth/code/verify', ['email' => 'hr@bank-test.uz', 'code' => '000000'])->assertStatus(422);
        $this->postJson('/api/v1/auth/code/verify', ['email' => 'hr@bank-test.uz', 'code' => $code])
            ->assertOk()->assertJsonPath('user.id', $user->id)->assertJsonPath('user.sign_in', 'code')->assertJsonPath('user.has_password', false);
        // Код одноразовый
        $this->postJson('/api/v1/auth/code/verify', ['email' => 'hr@bank-test.uz', 'code' => $code])->assertStatus(422);
    }

    public function test_new_email_needs_a_name_without_burning_the_code(): void
    {
        Notification::fake();
        $this->postJson('/api/v1/auth/identify', ['email' => 'new@mail.uz'])->assertJsonPath('data.method', 'password');
        $this->postJson('/api/v1/auth/code/send', ['email' => 'new@mail.uz'])->assertOk();
        $code = $this->sentCode('new@mail.uz');

        $this->postJson('/api/v1/auth/code/verify', ['email' => 'new@mail.uz', 'code' => $code])
            ->assertStatus(422)->assertJsonPath('code', 'name_required');
        $this->postJson('/api/v1/auth/code/verify', ['email' => 'new@mail.uz', 'code' => $code, 'full_name' => 'Aziza Karimova'])
            ->assertCreated()->assertJsonPath('is_new', true)->assertJsonPath('user.email_verified', true);
    }

    public function test_code_burns_after_five_wrong_attempts_and_resend_is_limited(): void
    {
        Notification::fake();
        $this->postJson('/api/v1/auth/code/send', ['email' => 'try@mail.uz'])->assertOk();
        $this->postJson('/api/v1/auth/code/send', ['email' => 'try@mail.uz'])->assertStatus(429);
        $code = $this->sentCode('try@mail.uz');

        foreach (range(1, 5) as $ignored) {
            $this->postJson('/api/v1/auth/code/verify', ['email' => 'try@mail.uz', 'code' => '111111'])->assertStatus(422);
        }
        $this->postJson('/api/v1/auth/code/verify', ['email' => 'try@mail.uz', 'code' => $code, 'full_name' => 'X Y'])->assertStatus(422);
    }

    // ---------- Google ----------

    public function test_google_creates_account_and_signs_in_again_by_the_same_id(): void
    {
        $this->fakeGoogle('g-1', 'Ali@Gmail.com', true, 'Ali Valiev');

        $token = $this->socialLogin('google', '/vacancies?city=tashkent')->assertCreated()->assertJsonPath('is_new', true)->json('token');
        $this->assertNotEmpty($token);
        $user = User::where('email', 'ali@gmail.com')->firstOrFail();
        $this->assertSame('Ali Valiev', $user->full_name);
        $this->assertNotNull($user->email_verified_at);

        $this->socialLogin('google')->assertOk()->assertJsonPath('is_new', false)->assertJsonPath('user.id', $user->id);
        $this->assertSame(1, SocialAccount::where('user_id', $user->id)->count());
    }

    public function test_google_links_existing_account_only_by_verified_email(): void
    {
        $seeker = User::create(['email' => 'seeker@gmail.com', 'full_name' => 'Seeker', 'password' => 'Password123', 'locale' => 'ru']);

        $this->fakeGoogle('g-2', 'seeker@gmail.com', true, 'Seeker');
        $this->socialLogin('google')->assertOk()->assertJsonPath('user.id', $seeker->id);

        // Неподтверждённая почта не привязывает и не занимает чужую почту
        $this->fakeGoogle('g-3', 'seeker@gmail.com', false, 'Someone');
        $other = $this->socialLogin('google')->assertCreated()->json('user');
        $this->assertNotSame($seeker->id, $other['id']);
        $this->assertNull($other['email']);
    }

    public function test_bank_staff_cannot_sign_in_with_google(): void
    {
        $this->bankStaff('hr2@bank-test.uz');
        $this->fakeGoogle('g-4', 'hr2@bank-test.uz', true, 'HR');

        $location = $this->providerCallback('google', 'code-1')->headers->get('Location');
        $this->assertStringContainsString('error=use_code', $location);
        $this->assertSame(0, SocialAccount::where('provider_user_id', 'g-4')->count());
    }

    public function test_bad_state_cancel_and_open_redirect_are_handled(): void
    {
        $this->assertStringContainsString('error=state', $this->get('/api/v1/auth/social/google/callback?code=x&state=forged')->headers->get('Location'));

        $location = $this->get('/api/v1/auth/social/google/redirect?return='.urlencode('//evil.com'))->headers->get('Location');
        parse_str(parse_url($location, PHP_URL_QUERY), $query);
        $this->get('/api/v1/auth/social/google/callback?error=access_denied&state='.$query['state'])
            ->assertRedirect(self::SITE.'/auth/social?error=denied&return=%2F');

        // Билет одноразовый
        $this->fakeGoogle('g-5', 'once@gmail.com', true, 'Once');
        $ticket = $this->ticketFrom($this->providerCallback('google', 'code-2'));
        $this->postJson('/api/v1/auth/social/exchange', ['ticket' => $ticket])->assertCreated();
        $this->postJson('/api/v1/auth/social/exchange', ['ticket' => $ticket])->assertStatus(401);
    }

    // ---------- GitHub ----------

    public function test_github_uses_primary_verified_email_and_login_as_name(): void
    {
        Http::fake([
            'github.com/login/oauth/access_token' => Http::response(['access_token' => 'gh-token']),
            'api.github.com/user/emails' => Http::response([
                ['email' => 'old@mail.uz', 'primary' => false, 'verified' => true],
                ['email' => 'Dev@Mail.uz', 'primary' => true, 'verified' => true],
            ]),
            'api.github.com/user' => Http::response(['id' => 777, 'login' => 'devuz', 'name' => null]),
        ]);

        $this->socialLogin('github')->assertCreated()->assertJsonPath('user.email', 'dev@mail.uz')->assertJsonPath('user.full_name', 'devuz');
    }

    // ---------- Apple ----------

    public function test_apple_signs_client_secret_and_verifies_id_token(): void
    {
        $ec = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        openssl_pkey_export($ec, $ecPem);
        $rsa = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        openssl_pkey_export($rsa, $rsaPem);
        $details = openssl_pkey_get_details($rsa)['rsa'];

        config(['services.apple' => ['client_id' => 'uz.joble.web', 'team_id' => 'TEAM123', 'key_id' => 'KEY123', 'private_key' => $ecPem, 'private_key_path' => null, 'redirect' => null]]);

        $idToken = $this->rs256(['kid' => 'apple-1'], [
            'iss' => 'https://appleid.apple.com', 'aud' => 'uz.joble.web', 'exp' => time() + 600,
            'sub' => 'apple-sub-1', 'email' => 'Hidden@privaterelay.appleid.com', 'email_verified' => 'true',
        ], $rsaPem);

        Http::fake([
            'appleid.apple.com/auth/token' => function ($request) use ($ec) {
                // client_secret — ES256, подписан нашим ключом
                [$h, $p, $s] = explode('.', $request['client_secret']);
                $this->assertSame('KEY123', json_decode(Jwt::unb64($h), true)['kid']);
                $this->assertSame('TEAM123', json_decode(Jwt::unb64($p), true)['iss']);
                $raw = Jwt::unb64($s);
                $der = $this->ecdsaDer(substr($raw, 0, 32), substr($raw, 32));
                $this->assertSame(1, openssl_verify("{$h}.{$p}", $der, openssl_pkey_get_details($ec)['key'], OPENSSL_ALGO_SHA256));

                return Http::response(['id_token' => $this->pendingIdToken]);
            },
            'appleid.apple.com/auth/keys' => Http::response(['keys' => [[
                'kty' => 'RSA', 'kid' => 'apple-1', 'alg' => 'RS256', 'use' => 'sig', 'n' => Jwt::b64($details['n']), 'e' => Jwt::b64($details['e']),
            ]]]),
        ]);
        $this->pendingIdToken = $idToken;

        $location = $this->get('/api/v1/auth/social/apple/redirect')->headers->get('Location');
        parse_str(parse_url($location, PHP_URL_QUERY), $query);
        $response = $this->post('/api/v1/auth/social/apple/callback', [
            'code' => 'apple-code', 'state' => $query['state'], 'user' => json_encode(['name' => ['firstName' => 'Nodira', 'lastName' => 'Saidova']]),
        ]);
        $this->postJson('/api/v1/auth/social/exchange', ['ticket' => $this->ticketFrom($response)])
            ->assertCreated()->assertJsonPath('user.full_name', 'Nodira Saidova')->assertJsonPath('user.email', 'hidden@privaterelay.appleid.com');

        // Подделанный id_token (другой ключ) не проходит
        $fake = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        openssl_pkey_export($fake, $fakePem);
        $this->pendingIdToken = $this->rs256(['kid' => 'apple-1'], ['iss' => 'https://appleid.apple.com', 'aud' => 'uz.joble.web', 'exp' => time() + 600, 'sub' => 'x'], $fakePem);
        $location = $this->get('/api/v1/auth/social/apple/redirect')->headers->get('Location');
        parse_str(parse_url($location, PHP_URL_QUERY), $query);
        $this->assertStringContainsString('error=provider', $this->post('/api/v1/auth/social/apple/callback', ['code' => 'c', 'state' => $query['state']])->headers->get('Location'));
    }

    // ---------- Telegram ----------

    public function test_telegram_checks_signature_and_age(): void
    {
        $data = ['id' => 5550001, 'first_name' => 'Jasur', 'username' => 'jasur_dev', 'auth_date' => time()];
        $this->postJson('/api/v1/auth/social/telegram', [...$data, 'hash' => $this->telegramHash($data)])
            ->assertCreated()->assertJsonPath('user.full_name', 'Jasur')->assertJsonPath('user.email', null);

        $this->postJson('/api/v1/auth/social/telegram', [...$data, 'first_name' => 'Hacker', 'hash' => $this->telegramHash($data)])
            ->assertStatus(401)->assertJsonPath('code', 'signature');

        $old = [...$data, 'auth_date' => time() - 2 * 86400];
        $this->postJson('/api/v1/auth/social/telegram', [...$old, 'hash' => $this->telegramHash($old)])->assertStatus(401)->assertJsonPath('code', 'expired');
    }

    public function test_providers_list_only_configured_ones(): void
    {
        config(['services.apple.client_id' => null]);
        $this->getJson('/api/v1/auth/social/providers')
            ->assertOk()->assertJsonPath('data.providers', ['google', 'github', 'telegram'])->assertJsonPath('data.telegram_bot', 'joble_test_bot');
    }

    // ---------- Помощники ----------

    private string $pendingIdToken = '';

    private function bankStaff(string $email, ?string $password = null): User
    {
        $user = User::create(['email' => $email, 'full_name' => 'Bank HR', 'password' => $password, 'locale' => 'ru']);
        $company = new Company(['name' => 'Test Bank '.Str::random(5)]);
        $company->forceFill(['slug' => 'test-bank-'.Str::lower(Str::random(8)), 'status' => 'active', 'verified_at' => now()])->save();
        DB::table('company_members')->insert(['company_id' => $company->id, 'user_id' => $user->id, 'role' => 'owner', 'created_at' => now()]);

        return $user;
    }

    private function sentCode(string $email): string
    {
        $code = null;
        Notification::assertSentOnDemand(LoginCodeMail::class, function (LoginCodeMail $mail, array $channels, object $notifiable) use ($email, &$code) {
            if (($notifiable->routes['mail'] ?? null) !== $email) {
                return false;
            }
            preg_match('/\*\*(\d{6})\*\*/', implode("\n", $mail->toMail($notifiable)->introLines), $match);
            $code = $match[1] ?? null;

            return true;
        });
        $this->assertNotNull($code);
        $this->assertTrue(LoginCode::where('email', $email)->exists());

        return $code;
    }

    private function fakeGoogle(string $sub, string $email, bool $verified, string $name): void
    {
        // Новые ответы вместо прежних: Http::fake добавляет подмены, а срабатывает первая подходящая
        Http::swap(new HttpFactory);
        Http::preventStrayRequests();
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'g-token', 'id_token' => 'x']),
            'openidconnect.googleapis.com/v1/userinfo' => Http::response(['sub' => $sub, 'email' => $email, 'email_verified' => $verified, 'name' => $name]),
        ]);
    }

    private function providerCallback(string $provider, string $code, string $return = '/'): TestResponse
    {
        $location = $this->get("/api/v1/auth/social/{$provider}/redirect?return=".urlencode($return))->headers->get('Location');
        parse_str(parse_url($location, PHP_URL_QUERY), $query);

        return $this->get("/api/v1/auth/social/{$provider}/callback?code={$code}&state={$query['state']}");
    }

    private function socialLogin(string $provider, string $return = '/'): TestResponse
    {
        $response = $this->providerCallback($provider, 'code-'.Str::random(6), $return);
        $this->assertStringContainsString('return='.urlencode($return), $response->headers->get('Location'));

        return $this->postJson('/api/v1/auth/social/exchange', ['ticket' => $this->ticketFrom($response)]);
    }

    private function ticketFrom(TestResponse $response): string
    {
        $location = (string) $response->headers->get('Location');
        $this->assertStringStartsWith(self::SITE.'/auth/social?', $location);
        parse_str(parse_url($location, PHP_URL_QUERY), $query);
        $this->assertArrayHasKey('ticket', $query, $location);

        return $query['ticket'];
    }

    private function telegramHash(array $data): string
    {
        ksort($data);
        $check = collect($data)->map(fn ($value, $key) => "{$key}={$value}")->implode("\n");

        return hash_hmac('sha256', $check, hash('sha256', '123:ABC', true));
    }

    private function rs256(array $header, array $claims, string $pem): string
    {
        $input = Jwt::b64(json_encode(['alg' => 'RS256', ...$header])).'.'.Jwt::b64(json_encode($claims));
        openssl_sign($input, $signature, $pem, OPENSSL_ALGO_SHA256);

        return $input.'.'.Jwt::b64($signature);
    }

    private function ecdsaDer(string $r, string $s): string
    {
        $int = function (string $bytes): string {
            $bytes = ltrim($bytes, "\x00");
            if (ord($bytes[0]) & 0x80) {
                $bytes = "\x00".$bytes;
            }

            return "\x02".chr(strlen($bytes)).$bytes;
        };
        $body = $int($r).$int($s);

        return "\x30".chr(strlen($body)).$body;
    }
}
