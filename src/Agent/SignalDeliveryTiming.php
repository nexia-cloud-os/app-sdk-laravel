<?php

declare(strict_types=1);

namespace Nexia\Agent;

enum SignalDeliveryTiming: string
{
    case NextBriefing = 'next_briefing';
    case Delay = 'delay';
    case Daily = 'daily';
    case Weekly = 'weekly';
    case Monthly = 'monthly';
    case Quarterly = 'quarterly';
    case Relative = 'relative';
}
