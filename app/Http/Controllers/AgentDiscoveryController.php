<?php

namespace App\Http\Controllers;

use App\Support\Seo\AgentGuide;
use Illuminate\Http\Response;

class AgentDiscoveryController extends Controller
{
    public function __invoke(AgentGuide $guide): Response
    {
        return response($guide->render(), 200)
            ->header('Content-Type', 'text/plain; charset=UTF-8')
            ->header('Cache-Control', 'public, max-age=3600');
    }
}
