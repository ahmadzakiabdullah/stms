<?php

namespace App\Http\Controllers;

use App\Services\ReportingService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Inertia\Inertia;
use Inertia\Response;

class ReportingController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('auth'),
            new Middleware('can:view-reports'),
        ];
    }

    public function index(Request $request, ReportingService $reports): Response
    {
        $organization = $request->user()->organization;

        return Inertia::render('Reports/Index', $organization
            ? $reports->build($organization, [
                'correlation_id' => $request->attributes->get('correlation_id'),
                'user_id' => $request->user()->uuid,
                'route' => $request->path(),
            ])
            : $reports->empty());
    }
}
