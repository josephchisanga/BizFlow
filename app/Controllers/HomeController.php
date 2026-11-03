<?php

declare(strict_types=1);

namespace App\Controllers;

final class HomeController
{
    /** The core features are presented by the landing hero slideshow (views/landing.php). */
    public function landing(): void
    {
        view('landing', [
            'title' => 'BizFlow, An Integrated Business Data Platform for SMEs',
        ]);
    }

    /** GET /privacy, how BizFlow handles a trader's data, in plain English. */
    public function privacy(): void
    {
        view('privacy', [
            'title' => 'Your data and privacy, BizFlow',
        ]);
    }

    /** GET /terms, the Terms and Conditions agreed to at sign-up. */
    public function terms(): void
    {
        view('terms', [
            'title' => 'Terms and Conditions, BizFlow',
        ]);
    }
}
