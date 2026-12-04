<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\PaymentRequest;
use App\Http\Resources\PaymentResource;
use App\Services\RefundService;
use App\Support\SimulationAccess;

class PaymentController extends Controller
{
    public function refund(PaymentRequest $request, int $refund, RefundService $service)
    {
        $this->simulationOnly();

        return $this->result($request, $service->transition($refund, $request->validated('status'), $request->user()));
    }

    private function simulationOnly(): void
    {
        SimulationAccess::ensureAllowed();
    }

    private function result(PaymentRequest $request, object $result)
    {
        return response()->json(['success' => true, 'message' => 'Đã xử lý yêu cầu.',
            'data' => (new PaymentResource($result))->resolve($request)]);
    }
}
