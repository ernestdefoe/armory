<?php

namespace ErnestDefoe\Armory\Tests\integration\api;

use ErnestDefoe\Armory\BlizzardApi;
use FastRoute\BadRouteException;
use Flarum\Http\RouteCollection;
use Flarum\Testing\integration\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * Armory beside fof/oauth, enabled before or after it (edonline d/71 #6): the
 * forum must boot, and Battle.net sign-in plus the required-password step must
 * work, whatever the load order. fof/oauth before 2.0.2 registered a catch-all
 * `/auth/{provider}`, and a static `/auth/battlenet` defined after it stopped
 * FastRoute from building the routes, which took the whole forum down.
 */
class FofOauthTest extends TestCase
{
    public static function loadOrders(): array
    {
        return [
            'fof/oauth first' => [['fof-oauth', 'ernestdefoe-armory']],
            'Armory first' => [['ernestdefoe-armory', 'fof-oauth']],
        ];
    }

    private function boot(array $order): void
    {
        $this->extension(...$order);
        $this->setting('armory.client_id', 'test-client');
        $this->setting('armory.client_secret', 'test-secret');
    }

    /** The forum's routes with a pre-2.0.2 fof/oauth catch-all defined before (or after) them. */
    private function buildWithCatchAll(bool $catchAllFirst, array $extra = []): void
    {
        $routes = new RouteCollection();
        $catchAll = fn () => $routes->get('/auth/{provider}', 'old-fof-oauth', 'handler');

        if ($catchAllFirst) {
            $catchAll();
        }
        foreach ($this->app()->getContainer()->make('flarum.forum.routes')->getRoutes() + $extra as $name => $route) {
            if ($name !== 'fof-oauth') {
                $routes->addRoute($route['method'], $route['path'], $name, 'handler');
            }
        }
        if (! $catchAllFirst) {
            $catchAll();
        }

        $routes->getRouteData();
    }

    #[Test]
    #[DataProvider('loadOrders')]
    public function the_forum_boots_in_either_order(array $order)
    {
        $this->boot($order);

        $this->assertSame(200, $this->send($this->request('GET', '/'))->getStatusCode());
        $this->assertSame(200, $this->send($this->request('GET', '/api'))->getStatusCode());
    }

    #[Test]
    #[DataProvider('loadOrders')]
    public function no_armory_route_can_be_shadowed_by_an_auth_catch_all(array $order)
    {
        $this->boot($order);

        // The guard detects the bug: Armory's old static route after the catch-all throws.
        try {
            $this->buildWithCatchAll(true, ['old-armory' => ['method' => 'GET', 'path' => '/auth/battlenet']]);
            $this->fail('A static /auth/battlenet after /auth/{provider} should be refused');
        } catch (BadRouteException $e) {
            $this->assertStringContainsString('/auth/battlenet', $e->getMessage());
        }

        // Armory's routes as they are now, with the catch-all on either side.
        $this->buildWithCatchAll(true);
        $this->buildWithCatchAll(false);
        $this->addToAssertionCount(1);
    }

    #[Test]
    #[DataProvider('loadOrders')]
    public function battlenet_sign_up_still_works_and_asks_for_a_password(array $order)
    {
        $this->boot($order);
        $container = $this->app()->getContainer();
        $container->instance(BlizzardApi::class, new class($container->make(BlizzardApi::class)) extends BlizzardApi {
            public function __construct(BlizzardApi $real)
            {
                foreach (get_object_vars($real) as $key => $value) {
                    $this->$key = $value;
                }
            }

            public function exchangeCode(string $code, string $redirectUri): ?array
            {
                return ['access_token' => 'user-token', 'expires_in' => 86400];
            }

            public function userInfo(string $userToken): ?array
            {
                return ['sub' => '7007', 'battletag' => 'Wynn#1234'];
            }
        });

        // Start: the log-in button's path sends the browser to Battle.net.
        $start = $this->send($this->request('GET', '/auth/battlenet/login'));
        $this->assertSame(302, $start->getStatusCode());
        $this->assertStringStartsWith('https://oauth.battle.net/authorize?', $start->getHeaderLine('Location'));
        parse_str((string) parse_url($start->getHeaderLine('Location'), PHP_URL_QUERY), $query);
        $this->assertStringEndsWith('/auth/battlenet/callback', $query['redirect_uri'], 'The Blizzard Redirect URL is unchanged');

        // Callback: a new Battle.net identity is handed to registration.
        $callback = $this->send($this->requestWithCookiesFrom(
            $this->request('GET', '/auth/battlenet/callback')->withQueryParams(['code' => 'the-code', 'state' => $query['state']]),
            $start
        ));
        parse_str((string) parse_url($callback->getHeaderLine('Location'), PHP_URL_QUERY), $back);
        $this->assertNotEmpty($back['_flarum_auth'] ?? null, $callback->getHeaderLine('Location'));

        // Sign-up with that token lands on the choose-a-password list.
        $initial = $this->send($this->request('GET', '/api'));
        $signUp = $this->send($this->requestWithCookiesFrom(
            $this->request('POST', '/api/users', ['json' => ['data' => ['attributes' => [
                'username' => 'Wynn', 'email' => 'wynn@machine.local', 'token' => $back['_flarum_auth'],
            ]]]])->withHeader('X-CSRF-Token', $initial->getHeaderLine('X-CSRF-Token')),
            $initial
        ));
        $this->assertSame(201, $signUp->getStatusCode(), (string) $signUp->getBody());
        $userId = (int) json_decode((string) $signUp->getBody(), true)['data']['id'];

        $this->assertTrue($this->database()->table('armory_password_pending')->where('user_id', $userId)->exists());
        $forum = json_decode((string) $this->send($this->request('GET', '/api', ['authenticatedAs' => $userId]))->getBody(), true);
        $this->assertTrue($forum['data']['attributes']['armoryNeedsPassword']);
    }

    #[Test]
    #[DataProvider('loadOrders')]
    public function the_old_start_path_is_left_to_fof_oauth(array $order)
    {
        $this->boot($order);

        $this->assertFalse($this->app()->getContainer()->make('flarum.forum.routes')->getRoutes()['armory.bnet.redirect.legacy'] ?? false);
    }
}
