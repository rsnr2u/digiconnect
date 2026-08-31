<?php

namespace App\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;

abstract class Controller
{
    // Laravel's newer minimal skeleton doesn't include this by default;
    // added back so `$this->authorize(...)` works in controllers instead
    // of every controller needing its own `Gate::authorize(...)` calls.
    use AuthorizesRequests;
}
