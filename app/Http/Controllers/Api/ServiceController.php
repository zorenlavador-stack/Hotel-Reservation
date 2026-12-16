<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ServiceResource;
use App\Models\Service;
use App\Traits\ApiResponse;

class ServiceController extends Controller
{
    use ApiResponse;

    public function index()
    {
        return $this->success(
            ServiceResource::collection(Service::where('status', 'available')->orderBy('name')->get())
        );
    }
}