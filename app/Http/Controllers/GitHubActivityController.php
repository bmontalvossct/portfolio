<?php

namespace App\Http\Controllers;

use App\Support\Profile\GitHubContributionService;
use App\Support\Profile\VersionedPortfolioContent;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;

class GitHubActivityController extends Controller
{
    public function __invoke(GitHubContributionService $github, VersionedPortfolioContent $content): JsonResponse
    {
        $configuredUsername = $content->get('profile')['github_username'] ?? null;
        $username = is_string($configuredUsername) ? $configuredUsername : null;
        $activity = $github->cachedForUser($username);

        if ($activity !== null && ($activity['source'] ?? null) !== 'github') {
            // Another visitor may already be fetching the same fixed public profile.
            // Never wait for that lock or let request parameters select a fetch target.
            $result = Cache::lock('portfolio.github.fetch.'.strtolower($username), 20)
                ->get(fn (): ?array => $github->forUser($username));

            $activity = is_array($result) ? $result : $github->cachedForUser($username);
        }

        return response()->json([
            'githubActivity' => $activity,
            'githubNeedsRefresh' => $activity !== null && ($activity['source'] ?? null) !== 'github',
        ])->header('Cache-Control', 'no-store');
    }
}
