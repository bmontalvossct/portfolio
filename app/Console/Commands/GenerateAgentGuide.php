<?php

namespace App\Console\Commands;

use App\Support\Seo\AgentGuide;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

#[Signature('portfolio:generate-agent-guide')]
#[Description('Generate public/llms.txt from versioned public content and the configured canonical URL.')]
class GenerateAgentGuide extends Command
{
    public function handle(AgentGuide $guide): int
    {
        $path = public_path('llms.txt');
        if (is_link($path)) {
            $this->components->error('Refusing to replace a symlink at public/llms.txt.');

            return self::FAILURE;
        }

        File::replace($path, $guide->render(), 0644);
        $this->components->info('Generated public/llms.txt. Include it in the next content release.');

        return self::SUCCESS;
    }
}
