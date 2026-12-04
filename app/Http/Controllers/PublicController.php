<?php

namespace App\Http\Controllers;

use App\Models\Registration;
use App\Models\SiteContent;
use Inertia\Inertia;
use Inertia\Response;

class PublicController extends Controller
{
    public function home(): Response
    {
        return Inertia::render('Public/Home', ['content' => SiteContent::get('home')]);
    }

    public function how(): Response
    {
        return Inertia::render('Public/HowItWorks', ['content' => SiteContent::get('how')]);
    }

    public function parents(): Response
    {
        return Inertia::render('Public/Parents', ['content' => SiteContent::get('parents')]);
    }

    public function register(): Response
    {
        return Inertia::render('Public/Register', [
            'content' => SiteContent::get('register'),
            'roles' => collect(Registration::ROLES)->map(fn ($label, $value) => compact('value', 'label'))->values(),
        ]);
    }
}
