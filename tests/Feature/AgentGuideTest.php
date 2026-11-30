<?php

namespace Tests\Feature;

use App\Support\Seo\AgentGuide;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AgentGuideTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['seo.base_url' => 'https://brittmontalvo.dev']);
    }

    public function test_committed_static_guide_matches_current_public_sources_and_fallback(): void
    {
        $guide = file_get_contents(public_path('llms.txt'));
        $this->assertSame(app(AgentGuide::class)->render(), $guide, 'Run php artisan portfolio:generate-agent-guide before releasing changed public content.');
        $this->withHeader('Host', 'attacker.example')
            ->get('/llms.txt?origin=https://attacker.example')
            ->assertOk()
            ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
            ->assertContent($guide);
    }

    public function test_static_guide_has_one_title_summary_and_markdown_link_lists_under_each_section(): void
    {
        $guide = file_get_contents(public_path('llms.txt'));
        $this->assertStringStartsWith('# ', $guide);
        $this->assertSame(1, preg_match_all('/^# [^\r\n]+$/m', $guide));
        $this->assertSame(1, preg_match_all('/^> [^\r\n]+$/m', $guide));
        $this->assertLessThan(strpos($guide, "\n## "), strpos($guide, '> '));
        $this->assertSame(1, preg_match('//u', $guide));

        $sections = preg_split('/^## /m', $guide);
        $this->assertCount(7, $sections);
        array_shift($sections);
        $links = 0;
        foreach ($sections as $section) {
            $lines = explode("\n", trim($section));
            $this->assertNotEmpty(array_shift($lines));
            $this->assertNotEmpty($lines);
            foreach (array_filter($lines) as $line) {
                $this->assertMatchesRegularExpression('/^- \[(?:\\\\.|[^\]])+\]\(https:\/\/[^\s)]+\)(?:: .+)?$/u', $line);
                $links++;
            }
        }
        $this->assertGreaterThan(20, $links);
    }

    public function test_generator_writes_only_its_fixed_local_file_without_queries_or_network_calls(): void
    {
        Http::preventStrayRequests();
        $queries = [];
        DB::listen(function ($query) use (&$queries): void {
            $queries[] = $query->sql;
        });
        $directory = tempnam(sys_get_temp_dir(), 'portfolio-agent-guide-');
        $this->assertNotFalse($directory);
        unlink($directory);
        mkdir($directory);
        $originalPublicPath = public_path();

        try {
            $this->app->usePublicPath($directory);
            $this->artisan('portfolio:generate-agent-guide')->assertSuccessful();
            $first = file_get_contents($directory.'/llms.txt');
            $this->assertSame(app(AgentGuide::class)->render(), $first);
            $this->artisan('portfolio:generate-agent-guide')->assertSuccessful();
            $this->assertSame($first, file_get_contents($directory.'/llms.txt'));
            $this->assertSame(['llms.txt'], array_values(array_diff(scandir($directory), ['.', '..'])));
            $this->assertSame([], $queries);
        } finally {
            $this->app->usePublicPath($originalPublicPath);
            if (is_file($directory.'/llms.txt')) {
                unlink($directory.'/llms.txt');
            }
            rmdir($directory);
        }
    }
}
