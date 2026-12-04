<?php

namespace App\Enums;

enum Role: string
{
    /**
     * Full access to the admin panel; bypasses every Shield permission.
     */
    case SuperAdmin = 'super_admin';

    /**
     * A client PIC; may only enter the client panel.
     */
    case Client = 'client';
}
