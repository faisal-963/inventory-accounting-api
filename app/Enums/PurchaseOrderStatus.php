<?php

namespace App\Enums;

/** An order is open until the goods arrive or it is cancelled; after that it never changes again. */
enum PurchaseOrderStatus: string
{
    case Open = 'open';
    case Received = 'received';
    case Cancelled = 'cancelled';
}
