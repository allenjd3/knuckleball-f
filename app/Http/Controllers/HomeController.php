<?php

namespace App\Http\Controllers;

use App\Services\HomepageService;
use Illuminate\Contracts\View\View;

class HomeController extends Controller
{
    public function __invoke(HomepageService $homepage): View
    {
        return view('landing', [
            'stats' => $homepage->stats(),
            'tickerItems' => $homepage->tickerItems(),
        ]);
    }
}
