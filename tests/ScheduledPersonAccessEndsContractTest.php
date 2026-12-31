<?php

declare(strict_types=1);

use Nexia\Identity\Contracts\Actor;
use Nexia\Identity\Contracts\ScheduledPersonAccessEnds;

require __DIR__.'/register-source-autoload.php';

$contract = new ReflectionClass(ScheduledPersonAccessEnds::class);
assert($contract->isInterface());
foreach ([
    'reserve' => [['actor', 'personPartyPublicId', 'legalEntityKey', 'sourceReference', 'effectiveOn', 'workKey'], 'string'],
    'cancel' => [['actor', 'reservationId'], 'void'],
    'reverse' => [['actor', 'reservationId', 'reason'], 'string'],
    'reportFailure' => [['reservationId'], 'void'],
    'execute' => [['reservationId'], 'array'],
] as $name => [$names, $returnType]) {
    $method = $contract->getMethod($name);
    assert(array_map(fn (ReflectionParameter $parameter) => $parameter->getName(), $method->getParameters()) === $names);
    assert($method->getNumberOfRequiredParameters() === count($names));
    assert((string) $method->getReturnType() === $returnType);
    if ($names[0] === 'actor') {
        assert((string) $method->getParameters()[0]->getType() === Actor::class);
    }
}

echo "Scheduled person access termination contract passed.\n";
