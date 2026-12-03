<?php

namespace App\Services;

use App\Models\CreditAdjustment;
use App\Models\RewardedImpression;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * All exchange-credit movement lives here (money stays in AdAccounting).
 *
 * Credits are integer micros (1 credit = 1,000,000). An exchange view on
 * another member's app moves pricePerViewMicros() from the advertiser and
 * credits earnRate() of it to the publisher; the remainder leaves circulation
 * (the network's share, which funds starter credits). A view of a member's
 * exchange ad on their own app is free. Credits have no cash value.
 */
class ExchangeCredits
{
    public const MICROS_PER_CREDIT = 1_000_000;

    public function pricePerViewMicros(): int
    {
        return max(1, self::toMicros((float) config('adnetwork.exchange.credits_per_view', 1)));
    }

    public function earnRate(): float
    {
        return min(1.0, max(0.0, (float) config('adnetwork.exchange.earn_rate', 0.8)));
    }

    public function earnedPerViewMicros(): int
    {
        return (int) floor($this->pricePerViewMicros() * $this->earnRate());
    }

    public function canAffordView(User $user): bool
    {
        return (int) $user->exchange_credit_micros >= $this->pricePerViewMicros();
    }

    /**
     * Settle one completed exchange view. Must run inside the caller's
     * transaction (the impression row is already locked and marked complete).
     * Self-promotion and cash views are not touched.
     *
     * @return array{credit_micros: int, publisher_credit_micros: int, shortfall: bool}
     */
    public function settleCompletion(RewardedImpression $impression): array
    {
        $none = ['credit_micros' => 0, 'publisher_credit_micros' => 0, 'shortfall' => false];
        if ($impression->funding !== RewardedImpression::FUNDING_CREDITS) {
            return $none;
        }

        $advertiserId = $impression->advertiser_user_id;
        $publisherId = $impression->publisher_user_id;
        $users = User::whereIn('id', array_unique([$advertiserId, $publisherId]))
            ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $advertiser = $users->get($advertiserId);
        if (! $advertiser || ! $users->has($publisherId) || $advertiserId === $publisherId) {
            return $none;
        }

        $price = $this->pricePerViewMicros();
        if ((int) $advertiser->exchange_credit_micros < $price) {
            // The player watched and keeps the reward; the campaign simply stops
            // qualifying for other members' apps until it has credits again.
            return ['shortfall' => true] + $none;
        }

        $earned = $this->earnedPerViewMicros();
        User::whereKey($advertiserId)->update(['exchange_credit_micros' => DB::raw('exchange_credit_micros - '.$price)]);
        User::whereKey($publisherId)->update(['exchange_credit_micros' => DB::raw('exchange_credit_micros + '.$earned)]);

        return ['credit_micros' => $price, 'publisher_credit_micros' => $earned, 'shortfall' => false];
    }

    /**
     * Admin grant (positive) or revocation (negative). A revocation never takes
     * the balance below zero.
     *
     * @return int the amount actually applied, in micros
     */
    public function adjust(User $user, int $micros, User $admin, ?string $note = null): int
    {
        return DB::transaction(function () use ($user, $micros, $admin, $note) {
            $locked = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $applied = max($micros, -(int) $locked->exchange_credit_micros);
            if ($applied === 0) {
                return 0;
            }

            $this->apply($locked, $applied, $applied > 0 ? CreditAdjustment::REASON_GRANT : CreditAdjustment::REASON_REVOKE, $admin, $note);

            return $applied;
        });
    }

    /**
     * One-time starter credits, given when a member's first app is approved.
     *
     * @return bool true when this call granted them
     */
    public function grantStarter(User|string $user): bool
    {
        $amount = self::toMicros((float) config('adnetwork.exchange.starter_credits', 100));
        if ($amount <= 0) {
            return false;
        }

        return DB::transaction(function () use ($user, $amount) {
            $locked = User::whereKey($user instanceof User ? $user->id : $user)->lockForUpdate()->first();
            if (! $locked || $locked->exchange_starter_granted_at !== null) {
                return false;
            }

            $locked->forceFill(['exchange_starter_granted_at' => now()])->save();
            $this->apply($locked, $amount, CreditAdjustment::REASON_STARTER, null, 'Starter credits');

            return true;
        });
    }

    private function apply(User $user, int $micros, string $reason, ?User $admin, ?string $note): void
    {
        User::whereKey($user->id)->update(['exchange_credit_micros' => DB::raw('exchange_credit_micros + '.$micros)]);

        CreditAdjustment::query()->create([
            'user_id' => $user->id,
            'admin_user_id' => $admin?->id,
            'amount_micros' => $micros,
            'reason' => $reason,
            'note' => $note !== null && $note !== '' ? mb_substr($note, 0, 191) : null,
        ]);
    }

    public static function toMicros(float $credits): int
    {
        return (int) round($credits * self::MICROS_PER_CREDIT);
    }

    /** "12.8", "1,000", "0.25": at most two decimals, no trailing zeros. */
    public static function format(int|string|null $micros): string
    {
        $value = number_format(((int) $micros) / self::MICROS_PER_CREDIT, 2);

        return str_contains($value, '.') ? rtrim(rtrim($value, '0'), '.') : $value;
    }
}
