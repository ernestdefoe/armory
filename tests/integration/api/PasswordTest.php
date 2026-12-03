<?php

namespace ErnestDefoe\Armory\Tests\integration\api;

use Flarum\Http\RememberAccessToken;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\RegistrationToken;
use Flarum\User\User;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;

/**
 * Members who signed up through Battle.net must choose a password, so turning
 * Battle.net sign-in (or Armory) off later never locks them out.
 */
class PasswordTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    private const HASH = '$2y$10$LO59tiT7uggl6Oe23o/O6.utnF6ipngYjvMvaxo1TciKqBttDNKim'; // "too-obscure"

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('ernestdefoe-armory');

        // Member 3 joined through Battle.net before this release (the
        // migration's backfill put them on the list). For the test they log in
        // with a known password; the endpoint goes by the list, not the hash.
        $this->prepareDatabase([
            User::class => [
                $this->normalUser(),
                ['id' => 3, 'username' => 'bnetter', 'email' => 'bnetter@machine.local', 'is_email_confirmed' => 1, 'password' => self::HASH],
            ],
            'login_providers' => [
                ['id' => 1, 'user_id' => 3, 'provider' => 'battlenet', 'identifier' => '5005'],
            ],
            'armory_password_pending' => [
                ['user_id' => 3],
            ],
        ]);
    }

    private function pending(int $userId): bool
    {
        return $this->database()->table('armory_password_pending')->where('user_id', $userId)->exists();
    }

    private function forum(?int $actor = null): array
    {
        $response = $this->send($this->request('GET', '/api', $actor ? ['authenticatedAs' => $actor] : []));

        return json_decode((string) $response->getBody(), true)['data']['attributes'];
    }

    /** A browser session: [cookies response, CSRF token]. Logged in when $username is given. */
    private function browser(?string $username = null, bool $remember = false): array
    {
        $initial = $this->send($this->request('GET', '/api'));
        $csrf = $initial->getHeaderLine('X-CSRF-Token');
        if ($username === null) {
            return [$initial, $csrf];
        }

        $login = $this->send($this->requestWithCookiesFrom(
            $this->request('POST', '/login', ['json' => ['identification' => $username, 'password' => 'too-obscure', 'remember' => $remember]])
                ->withHeader('X-CSRF-Token', $csrf),
            $initial
        ));
        $this->assertSame(200, $login->getStatusCode(), 'login');

        // Signing in starts a new session with its own CSRF token.
        $csrf = $this->send($this->requestWithCookiesFrom($this->request('GET', '/api'), $login))->getHeaderLine('X-CSRF-Token');

        return [$login, $csrf];
    }

    private function setPassword(array $browser, array $body): ResponseInterface
    {
        [$cookies, $csrf] = $browser;

        return $this->send($this->requestWithCookiesFrom(
            $this->request('POST', '/api/armory/password', ['json' => $body])->withHeader('X-CSRF-Token', $csrf),
            $cookies
        ));
    }

    private function checkPassword(int $userId, string $password): bool
    {
        return User::query()->findOrFail($userId)->checkPassword($password);
    }

    #[Test]
    public function a_battlenet_sign_up_goes_on_the_list_and_a_password_sign_up_does_not()
    {
        $signUp = function (array $attributes) {
            [$cookies, $csrf] = $this->browser();
            $response = $this->send($this->requestWithCookiesFrom(
                $this->request('POST', '/api/users', ['json' => ['data' => ['attributes' => $attributes]]])->withHeader('X-CSRF-Token', $csrf),
                $cookies
            ));
            $this->assertSame(201, $response->getStatusCode(), (string) $response->getBody());

            return (int) json_decode((string) $response->getBody(), true)['data']['id'];
        };
        $this->app();
        $token = function (string $id): string {
            $token = RegistrationToken::generate('battlenet', $id, [], ['battletag' => 'X#1']);
            $token->save();

            return $token->token;
        };

        $viaBattlenet = $signUp(['username' => 'orc', 'email' => 'orc@machine.local', 'token' => $token('6006')]);
        $this->assertTrue($this->pending($viaBattlenet));
        $this->assertTrue($this->forum($viaBattlenet)['armoryNeedsPassword']);

        // Battle.net, but the member chose a password at sign-up (API clients can).
        $withPassword = $signUp(['username' => 'troll', 'email' => 'troll@machine.local', 'token' => $token('7007'), 'password' => 'chosen-at-signup']);
        $this->assertFalse($this->pending($withPassword));

        $plain = $signUp(['username' => 'human', 'email' => 'human@machine.local', 'password' => 'too-obscure']);
        $this->assertFalse($this->pending($plain));
        $this->assertFalse($this->forum($plain)['armoryNeedsPassword']);
    }

    #[Test]
    public function only_members_on_the_list_are_asked_and_only_while_the_setting_is_on()
    {
        $this->assertTrue($this->forum(3)['armoryNeedsPassword']);
        $this->assertFalse($this->forum(2)['armoryNeedsPassword']);
        $this->assertFalse($this->forum()['armoryNeedsPassword']);

        $this->app()->getContainer()->make(\Flarum\Settings\SettingsRepositoryInterface::class)->set('armory.require_password', '0');
        $this->assertFalse($this->forum(3)['armoryNeedsPassword']);
    }

    #[Test]
    public function a_listed_member_sets_a_password_and_stays_signed_in()
    {
        $response = $this->setPassword($this->browser('bnetter'), [
            'password' => 'brand-new-secret', 'password_confirmation' => 'brand-new-secret', 'user_id' => 2,
        ]);

        $this->assertSame(204, $response->getStatusCode(), (string) $response->getBody());
        $this->assertTrue($this->checkPassword(3, 'brand-new-secret'));
        $this->assertTrue($this->checkPassword(2, 'too-obscure'), 'Never anyone else\'s password');
        $this->assertFalse($this->pending(3));

        // Core cleared every token on the change; this browser was signed back in.
        $me = $this->send($this->requestWithCookiesFrom($this->request('GET', '/api/armory/me'), $response));
        $this->assertSame(200, $me->getStatusCode());

        // And now it's a normal account: setting it here again is refused.
        $csrf = $me->getHeaderLine('X-CSRF-Token');
        $again = $this->setPassword([$response, $csrf], ['password' => 'x-another-one', 'password_confirmation' => 'x-another-one']);
        $this->assertSame(403, $again->getStatusCode());
    }

    #[Test]
    public function remember_me_survives_setting_the_password()
    {
        $response = $this->setPassword($this->browser('bnetter', true), ['password' => 'brand-new-secret', 'password_confirmation' => 'brand-new-secret']);

        $this->assertSame(204, $response->getStatusCode());
        $this->assertStringContainsString('flarum_remember=', $response->getHeaderLine('Set-Cookie'));
        $this->assertSame(1, RememberAccessToken::query()->where('user_id', 3)->count());
    }

    #[Test]
    public function the_endpoint_refuses_guests_api_tokens_missing_csrf_and_members_with_a_password()
    {
        $body = ['password' => 'brand-new-secret', 'password_confirmation' => 'brand-new-secret'];

        $this->assertSame(401, $this->setPassword($this->browser(), $body)->getStatusCode(), 'guest');
        $this->assertSame(403, $this->setPassword($this->browser('normal'), $body)->getStatusCode(), 'member with a password');

        $viaToken = $this->send($this->request('POST', '/api/armory/password', ['authenticatedAs' => 3, 'json' => $body]));
        $this->assertSame(403, $viaToken->getStatusCode(), 'CSRF-exempt request');

        $this->database()->table('access_tokens')->insert(['token' => 'header-token-for-member-3', 'user_id' => 3, 'type' => 'session', 'created_at' => date('Y-m-d H:i:s'), 'last_activity_at' => date('Y-m-d H:i:s')]);
        $viaHeader = $this->send($this->request('POST', '/api/armory/password', ['json' => $body])->withHeader('Authorization', 'Token header-token-for-member-3'));
        $this->assertSame(403, $viaHeader->getStatusCode(), 'Authorization-header token');

        [$cookies] = $this->browser('bnetter');
        $noCsrf = $this->send($this->requestWithCookiesFrom($this->request('POST', '/api/armory/password', ['json' => $body]), $cookies));
        $this->assertSame(400, $noCsrf->getStatusCode(), 'no CSRF token');

        $this->assertTrue($this->checkPassword(3, 'too-obscure'));
        $this->assertTrue($this->pending(3));
    }

    #[Test]
    public function core_password_rules_apply_and_tries_are_limited()
    {
        $browser = $this->browser('bnetter');

        $this->assertSame(422, $this->setPassword($browser, ['password' => 'short', 'password_confirmation' => 'short'])->getStatusCode());
        $this->assertSame(422, $this->setPassword($browser, ['password' => 'long-enough-1', 'password_confirmation' => 'long-enough-2'])->getStatusCode());
        $this->assertSame(422, $this->setPassword($browser, ['password_confirmation' => 'x'])->getStatusCode());
        $this->assertTrue($this->pending(3));

        $this->setPassword($browser, ['password' => 'x', 'password_confirmation' => 'x']);
        $this->setPassword($browser, ['password' => 'x', 'password_confirmation' => 'x']);
        $this->assertSame(429, $this->setPassword($browser, ['password' => 'brand-new-secret', 'password_confirmation' => 'brand-new-secret'])->getStatusCode());
        $this->assertTrue($this->checkPassword(3, 'too-obscure'));
    }

    #[Test]
    public function any_other_password_change_takes_the_member_off_the_list()
    {
        // An admin setting it (Forgot password goes through the same core event).
        $response = $this->send($this->request('PATCH', '/api/users/3', [
            'authenticatedAs' => 1,
            'json' => ['data' => ['attributes' => ['password' => 'set-by-an-admin']]],
        ]));

        $this->assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        $this->assertFalse($this->pending(3));
    }

    #[Test]
    public function the_migration_backfills_existing_battlenet_members_once()
    {
        $this->database()->table('armory_password_pending')->delete();
        $this->database()->table('login_providers')->insert(['user_id' => 2, 'provider' => 'google', 'identifier' => 'g-1']);

        $migration = include __DIR__.'/../../../migrations/2026_12_03_000001_create_armory_password_pending.php';
        $migration['up']($this->database()->getSchemaBuilder());
        $migration['up']($this->database()->getSchemaBuilder()); // re-run is harmless

        $this->assertSame([3], $this->database()->table('armory_password_pending')->pluck('user_id')->map(fn ($id) => (int) $id)->all());
    }
}
