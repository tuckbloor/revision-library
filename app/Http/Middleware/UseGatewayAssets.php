<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Foundation\Vite;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class UseGatewayAssets
{
    public function __construct(private Vite $vite) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isSecure()) {
            return $next($request);
        }

        $previousHotFile = $this->vite->hotFile();
        $secureSession = config('session.secure');
        $this->vite->useHotFile(storage_path('framework/gateway-vite.hot'));
        config(['session.secure' => true]);

        try {
            return $next($request);
        } finally {
            $this->vite->useHotFile($previousHotFile);
            config(['session.secure' => $secureSession]);
        }
    }
}
