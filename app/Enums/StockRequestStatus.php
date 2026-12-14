<?php

namespace App\Enums;

enum StockRequestStatus: string
{
    case Pending = 'pending';
    case Sent = 'sent';
    case SentToPartner = 'sent_to_partner';
    case PartnerResponded = 'partner_responded';
    case Confirmed = 'confirmed';
    case Unavailable = 'unavailable';
    case NeedsClarification = 'needs_clarification';
    case Expired = 'expired';
    case Escalated = 'escalated';
    case Cancelled = 'cancelled';
}
