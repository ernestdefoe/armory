<?php

namespace ErnestDefoe\Armory\Tests\integration\api;

use ErnestDefoe\Armory\BlizzardApi;
use ErnestDefoe\Armory\GuildRoster;
use ErnestDefoe\Armory\RaidRecap;
use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\Testing\integration\TestCase;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\Test;

/**
 * WoW: Forever (beta): rulesets instead of realms. Forever namespaces are
 * `{kind}-forever-{region}`, characters are `/profile/wow/character/{name}-{surname}`
 * and guilds `/data/wow/guild/{guild}`. Retail requests must not change.
 */
class ForeverTest extends TestCase
{
    /** @var list<\Psr\Http\Message\RequestInterface> */
    private array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('ernestdefoe-armory');
        $this->setting('armory.client_id', 'test-client');
        $this->setting('armory.client_secret', 'test-secret');
        $this->setting('armory.guild_name', 'Knights of Camelot');
    }

    /** The real API service, its HTTP client answering $bodies in turn and recording each request. */
    private function api(array $bodies): BlizzardApi
    {
        $container = $this->app()->getContainer();
        $stack = HandlerStack::create(new MockHandler(array_map(fn ($b) => new Response(200, [], json_encode($b)), $bodies)));
        $stack->push(Middleware::history($this->sent));

        $api = new class($container->make(SettingsRepositoryInterface::class), null, $stack) extends BlizzardApi {
            public function __construct(SettingsRepositoryInterface $settings, $cache, HandlerStack $stack)
            {
                parent::__construct($settings, $cache);
                $this->http = new Client(['handler' => $stack, 'http_errors' => false]);
            }

            public function clientToken(): ?string
            {
                return 'app-token';
            }
        };
        $container->instance(BlizzardApi::class, $api);

        return $api;
    }

    private function sent(int $i): array
    {
        $uri = $this->sent[$i]['request']->getUri();
        parse_str($uri->getQuery(), $query);

        return [$uri->getPath(), $query['namespace'] ?? null];
    }

    #[Test]
    public function retail_requests_are_unchanged()
    {
        $api = $this->api([[], [], ['price' => 1]]);

        $api->character('us', 'area-52', 'Frostbolt');
        $api->guildRoster('us', 'area-52', 'knights-of-camelot');
        $api->tokenPrice('us');

        $this->assertSame(['/profile/wow/character/area-52/frostbolt', 'profile-us'], $this->sent(0));
        $this->assertSame(['/data/wow/guild/area-52/knights-of-camelot/roster', 'profile-us'], $this->sent(1));
        $this->assertSame(['/data/wow/token/index', 'dynamic-us'], $this->sent(2));
    }

    #[Test]
    public function forever_uses_its_namespaces_and_realmless_paths()
    {
        $this->setting('armory.game', 'forever');
        $api = $this->api([[], [], [], ['price' => 1]]);

        $api->character('eu', 'normal', 'Judy Judgement');
        $api->equipment('eu', 'normal', 'judy-judgement');
        $api->guildRoster('eu', 'forever', 'knights-of-camelot');
        $api->tokenPrice('eu');

        $this->assertSame(['/profile/wow/character/judy-judgement', 'profile-forever-eu'], $this->sent(0));
        $this->assertSame(['/profile/wow/character/judy-judgement/equipment', 'profile-forever-eu'], $this->sent(1));
        $this->assertSame(['/data/wow/guild/knights-of-camelot/roster', 'profile-forever-eu'], $this->sent(2));
        $this->assertSame(['/data/wow/token/index', 'dynamic-forever-eu'], $this->sent(3));
    }

    #[Test]
    public function a_forever_roster_needs_no_realm_and_keeps_surnames()
    {
        $this->setting('armory.game', 'forever');
        $this->setting('armory.guild_realm', 'Normal');
        $this->api([[
            'guild' => ['name' => 'Knights of Camelot', 'ruleset' => ['id' => 2, 'name' => 'Normal']],
            'members' => [
                ['rank' => 0, 'character' => ['name' => 'Judy', 'surname' => 'Judgement', 'slug' => 'judy-judgement', 'level' => 60, 'playable_class' => ['id' => 2], 'ruleset' => ['id' => 2, 'name' => 'Normal']]],
            ],
        ]]);

        $roster = $this->app()->getContainer()->make(GuildRoster::class)->roster(true);

        $this->assertSame('/data/wow/guild/knights-of-camelot/roster', $this->sent(0)[0], 'The guild realm setting is ignored on Forever');
        $this->assertSame('normal', $roster['realm']);
        $this->assertSame('Judy Judgement', $roster['members'][0]['name']);
        $this->assertSame('normal', $roster['members'][0]['realm']);
        $this->assertTrue($this->app()->getContainer()->make(GuildRoster::class)->isMember('normal', 'Judy Judgement'));
    }

    #[Test]
    public function the_character_helpers_read_forever_entries()
    {
        $this->assertSame('judy-judgement', BlizzardApi::foreverSlug('Judy Judgement'));
        $this->assertSame('judy-judgement', BlizzardApi::foreverSlug('judy-judgement'));
        $this->assertSame('Judy Judgement', BlizzardApi::foreverName(['name' => 'Judy', 'surname' => 'Judgement']));
        $this->assertSame('roleplay-pvp', BlizzardApi::foreverRuleset(['ruleset' => ['id' => 15, 'name' => 'Roleplay PvP']]));
        $this->assertSame('forever', BlizzardApi::foreverRuleset([]));
    }

    #[Test]
    public function raid_recaps_stay_off_on_forever()
    {
        $this->setting('armory.wcl_enabled', '1');
        $this->setting('armory.wcl_client_id', 'wcl');
        $this->setting('armory.wcl_client_secret', 'wcl');
        $recap = $this->app()->getContainer()->make(RaidRecap::class);
        $this->assertTrue($recap->enabled(), 'On Retail the same settings turn recaps on');

        $this->app()->getContainer()->make(SettingsRepositoryInterface::class)->set('armory.game', 'forever');
        $this->assertFalse($recap->enabled());
    }

    #[Test]
    public function the_forum_knows_the_game()
    {
        $this->setting('armory.game', 'forever');
        $forum = json_decode((string) $this->send($this->request('GET', '/api'))->getBody(), true);

        $this->assertSame('forever', $forum['data']['attributes']['armory.game']);
    }
}
