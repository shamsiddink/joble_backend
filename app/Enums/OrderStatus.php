<?php

namespace App\Enums;

enum OrderStatus: string
{
    use ValuesTrait;

    case Pending = 'pending';
    case Paid = 'paid';
    case Failed = 'failed';
    case Cancelled = 'cancelled';
    case Refunded = 'refunded';
}
