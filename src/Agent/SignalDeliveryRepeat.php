<?php

declare(strict_types=1);

namespace Nexia\Agent;

enum SignalDeliveryRepeat: string
{
    case OncePerChange = 'once_per_change';
    case OncePerOccurrence = 'once_per_occurrence';
    case WhilePending = 'while_pending';
}
