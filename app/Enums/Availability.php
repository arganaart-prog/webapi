<?php

namespace App\Enums;

enum Availability: string
{
    case Unknown = 'unknown';
    case Available = 'available';
    case NotAvailable = 'not_available';
    case Unavailable = 'unavailable';
    case Unclear = 'unclear';
    case InStock = 'in_stock';
    case OutOfStock = 'out_of_stock';
    case PreOrder = 'pre_order';
    case CustomOrder = 'custom_order';
}
