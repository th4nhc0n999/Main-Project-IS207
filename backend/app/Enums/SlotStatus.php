<?php

namespace App\Enums;

enum SlotStatus: string
{
    case AVAILABLE = 'available';
    case FULL = 'full';
    case BLOCKED = 'blocked';
}
