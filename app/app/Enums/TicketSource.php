<?php

namespace App\Enums;

enum TicketSource: string
{
    case Portal = 'portal';
    case Ekstensi = 'ekstensi';
    case Admin = 'admin';
}
