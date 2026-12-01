<?php

namespace Tests\Feature;

use App\Support\Profile\VersionedPortfolioContent;
use DOMDocument;
use DOMXPath;
use ReflectionProperty;
use Tests\TestCase;

class DiscoveryFilesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['seo.base_url' => 'https://brittmontalvo.dev']);
    }

    public function test_sitemap_has_exactly_the_canonical_pages_and_no_invented_timestamps(): void
    {
        $response = $this->withHeader('Host', 'attacker.example')
            ->get('/sitemap.xml?host=attacker.example&url=https://attacker.example')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
            ->assertHeader('Cache-Control', 'max-age=3600, public');
        $xpath = $this->xml($response->getContent());

        $this->assertSame([
            'https://brittmontalvo.dev/',
            'https://brittmontalvo.dev/services',
            'https://brittmontalvo.dev/badges',
            'https://brittmontalvo.dev/certifications',
        ], array_map(fn ($node) => $node->textContent, iterator_to_array($xpath->query('/s:urlset/s:url/s:loc'))));
        $this->assertSame(0, $xpath->query('//s:lastmod|//s:priority|//s:changefreq')->length);
        $this->assertStringNotContainsString('attacker.example', $response->getContent());
        $this->assertGreaterThan(0, $xpath->query('//image:loc')->length);
        $this->assertStringContainsString('https://brittmontalvo.dev/images/profile-white-outfit.webp', $response->getContent());
        $this->assertStringNotContainsString('/images/profile-avatar.jpg', $response->getContent());

        foreach ($xpath->query('//image:loc') as $image) {
            $path = parse_url($image->textContent, PHP_URL_PATH);
            $this->assertSame('brittmontalvo.dev', parse_url($image->textContent, PHP_URL_HOST));
            $this->assertFileExists(public_path(ltrim($path, '/')));
            $this->assertStringNotContainsString('/storage/', $path);
        }
    }

    public function test_sitemap_rejects_nonpublic_or_unsafe_images_and_escapes_and_deduplicates_artwork(): void
    {
        $title = 'Art & <Research> "preview"';
        $valid = '/images/profile-avatar.jpg';
        $this->assertFileExists(public_path(ltrim($valid, '/')));
        $unsafe = [
            '//attacker.example/image.jpg',
            'https://attacker.example/image.jpg',
            'https://brittmontalvo.dev/images/profile-avatar.jpg',
            '/storage/certificates/private.jpg',
            '/media/thumbnail?url=https://attacker.example/image.jpg',
            '/images/../storage/certificates/private.jpg',
            '/images/../images/profile-avatar.jpg',
            '/images/%2e%2e/storage/certificates/private.jpg',
            '/images/%252e%252e/private.jpg',
            '/images/..\\storage\\private.jpg',
            '/images/profile-avatar.jpg?private=secret',
            '/images/profile-avatar.jpg#fragment',
            '/images/nonexistent-discovery-test.jpg',
            '/images/private.pdf',
            '/repository-media/portfolio/certificates/private.jpg',
        ];
        $this->snapshot([
            'profile' => ['display_name' => $title, 'avatar_url' => $valid],
            'projects' => array_map(fn ($url) => ['title' => 'Unsafe', 'thumbnail_url' => $url], $unsafe),
            'publishedWorks' => [['title' => 'Duplicate', 'cover_url' => $valid]],
        ]);

        $response = $this->get('/sitemap.xml')->assertOk();
        $xpath = $this->xml($response->getContent());
        $locations = array_map(fn ($node) => $node->textContent, iterator_to_array($xpath->query('//image:loc')));
        $this->assertContains('https://brittmontalvo.dev'.$valid, $locations);
        $this->assertSame($locations, array_values(array_unique($locations)));
        foreach ($unsafe as $url) {
            $this->assertNotContains('https://brittmontalvo.dev'.$url, $locations);
        }
        $this->assertSame($title, $xpath->evaluate('string((//image:title)[1])'));
    }

    public function test_llms_guide_links_public_snapshot_content_and_qualifies_research_status(): void
    {
        $response = $this->withHeader('Host', 'attacker.example')
            ->get('/llms.txt?url=https://attacker.example')
            ->assertOk()
            ->assertHeader('Content-Type', 'text/plain; charset=UTF-8');
        $guide = $response->getContent();
        $content = app(VersionedPortfolioContent::class);

        foreach (['Portfolio' => '/', 'Services' => '/services', 'Professional badges' => '/badges', 'XML sitemap' => '/sitemap.xml'] as $label => $path) {
            $this->assertStringContainsString("[{$label}](https://brittmontalvo.dev{$path})", $guide);
        }
        foreach ($content->get('projects') as $project) {
            $this->assertStringContainsString($project['title'], $guide);
        }
        foreach ($content->get('publishedWorks') as $work) {
            $this->assertStringContainsString($work['title'], $guide);
            $this->assertStringContainsString($work['publication'], $guide);
        }
        $this->assertStringContainsString('Laravel and PHP', $guide);
        $this->assertStringContainsString('[GitHub](https://github.com/bmontalvossct)', $guide);
        $this->assertStringContainsString('Final publication date is not recorded', $guide);
        $this->assertStringContainsString('Acceptance or approval for publication does not establish publication or indexing.', $guide);
        $this->assertStringNotContainsString('attacker.example', $guide);
        $this->assertStringNotContainsString('/storage/', $guide);
        $this->assertStringNotContainsString('/media/thumbnail', $guide);
    }

    public function test_llms_guide_selects_fields_without_dumping_private_records_or_unsafe_links(): void
    {
        $this->snapshot([
            'profile' => [
                'display_name' => 'Public Name', 'bio' => 'Public bio', 'skills' => ['Public skill'],
                'admin_token' => 'PRIVATE-TOKEN',
                'external_links' => [
                    ['label' => 'Allowed', 'url' => 'https://example.org/profile'],
                    ['label' => 'Unsafe', 'url' => 'javascript:alert(1)'],
                    ['label' => 'Credentials', 'url' => 'https://user:password@example.org/profile'],
                    ['label' => 'Insecure', 'url' => 'http://example.org/profile'],
                ],
            ],
            'projects' => [[
                'title' => 'Public Project', 'summary' => 'Public summary',
                'url' => 'data:text/html,UNSAFE-PROJECT', 'repo_url' => 'https://github.com/example/project',
                'private_notes' => 'PRIVATE-PROJECT',
            ]],
            'publishedWorks' => [[
                'title' => 'Pending research', 'publication' => 'Accepted', 'published_on' => null,
                'external_url' => 'javascript:UNSAFE-WORK', 'local_path' => 'PRIVATE-WORK',
            ]],
            'certificates' => [['verification_code' => 'PRIVATE-CERTIFICATE', 'file_url' => '/storage/private.pdf']],
            'guestbookEntries' => [['email' => 'PRIVATE-GUESTBOOK']],
        ]);

        $guide = $this->get('/llms.txt')->assertOk()->getContent();
        $this->assertStringContainsString('[Allowed](https://example.org/profile)', $guide);
        $this->assertStringContainsString('[Source repository](https://github.com/example/project)', $guide);
        foreach (['PRIVATE-', 'javascript:', 'data:text/', 'user:password', '[Unsafe]', '[Credentials]', '[Insecure]', 'UNSAFE-', '/storage/'] as $private) {
            $this->assertStringNotContainsString($private, $guide);
        }
    }

    public function test_effective_robots_rules_keep_public_discovery_open_and_exclude_operational_routes_for_every_bot(): void
    {
        $robots = file_get_contents(public_path('robots.txt'));
        $this->assertStringContainsString('Sitemap: https://brittmontalvo.dev/sitemap.xml', $robots);
        foreach ([
            'UnknownCrawler/1.0', 'OAI-SearchBot', 'GPTBot', 'ChatGPT-User', 'OAI-AdsBot',
            'ClaudeBot', 'Claude-SearchBot', 'Claude-User', 'PerplexityBot', 'Perplexity-User',
            'Google-Extended', 'Applebot-Extended',
        ] as $agent) {
            foreach (['/', '/services', '/badges', '/certifications', '/llms.txt', '/sitemap.xml', '/images/profile-avatar.jpg'] as $path) {
                $this->assertTrue($this->robotsAllows($robots, $agent, $path), "{$agent} should crawl {$path}");
            }
            foreach (['/admin', '/up', '/viewer-presence', '/visitor-connection', '/github-activity', '/media/thumbnail', '/guestbook', '/inquiry'] as $path) {
                foreach ([$path, $path.'/nested', $path.'?source=bot'] as $request) {
                    $this->assertFalse($this->robotsAllows($robots, $agent, $request), "{$agent} should skip {$request}");
                }
            }
        }
    }

    private function snapshot(array $snapshot): void
    {
        $content = new VersionedPortfolioContent;
        $snapshot['profile'] = array_replace($content->get('profile'), $snapshot['profile'] ?? []);
        (new ReflectionProperty($content, 'content'))->setValue($content, $snapshot);
        $this->app->instance(VersionedPortfolioContent::class, $content);
    }

    private function xml(string $xml): DOMXPath
    {
        $document = new DOMDocument;
        $this->assertTrue($document->loadXML($xml, LIBXML_NONET));
        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('s', 'http://www.sitemaps.org/schemas/sitemap/0.9');
        $xpath->registerNamespace('image', 'http://www.google.com/schemas/sitemap-image/1.1');

        return $xpath;
    }

    /** Evaluate the most specific user-agent group and longest matching path rule. */
    private function robotsAllows(string $robots, string $agent, string $path): bool
    {
        $groups = [];
        $group = ['agents' => [], 'rules' => []];
        foreach (preg_split('/\R/', $robots) as $line) {
            $line = trim(explode('#', $line, 2)[0]);
            if (! str_contains($line, ':')) {
                continue;
            }
            [$key, $value] = array_map('trim', explode(':', $line, 2));
            $key = strtolower($key);
            if ($key === 'user-agent') {
                if ($group['rules'] !== []) {
                    $groups[] = $group;
                    $group = ['agents' => [], 'rules' => []];
                }
                $group['agents'][] = strtolower($value);
            } elseif (in_array($key, ['allow', 'disallow'], true) && $value !== '') {
                $group['rules'][] = ['allow' => $key === 'allow', 'path' => $value];
            }
        }
        $groups[] = $group;
        $specificity = -1;
        $rules = [];
        foreach ($groups as $candidate) {
            foreach ($candidate['agents'] as $token) {
                if ($token !== '*' && ! str_contains(strtolower($agent), $token)) {
                    continue;
                }
                $length = $token === '*' ? 0 : strlen($token);
                if ($length > $specificity) {
                    $specificity = $length;
                    $rules = [];
                }
                if ($length === $specificity) {
                    $rules = [...$rules, ...$candidate['rules']];
                }
            }
        }
        $allowed = true;
        $longest = -1;
        foreach ($rules as $rule) {
            $length = strlen($rule['path']);
            if (str_starts_with($path, $rule['path']) && ($length > $longest || ($length === $longest && $rule['allow']))) {
                $allowed = $rule['allow'];
                $longest = $length;
            }
        }

        return $allowed;
    }
}
