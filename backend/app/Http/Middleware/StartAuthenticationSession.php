<?php

namespace App\Http\Middleware;

use Illuminate\Session\Middleware\StartSession;

class StartAuthenticationSession extends StartSession
{
    protected function getCookieExpirationDate(): int
    {
        return $this->manager->driver()->get('auth.remember_until', 0);
    }
}
