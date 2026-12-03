<?php

namespace App\Http\Controllers;

use App\Models\Deposit;
use App\Models\StripeEvent;
use App\Services\AdAccounting;
use App\Services\StripeGateway;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Stripe\Event;
use Stripe\Exception\SignatureVerificationException;
use UnexpectedValueException;

/**
 * POST /stripe/webhook
 *
 * Verifies the Stripe-Signature header (STRIPE_WEBHOOK_SECRET), records the
 * event id so replays are ignored, and credits paid Checkout Sessions to the
 * matching pending Deposit exactly once.
 */
class StripeWebhookController extends Controller
{
    private const PAID_EVENTS = [
        'checkout.session.completed',
        'checkout.session.async_payment_succeeded',
    ];

    public function __invoke(Request $request, StripeGateway $stripe, AdAccounting $accounting): Response
    {
        try {
            $event = $stripe->constructWebhookEvent($request->getContent(), $request->header('Stripe-Signature'));
        } catch (SignatureVerificationException|UnexpectedValueException) {
            return response('Invalid payload or signature', 400);
        }

        try {
            DB::transaction(function () use ($event, $accounting) {
                // Primary key on the event id makes processing idempotent.
                StripeEvent::create(['id' => $event->id, 'type' => $event->type]);

                $this->handle($event, $accounting);
            });
        } catch (UniqueConstraintViolationException) {
            return response('Already processed', 200);
        }

        return response('OK', 200);
    }

    private function handle(Event $event, AdAccounting $accounting): void
    {
        if (! in_array($event->type, self::PAID_EVENTS, true)) {
            return;
        }

        $session = $event->data->object;

        if (($session->payment_status ?? null) !== 'paid') {
            return;
        }

        $deposit = Deposit::where('stripe_session_id', $session->id)->first();

        if (! $deposit) {
            Log::warning('Stripe checkout session without a matching deposit', ['session' => $session->id, 'event' => $event->id]);

            return;
        }

        if ((int) ($session->amount_total ?? -1) !== $deposit->amount_cents
            || strtolower((string) ($session->currency ?? '')) !== strtolower($deposit->currency)) {
            Log::error('Stripe checkout amount mismatch; deposit not credited', [
                'deposit' => $deposit->id,
                'expected' => $deposit->amount_cents,
                'received' => $session->amount_total ?? null,
            ]);

            return;
        }

        $paymentIntent = is_string($session->payment_intent ?? null) ? $session->payment_intent : null;

        $accounting->creditDeposit($deposit, $paymentIntent);
    }
}
