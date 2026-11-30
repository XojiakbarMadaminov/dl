<?php

namespace App\Modules\Results\Enums;

enum QuestionDisplayState: string
{
    case SHOWN = 'shown';
    case SKIPPED = 'skipped';
    case NOT_REACHED = 'not_reached';
    case UNKNOWN = 'unknown';
}
