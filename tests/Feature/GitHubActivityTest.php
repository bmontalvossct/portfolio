<?php

namespace Tests\Feature;

use App\Support\Profile\GitHubContributionService;
use App\Support\Profile\VersionedPortfolioContent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use ReflectionProperty;
use Tests\TestCase;

class GitHubActivityTest extends TestCase
{
    use RefreshDatabase;

    private const USERNAME = 'bmontalvossct';

    private const CACHE_KEY = 'portfolio.github.bmontalvossct';

    private const CALENDAR = '<h2 id="js-contribution-activity-description">7 contributions in the last year</h2><table><td data-date="2026-11-30" data-level="1"></td><td data-date="2026-12-01" data-level="3"></td></table>';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Http::preventStrayRequests();
    }

    public function test_cold_homepage_does_not_wait_for_or_request_github(): void
    {
        $this->withoutSnapshot();
        $outboundRequests = 0;
        Http::fake(function () use (&$outboundRequests) {
            $outboundRequests++;
            usleep(250000);

            return Http::response(self::CALENDAR);
        });

        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('githubActivity.source', 'empty')
            ->where('githubNeedsRefresh', true));

        $this->assertSame(0, $outboundRequests);
        Http::assertNothingSent();
        $this->assertNull(Cache::get(self::CACHE_KEY), 'The local fallback must not prevent a later live fetch.');
    }

    public function test_warm_homepage_preserves_cached_activity_without_fetching(): void
    {
        $activity = $this->cachedActivity();
        Cache::put(self::CACHE_KEY, $activity, now()->addHour());

        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('githubActivity', $activity)
            ->where('githubNeedsRefresh', false));

        Http::assertNothingSent();
    }

    public function test_cold_homepage_preserves_a_truthfully_labelled_local_snapshot(): void
    {
        $this->withSnapshot();

        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('githubActivity.source', 'snapshot')
            ->where('githubActivity.total', 7)
            ->where('githubActivity.to', '2026-12-01')
            ->where('githubNeedsRefresh', true));

        Http::assertNothingSent();
    }

    public function test_public_endpoint_fetches_only_the_configured_profile_and_caches_it(): void
    {
        $this->withoutSnapshot();
        Http::fake(['github.com/users/bmontalvossct/contributions' => Http::response(self::CALENDAR)]);

        $this->getJson('/github-activity?username=attacker&url=https://attacker.example/private')
            ->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive')
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('githubActivity.username', self::USERNAME)
            ->assertJsonPath('githubActivity.source', 'github')
            ->assertJsonPath('githubActivity.total', 7)
            ->assertJsonPath('githubNeedsRefresh', false)
            ->assertJsonMissingPath('githubActivity.token');

        Http::assertSentCount(1);
        Http::assertSent(fn ($request): bool => $request->url() === 'https://github.com/users/bmontalvossct/contributions');
        $this->assertSame('github', Cache::get(self::CACHE_KEY)['source']);

        $this->getJson('/github-activity')->assertOk()->assertJsonPath('githubActivity.total', 7);
        Http::assertSentCount(1);
    }

    public function test_public_endpoint_does_not_wait_for_an_existing_refresh_lock(): void
    {
        $this->withoutSnapshot();
        $lock = Cache::lock('portfolio.github.fetch.'.self::USERNAME, 20);
        $this->assertTrue($lock->get());

        try {
            $this->getJson('/github-activity')->assertOk()
                ->assertJsonPath('githubActivity.source', 'empty')
                ->assertJsonPath('githubNeedsRefresh', true);
            Http::assertNothingSent();
        } finally {
            $lock->release();
        }
    }

    public function test_public_endpoint_returns_unavailable_without_fake_current_counts_when_github_fails(): void
    {
        $this->withoutSnapshot();
        Http::fake(['github.com/users/*/contributions' => Http::response('', 503)]);

        $this->getJson('/github-activity')->assertOk()
            ->assertJsonPath('githubActivity.source', 'empty')
            ->assertJsonPath('githubNeedsRefresh', true);

        Http::assertSentCount(1);
        $this->assertTrue(Cache::lock('portfolio.github.fetch.'.self::USERNAME, 20)->get(), 'The failed request must release its lock.');
    }

    public function test_failed_live_fetch_preserves_snapshot_source_and_dates(): void
    {
        $this->withSnapshot();
        Http::fake(['github.com/users/*/contributions' => Http::response('', 503)]);

        $this->getJson('/github-activity')->assertOk()
            ->assertJsonPath('githubActivity.source', 'snapshot')
            ->assertJsonPath('githubActivity.total', 7)
            ->assertJsonPath('githubActivity.to', '2026-12-01')
            ->assertJsonPath('githubNeedsRefresh', true);
    }

    public function test_invalid_configured_username_never_fetches_or_builds_a_snapshot_path(): void
    {
        $this->withUsername('../private?url=https://attacker.example');

        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('githubActivity', null)
            ->where('githubNeedsRefresh', false));
        $this->getJson('/github-activity')->assertOk()
            ->assertExactJson(['githubActivity' => null, 'githubNeedsRefresh' => false]);
        Http::assertNothingSent();
    }

    public function test_live_cache_expiration_schedules_a_new_viewport_fetch_without_a_homepage_request(): void
    {
        $this->withoutSnapshot();
        Cache::put(self::CACHE_KEY, $this->cachedActivity(), now()->addMinute());
        $this->travel(2)->minutes();

        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('githubActivity.source', 'empty')
            ->where('githubNeedsRefresh', true));
        Http::assertNothingSent();

        Http::fake(['github.com/users/*/contributions' => Http::response(self::CALENDAR)]);
        $this->getJson('/github-activity')->assertOk()
            ->assertJsonPath('githubActivity.source', 'github')
            ->assertJsonPath('githubNeedsRefresh', false);
        Http::assertSentCount(1);
    }

    public function test_explicit_refresh_failure_does_not_replace_a_successful_cache(): void
    {
        $this->withoutSnapshot();
        $activity = $this->cachedActivity();
        Cache::put(self::CACHE_KEY, $activity, now()->addHour());
        Http::fake(['github.com/users/*/contributions' => Http::response('', 503)]);

        $result = app(GitHubContributionService::class)->refreshForUser(self::USERNAME);

        $this->assertSame('empty', $result['source']);
        $this->assertSame($activity, Cache::get(self::CACHE_KEY));
    }

    public function test_public_endpoint_is_rate_limited(): void
    {
        Cache::put(self::CACHE_KEY, $this->cachedActivity(), now()->addHour());

        for ($i = 0; $i < 20; $i++) {
            $this->getJson('/github-activity')->assertOk();
        }

        $this->getJson('/github-activity')->assertTooManyRequests();
        Http::assertNothingSent();
    }

    private function withoutSnapshot(): void
    {
        File::partialMock()->shouldReceive('exists')->with(storage_path('app/imports/github-contributions-'.self::USERNAME.'.html'))->andReturnFalse();
    }

    private function withSnapshot(): void
    {
        $path = storage_path('app/imports/github-contributions-'.self::USERNAME.'.html');
        File::partialMock()->shouldReceive('exists')->with($path)->andReturnTrue();
        File::shouldReceive('get')->with($path)->andReturn(self::CALENDAR);
    }

    private function withUsername(?string $username): void
    {
        $content = app(VersionedPortfolioContent::class);
        $profile = array_replace($content->get('profile'), ['github_username' => $username]);
        (new ReflectionProperty($content, 'content'))->setValue($content, ['profile' => $profile]);
        app()->instance(VersionedPortfolioContent::class, $content);
    }

    private function cachedActivity(): array
    {
        return [
            'username' => self::USERNAME,
            'profile_url' => 'https://github.com/'.self::USERNAME,
            'source' => 'github',
            'total' => 7,
            'from' => '2026-11-30',
            'to' => '2026-12-01',
            'weeks' => [['start_date' => '2026-11-29', 'days' => [['date' => '2026-11-30', 'level' => 1], ['date' => '2026-12-01', 'level' => 3]]]],
        ];
    }
}
