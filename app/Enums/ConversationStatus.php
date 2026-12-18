<?php

namespace App\Enums;

enum ConversationStatus: string
{
    case Active = 'active';
    case Paused = 'paused';
    case Completed = 'completed';
    case Escalated = 'escalated';
    case WaitingForPartner = 'waiting_for_partner';
    case WaitingPartner = 'waiting_partner';
    case WaitingAdmin = 'waiting_admin';
}
