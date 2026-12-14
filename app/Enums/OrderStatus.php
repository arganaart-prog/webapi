<?php

namespace App\Enums;

enum OrderStatus: string
{
    case Inquiry = 'inquiry';
    case ProductSelection = 'product_selection';
    case StockCheck = 'stock_check';
    case PartnerConfirmation = 'partner_confirmation';
    case CustomerConfirmation = 'customer_confirmation';
    case OrderCreated = 'order_created';
    case Processing = 'processing';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
}
