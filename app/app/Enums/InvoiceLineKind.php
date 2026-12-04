<?php

namespace App\Enums;

enum InvoiceLineKind: string
{
    case Dp = 'dp';
    case Milestone = 'milestone';
    case Cr = 'cr';
    case Lainnya = 'lainnya';
}
