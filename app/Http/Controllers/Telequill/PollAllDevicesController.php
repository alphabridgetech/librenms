<?php

namespace App\Http\Controllers\Telequill;

use App\Http\Controllers\Controller;
use App\Services\TelequillPollAll;
use Illuminate\Http\JsonResponse;

class PollAllDevicesController extends Controller
{
    public function __invoke(): JsonResponse
    {
        if (TelequillPollAll::running()) {
            return response()->json(['status' => 'warning', 'message' => __('A poll of all devices is still running. Refresh the list in a minute.')]);
        }

        $count = TelequillPollAll::start();

        return response()->json($count
            ? ['status' => 'success', 'message' => __('Polling :count devices now. Refresh the list in a minute or two.', ['count' => $count])]
            : ['status' => 'warning', 'message' => __('There are no enabled devices to poll.')]);
    }
}
