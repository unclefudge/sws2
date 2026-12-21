<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery as Middleware;

class VerifyCsrfToken extends Middleware
{
    /**
     * The URIs that should be excluded from CSRF verification.
     *
     * @var array
     */
    protected $except = [
        'wp/request-designer',
        'wp/request-designer/step-one',
        'wp/request-fixed-price',
        'wp/request-fixed-price/step-one',
    ];
}
