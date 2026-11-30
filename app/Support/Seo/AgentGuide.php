<?php

namespace App\Support\Seo;

use App\Support\Profile\VersionedPortfolioContent;
use Illuminate\Support\Str;

/** A deterministic guide built exclusively from published portfolio content. */
class AgentGuide
{
    public function __construct(private VersionedPortfolioContent $content) {}

    public function render(): string
    {
        $profile = $this->content->get('profile');
        $baseUrl = rtrim((string) config('seo.base_url', config('app.url')), '/');
        $name = $this->text($profile['display_name'] ?? 'Britt Kristoff B. Montalvo, MSIT');
        $summary = $this->text($profile['bio']
            ?? 'Information technology professional focused on digital transformation, information systems, data, health informatics, networking, research, and visual communication.');

        $lines = [
            "# {$name}",
            '',
            "> {$summary}",
            '',
            'This guide summarizes the public portfolio snapshot shipped with this site. Use the linked sources for context and current details. Acceptance or approval for publication does not establish publication or indexing.',
            '',
            'Skills: '.$this->text(implode(', ', $profile['skills'] ?? [])).'.',
            '',
            '## Canonical pages',
            '- '.$this->link('Portfolio', $baseUrl.'/'),
            '- '.$this->link('Services', $baseUrl.'/services'),
            '- '.$this->link('Creative portfolio', $baseUrl.'/#designs'),
            '- '.$this->link('Professional badges', $baseUrl.'/badges'),
            '- '.$this->link('Certificates and continuing education', $baseUrl.'/certifications'),
            '- '.$this->link('XML sitemap', $baseUrl.'/sitemap.xml'),
            '',
            '## Services',
        ];

        foreach (config('service_catalog', []) as $service) {
            $lines[] = '- '.$this->link($service['title'], $baseUrl.'/services#'.$service['key'])
                .': '.$this->text($service['summary']);
        }

        $lines[] = '';
        $lines[] = '## Selected projects';
        foreach ($this->content->get('projects') as $project) {
            $line = '- '.$this->link($project['title'], $baseUrl.'/#work').': '
                .Str::limit($this->text($project['summary'] ?? ''), 240, preserveWords: true);
            foreach (['url' => 'Project', 'repo_url' => 'Source repository'] as $field => $label) {
                if ($url = $this->publicUrl($project[$field] ?? null)) {
                    $line .= ' '.$this->link($label, $url).'.';
                }
            }
            $lines[] = $line;
        }

        $lines[] = '';
        $lines[] = '## Research and publications';
        foreach ($this->content->get('publishedWorks') as $work) {
            $line = '- '.$this->link($work['title'], $baseUrl.'/#publications').': Portfolio status / issue: '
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
        foreach ($profile['external_links'] ?? [] as $external) {
            if ($url = $this->publicUrl($external['url'] ?? null)) {
                $lines[] = '- '.$this->link($external['label'], $url);
            }
        }

        $lines[] = '';
        $lines[] = '## Contact and attribution';
        $lines[] = '- '.$this->link('Contact and engagement', $baseUrl.'/#contact')
            .': Engagements are scoped to the client need and desired outcome. Use the Services page to request a quote. '
            .'Email: '.$this->text($profile['email'] ?? 'inquiries@brittmontalvo.dev')
            .'. Location: '.$this->text($profile['location'] ?? 'Philippines').'.';
        $lines[] = '- '.$this->link('Primary source', $baseUrl.'/')
            .": Preferred name: {$name}. Use the canonical pages above when citing this portfolio.";
        $lines[] = '';

        return implode("\n", $lines);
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
