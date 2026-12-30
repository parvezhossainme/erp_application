<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Artisan;

class SystemController extends Controller
{
    public function welcome()
    {
        return view('welcome');
    }

    public function clearCache(): string
    {
        Artisan::call('config:clear');
        Artisan::call('cache:clear');
        Artisan::call('view:clear');
        Artisan::call('optimize:clear');

        return 'All cache cleared!';
    }

    public function optimizeClear(): JsonResponse
    {
        Artisan::call('optimize:clear');

        return response()->json([
            'success' => true,
            'message' => 'Laravel optimize cache cleared successfully!',
            'output' => Artisan::output(),
        ]);
    }
}
