<?php

namespace App\Http\Controllers;

use App\Support\Profile\VersionedPortfolioContent;
use Illuminate\Http\Response;

class AgentDiscoveryController extends Controller
{
    public function __invoke(): Response
    {
        $content = app(VersionedPortfolioContent::class);
        $profile = (object) $content->get('profile');
        $baseUrl = rtrim((string) config('seo.base_url', config('app.url')), '/');
        $name = $this->text($profile->display_name ?? 'Britt Kristoff B. Montalvo, MSIT');
        $summary = $this->text($profile->bio
            ?? 'Information technology professional focused on digital transformation, information systems, data, health informatics, networking, research, and visual communication.');

        $lines = [
            "# {$name}",
            '',
            "> {$summary}",
            '',
            'This guide summarizes the public portfolio snapshot shipped with this site. Use the linked sources for context and current details. Acceptance or approval for publication does not establish publication or indexing.',
            '',
            '## Canonical pages',
            '- '.$this->link('Portfolio', $baseUrl.'/'),
            '- '.$this->link('Services', $baseUrl.'/services'),
            '- '.$this->link('Creative portfolio', $baseUrl.'/#designs'),
            '- '.$this->link('Professional badges', $baseUrl.'/badges'),
            '- '.$this->link('Certificates and continuing education', $baseUrl.'/certifications'),
            '- '.$this->link('XML sitemap', $baseUrl.'/sitemap.xml'),
            '',
            '## Skills',
            $this->text(implode(', ', $profile->skills ?? [])),
            '',
            '## Services',
        ];

        foreach (config('service_catalog', []) as $service) {
            $lines[] = '- '.$this->link($service['title'], $baseUrl.'/services#'.$service['key'])
                .': '.$this->text($service['summary']);
        }

        $lines[] = '';
        $lines[] = '## Selected projects';
        foreach ($content->get('projects') as $project) {
            $line = '- '.$this->text($project['title']).': '.$this->text($project['summary'] ?? '');
            foreach (['url' => 'Project', 'repo_url' => 'Source repository'] as $field => $label) {
                if ($url = $this->publicUrl($project[$field] ?? null)) {
                    $line .= ' '.$this->link($label, $url).'.';
                }
            }
            $lines[] = $line;
        }

        $lines[] = '';
        $lines[] = '## Research and publications';
        foreach ($content->get('publishedWorks') as $work) {
            $line = '- '.$this->text($work['title']).'. Portfolio status / issue: '
                .$this->text($work['publication'] ?? 'Status not recorded').'.';
            if (($work['type'] ?? '') !== 'digital_magazine' && empty($work['published_on'])) {
                $line .= ' Final publication date is not recorded in this snapshot.';
            }
            if ($url = $this->publicUrl($work['external_url'] ?? null)) {
                $line .= ' '.$this->link('Source', $url).'.';
            }
            $lines[] = $line;
        }

        $lines[] = '';
        $lines[] = '## External profiles';
        foreach ($profile->external_links ?? [] as $external) {
            if ($url = $this->publicUrl($external['url'] ?? null)) {
                $lines[] = '- '.$this->link($external['label'], $url);
            }
        }

        $lines = [
            ...$lines,
            '',
            '## Engagement',
            '- Engagements are scoped to the client need and desired outcome.',
            '- Use the Services page to request a quote.',
            '',
            '## Contact',
            '- Email: '.$this->text($profile->email ?? 'inquiries@brittmontalvo.dev'),
            '- Location: '.$this->text($profile->location ?? 'Philippines'),
            '',
            '## Attribution',
            "- Preferred name: {$name}",
            '- Primary source: '.$this->link('Portfolio', $baseUrl.'/'),
            '- Use the canonical pages above when citing this portfolio.',
            '',
        ];

        return response(implode("\n", $lines), 200)
            ->header('Content-Type', 'text/plain; charset=UTF-8')
            ->header('Cache-Control', 'public, max-age=3600');
    }

    private function text(string $value): string
    {
        $value = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value) ?? '';

        return str_replace(['\\', '[', ']', '<', '>'], ['\\\\', '\\[', '\\]', '&lt;', '&gt;'], trim($value));
    }

    private function link(string $label, string $url): string
    {
        $url = str_replace(['\\', '(', ')', '<', '>'], ['%5C', '%28', '%29', '%3C', '%3E'], $url);

        return '['.$this->text($label).']('.$url.')';
    }

    private function publicUrl(?string $url): ?string
    {
        if (! is_string($url)
            || filter_var($url, FILTER_VALIDATE_URL) === false
            || preg_match('/[\x00-\x20\x7F]/', $url) === 1
            || strtolower((string) parse_url($url, PHP_URL_SCHEME)) !== 'https'
            || parse_url($url, PHP_URL_USER) !== null
            || parse_url($url, PHP_URL_PASS) !== null) {
            return null;
        }

        return $url;
    }
}
