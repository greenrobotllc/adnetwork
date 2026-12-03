<?php

namespace Tests\Feature;

use App\Models\Ad;
use App\Models\Campaign;
use App\Models\Deposit;
use App\Models\StripeEvent;
use App\Models\User;
use App\Services\StripeGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class StripeDepositTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'whsec_test_secret';

    public function test_deposit_amount_is_validated(): void
    {
        $user = User::factory()->create();
        $this->mock(StripeGateway::class)->shouldNotReceive('createCheckoutSession');

        $this->actingAs($user)->post(route('deposits.store'), ['amount' => '4.99'])->assertSessionHasErrors('amount');
        $this->actingAs($user)->post(route('deposits.store'), ['amount' => '10000.01'])->assertSessionHasErrors('amount');
        $this->actingAs($user)->post(route('deposits.store'), ['amount' => 'abc'])->assertSessionHasErrors('amount');
        $this->actingAs($user)->post(route('deposits.store'), ['amount' => '5.001'])->assertSessionHasErrors('amount');

        $this->assertSame(0, Deposit::count());
    }

    public function test_deposit_redirects_to_stripe_checkout_without_crediting(): void
    {
        $user = User::factory()->create();

        $this->mock(StripeGateway::class)
            ->shouldReceive('createCheckoutSession')
            ->once()
            ->withArgs(fn (Deposit $deposit, User $u) => $deposit->amount_cents === 2550 && $u->is($user))
            ->andReturn(['id' => 'cs_test_123', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_123']);

        $this->actingAs($user)
            ->post(route('deposits.store'), ['amount' => '25.50'])
            ->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_123');

        $deposit = Deposit::sole();
        $this->assertSame('cs_test_123', $deposit->stripe_session_id);
        $this->assertSame(Deposit::STATUS_PENDING, $deposit->status);
        $this->assertSame(0, $user->fresh()->advertiser_balance);
    }

    public function test_webhook_rejects_invalid_signatures(): void
    {
        [$user, $deposit] = $this->pendingDeposit();
        $payload = $this->checkoutCompletedPayload('evt_1', $deposit);

        $this->postWebhook($payload, 'whsec_wrong_secret')->assertStatus(400);
        $this->call('POST', '/stripe/webhook', [], [], [], ['CONTENT_TYPE' => 'application/json'], $payload)->assertStatus(400);
        $this->postWebhook($payload, self::SECRET, timestamp: time() - 3600)->assertStatus(400);

        $this->assertSame(0, $user->fresh()->advertiser_balance);
        $this->assertSame(0, StripeEvent::count());
    }

    public function test_webhook_credits_deposit_once_and_is_idempotent(): void
    {
        [$user, $deposit] = $this->pendingDeposit(amount: 2000);
        // A campaign paused for low funds resumes after the deposit.
        $campaign = Campaign::factory()->for($user)->create(['status' => Campaign::STATUS_LOW_FUNDS]);
        Ad::factory()->for($campaign)->create(['user_id' => $user->id]);

        $payload = $this->checkoutCompletedPayload('evt_1', $deposit);

        $this->postWebhook($payload)->assertOk();
        $this->assertSame(2000, $user->fresh()->advertiser_balance);
        $this->assertSame(Deposit::STATUS_PAID, $deposit->fresh()->status);
        $this->assertSame(Campaign::STATUS_ACTIVE, $campaign->fresh()->status);

        // Replay of the same event.
        $this->postWebhook($payload)->assertOk();
        // Different event id for the same session (e.g. async_payment_succeeded).
        $this->postWebhook($this->checkoutCompletedPayload('evt_2', $deposit, 'checkout.session.async_payment_succeeded'))->assertOk();

        $this->assertSame(2000, $user->fresh()->advertiser_balance);
        $this->assertSame(2, StripeEvent::count());
    }

    public function test_webhook_ignores_unpaid_or_mismatched_sessions(): void
    {
        [$user, $deposit] = $this->pendingDeposit(amount: 2000);

        $this->postWebhook($this->checkoutCompletedPayload('evt_unpaid', $deposit, paymentStatus: 'unpaid'))->assertOk();
        $this->postWebhook($this->checkoutCompletedPayload('evt_amount', $deposit, amount: 1))->assertOk();

        $this->assertSame(0, $user->fresh()->advertiser_balance);
        $this->assertSame(Deposit::STATUS_PENDING, $deposit->fresh()->status);
    }

    /**
     * @return array{0: User, 1: Deposit}
     */
    private function pendingDeposit(int $amount = 1000): array
    {
        $user = User::factory()->create();
        $deposit = new Deposit(['amount_cents' => $amount, 'currency' => 'usd']);
        $deposit->user_id = $user->id;
        $deposit->status = Deposit::STATUS_PENDING;
        $deposit->stripe_session_id = 'cs_test_'.$amount;
        $deposit->save();

        return [$user, $deposit];
    }

    private function checkoutCompletedPayload(
        string $eventId,
        Deposit $deposit,
        string $type = 'checkout.session.completed',
        string $paymentStatus = 'paid',
        ?int $amount = null,
    ): string {
        return json_encode([
            'id' => $eventId,
            'object' => 'event',
            'type' => $type,
            'data' => ['object' => [
                'id' => $deposit->stripe_session_id,
                'object' => 'checkout.session',
                'amount_total' => $amount ?? $deposit->amount_cents,
                'currency' => 'usd',
                'payment_status' => $paymentStatus,
                'payment_intent' => 'pi_test_1',
                'metadata' => ['deposit_id' => (string) $deposit->id],
            ]],
        ], JSON_THROW_ON_ERROR);
    }

    private function postWebhook(string $payload, string $secret = self::SECRET, ?int $timestamp = null)
    {
        $timestamp ??= time();
        $signature = hash_hmac('sha256', $timestamp.'.'.$payload, $secret);

        return $this->call('POST', '/stripe/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}",
        ], $payload);
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }
}
