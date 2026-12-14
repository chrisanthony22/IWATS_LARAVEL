<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

class AboutController extends Controller
{
    public function index(): View
    {
        return view('about.index', [
            'appName' => config('app.name', 'IWATS'),
            'version' => config('app.version', '1.0.0'),
        ]);
    }
}