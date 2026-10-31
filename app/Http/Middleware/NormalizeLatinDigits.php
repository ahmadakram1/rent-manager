<?php

namespace App\Http\Middleware;

use App\Support\LatinDigits;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class NormalizeLatinDigits
{
    public function handle(Request $request, Closure $next): Response
    {
        $request->merge(LatinDigits::map($request->all()));

        return $next($request);
    }
}
