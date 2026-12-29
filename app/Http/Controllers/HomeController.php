<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    public function __invoke(Request $request): RedirectResponse|Response
    {
        if (! $request->user()) {
            return to_route('login');
        }

        return Inertia::render('home');
    }
}
