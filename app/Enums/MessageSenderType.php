<?php

namespace App\Enums;

enum MessageSenderType: string
{
    case Customer = 'customer';
    case AI = 'ai';
    case Admin = 'admin';
    case Partner = 'partner';
}
