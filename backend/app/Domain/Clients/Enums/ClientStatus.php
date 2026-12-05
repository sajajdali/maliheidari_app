<?php

namespace App\Domain\Clients\Enums;

enum ClientStatus: string
{
    case NoProgram = 'no_program';
    case Active = 'active';
    case Expired = 'expired';
    case Blocked = 'blocked';
}
