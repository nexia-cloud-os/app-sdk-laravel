<?php

declare(strict_types=1);

namespace Nexia\Agent\Contracts;

use Nexia\Agent\SignalTopic;

/** Registers topics whose signed read route is provided by App Runtime. */
interface SignalTopicContribution
{
    /** @return list<SignalTopic> */
    public static function signalTopics(): array;
}
