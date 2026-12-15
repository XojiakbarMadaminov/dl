<?php

namespace App\Modules\Identity\Enums;

enum AccountType: string
{
    case BUSINESS = 'business';
    case PARTICIPANT = 'participant';
}
