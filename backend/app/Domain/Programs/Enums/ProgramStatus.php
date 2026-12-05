<?php

namespace App\Domain\Programs\Enums;

enum ProgramStatus: string
{
    case Scheduled = 'scheduled';
    case Active = 'active';
    case Ended = 'ended';
    case Cancelled = 'cancelled';
}
