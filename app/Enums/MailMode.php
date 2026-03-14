<?php

declare(strict_types=1);

namespace App\Enums;

enum MailMode: string
{
    case None = 'none';
    case Standard = 'standard';
    case Full = 'full';
}
