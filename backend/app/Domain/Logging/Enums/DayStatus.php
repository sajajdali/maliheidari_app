<?php

namespace App\Domain\Logging\Enums;

enum DayStatus: string
{
    case None = 'none';
    case Partial = 'partial';
    case Ok = 'ok';
    case Near = 'near';
    case Over = 'over';
}
