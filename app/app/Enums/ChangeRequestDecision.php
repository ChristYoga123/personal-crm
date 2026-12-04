<?php

namespace App\Enums;

enum ChangeRequestDecision: string
{
    case Reject = 'reject';
    case Defer = 'defer';
    case Absorb = 'absorb';
    case Accept = 'accept';
}
