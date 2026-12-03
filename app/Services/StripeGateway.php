<?php

namespace App\Services;

use App\Models\Deposit;
use App\Models\User;
use RuntimeException;
use Stripe\Event;
use Stripe\Exception\SignatureVerificationException;
use Stripe\StripeClient;
use Stripe\Webhook;

/**
 * Thin wrapper around the Stripe SDK so controllers stay testable.
 */
class StripeGateway
{
    public function __construct(private ?StripeClient $client = null) {}

    /**
     * Create a Checkout Session for a pending deposit.
     *
     * @return array{id: string, url: string}
     */
    public function createCheckoutSession(Deposit $deposit, User $user, string $successUrl, string $cancelUrl): array
    {
        $session = $this->client()->checkout->sessions->create([
            'mode' => 'payment',
            'client_reference_id' => (string) $user->id,
            'customer_email' => $user->email,
            'line_items' => [[
                'quantity' => 1,
                'price_data' => [
                    'currency' => $deposit->currency,
                    'unit_amount' => $deposit->amount_cents,
                    'product_data' => ['name' => config('app.name').' advertiser deposit'],
                ],
            ]],
            'metadata' => [
                'deposit_id' => (string) $deposit->id,
                'user_id' => (string) $user->id,
            ],
            'success_url' => $successUrl,
            'cancel_url' => $cancelUrl,
        ], [
            'idempotency_key' => 'deposit-'.$deposit->id,
        ]);

        return ['id' => $session->id, 'url' => $session->url];
    }

    /**
     * Verify the Stripe-Signature header and decode the event.
     *
     * @throws SignatureVerificationException
     * @throws \UnexpectedValueException
     */
    public function constructWebhookEvent(string $payload, ?string $signature): Event
    {
        $secret = (string) config('services.stripe.webhook_secret');

        if ($secret === '') {
            throw new RuntimeException('STRIPE_WEBHOOK_SECRET is not configured.');
        }

        return Webhook::constructEvent(
            $payload,
            (string) $signature,
            $secret,
            (int) config('services.stripe.webhook_tolerance', 300),
        );
    }

    private function client(): StripeClient
    {
        if (! $this->client) {
            $secret = (string) config('services.stripe.secret');

            if ($secret === '') {
                throw new RuntimeException('STRIPE_SECRET is not configured.');
            }

            $this->client = new StripeClient($secret);
        }

        return $this->client;
    }
}
