<?php

namespace App\Http\Controllers;

use Inertia\Inertia;
use Inertia\Response;

class LegalController extends Controller
{
    public function privacyPolicy(): Response
    {
        return Inertia::render('legal/privacy-policy');
    }

    public function termsOfService(): Response
    {
        return Inertia::render('legal/terms-of-service');
    }

    public function dataDeletion(): Response
    {
        return Inertia::render('legal/data-deletion');
    }
}
