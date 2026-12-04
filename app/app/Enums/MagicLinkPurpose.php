<?php

namespace App\Enums;

enum MagicLinkPurpose: string
{
    case Login = 'login';
    case Approve = 'approve';
}
