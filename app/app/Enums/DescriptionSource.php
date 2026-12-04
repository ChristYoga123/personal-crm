<?php

namespace App\Enums;

enum DescriptionSource: string
{
    case Manual = 'manual';
    case Copied = 'copied';
    case Edited = 'edited';
}
