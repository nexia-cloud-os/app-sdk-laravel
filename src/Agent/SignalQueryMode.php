<?php

declare(strict_types=1);

namespace Nexia\Agent;

enum SignalQueryMode: string
{
    case Changes = 'changes';
    case Current = 'current';
    case Anchor = 'anchor';
}
