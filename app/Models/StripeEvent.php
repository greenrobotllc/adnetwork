<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Stripe webhook events already handled (primary key = Stripe event id),
 * used to make the webhook idempotent.
 */
class StripeEvent extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['id', 'type'];
}
