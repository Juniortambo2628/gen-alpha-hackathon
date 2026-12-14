<?php

namespace App\Http\Controllers;

use App\Services\Billing;
use App\Services\Paystack;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Paystack tells us of payments here (ROADMAP-V5 C2, DECISIONS 132), so a plan is set even when the organiser closes
 * the tab before coming back. Only bodies signed with our secret key count; the payment must be one we started.
 */
class PaystackWebhookController extends Controller
{
    public function __invoke(Request $request): Response
    {
        if (! Paystack::signed($request->getContent(), $request->header('x-paystack-signature'))) {
            return response('', 401);
        }

        $data = (array) $request->json('data', []);
        if ($request->json('event') === 'charge.success' && is_string($data['reference'] ?? null)) {
            Billing::settle($data['reference'], $data);
        }

        return response('', 200);
    }
}
