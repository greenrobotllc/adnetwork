<?php

namespace App\Services;

/**
 * Result of AdAccounting::recordClick(). Only Billed moves money.
 */
enum ClickOutcome: string
{
    case Billed = 'billed';
    case Duplicate = 'duplicate';
    case InsufficientFunds = 'insufficient_funds';
    case BudgetReached = 'budget_reached';
    case Inactive = 'inactive';

    public function billed(): bool
    {
        return $this === self::Billed;
    }
}
