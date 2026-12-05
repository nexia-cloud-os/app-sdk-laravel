<?php

declare(strict_types=1);

use Nexia\Agent\Contracts\AgentToolContribution;
use Nexia\Agent\AgentToolDeclaration;
use Nexia\Agent\AgentToolEffect;
use Nexia\Agent\AgentToolExecutor;
use Nexia\Agent\AgentToolLane;
use Nexia\Agent\AgentToolRouting;
use Nexia\Agent\AgentToolSurface;
use Nexia\Agent\AgentToolTier;
use Nexia\Agent\SignalDeliveryRepeat;
use Nexia\Agent\SignalDeliveryRule;
use Nexia\Agent\SignalDeliveryTiming;
use Nexia\Agent\SignalModelSource;
use Nexia\Agent\SignalQueryMode;
use Nexia\Agent\SignalTopic;
use Nexia\Agent\SignalTopicGroup;

require dirname(__DIR__).'/vendor/autoload.php';

final class AgentContractsFixture implements AgentToolContribution
{
    /** @return list<AgentToolDeclaration> */
    public static function agentTools(): array
    {
        return [new AgentToolDeclaration(
            key: 'sample-time.personal_time_leave.read',
            tier: AgentToolTier::Auto,
            routing: new AgentToolRouting(
                lanes: [AgentToolLane::DirectData, AgentToolLane::Dashboard],
                effect: AgentToolEffect::Read,
                surface: AgentToolSurface::Data,
                preconditions: ['legal_entity_selected'],
            ),
            description: 'Read the current user personal leave balance.',
            method: 'GET',
            path: '/api/legal-entities/{legalEntity:public_id}/sample-time/personal-leave',
            permissions: ['sample-time.leave_balance.read'],
            inputSchema: [
                'type' => 'object',
                'properties' => ['as_of' => ['type' => 'string']],
                'additionalProperties' => false,
            ],
            invalidatedModels: [stdClass::class],
        )];
    }
}

$tool = AgentContractsFixture::agentTools()[0];
$row = $tool->toArray();

if ($row['key'] !== 'sample-time.personal_time_leave.read'
    || $row['executor'] !== AgentToolExecutor::Laravel->value
    || $row['tier'] !== AgentToolTier::Auto->value
    || $row['routing'] !== [
        'lanes' => ['direct_data', 'dashboard'],
        'effect' => 'read',
        'surface' => 'data',
        'preconditions' => ['legal_entity_selected'],
    ]
    || $row['http'] !== [
        'method' => 'GET',
        'path' => '/api/legal-entities/{legalEntity:public_id}/sample-time/personal-leave',
    ]
    || $row['permissions'] !== ['sample-time.leave_balance.read']
    || $row['input_schema']['type'] !== 'object'
    || $tool->invalidatedModels !== [stdClass::class]
) {
    throw new RuntimeException('Agent declaration wire contract changed unexpectedly.');
}

$topic = new SignalTopic(
    'sample-time.leave_changes.read',
    'sample-time.signal.leave_changes',
    'sample-time.signal.leave_changes_description',
    ['sample-time.leave_request.read'],
    'Prioritize changes requiring action.',
);
$signal = new AgentToolDeclaration(
    $topic->key, AgentToolTier::Auto, AgentToolRouting::read(AgentToolLane::DirectData),
    'Read the current employees’ leave changes.', 'GET', '/api/sample-time/me/leave-changes',
    $topic->permissions, signalTopic: $topic,
);
if (isset($row['signal_topic']) || SignalTopic::fromArray($signal->toArray()['signal_topic']) != $topic) {
    throw new RuntimeException('Signal declaration must round-trip without changing existing Agent declarations.');
}

if ($topic->toArray() !== [
    'key' => $topic->key, 'title_key' => $topic->titleKey, 'description_key' => $topic->descriptionKey,
    'permissions' => $topic->permissions, 'guidance' => $topic->guidance,
]) {
    throw new RuntimeException('An existing Signal declaration must retain its original wire shape.');
}

$weekly = new SignalDeliveryRule(
    'check-weekly', SignalQueryMode::Current, SignalDeliveryTiming::Weekly, SignalDeliveryRepeat::WhilePending,
    ['time' => '09:00', 'timezone' => 'legal_entity', 'weekdays' => [1, 4], 'interval_weeks' => 2, 'start_date' => '2026-12-07'],
);
$relative = new SignalDeliveryRule(
    'before-close', SignalQueryMode::Anchor, SignalDeliveryTiming::Relative, SignalDeliveryRepeat::OncePerOccurrence,
    ['time' => '09:00', 'timezone' => 'legal_entity', 'anchor' => 'cutoff', 'offsets_days' => [-30, -20]],
);
$monthly = new SignalDeliveryRule(
    'month-check', SignalQueryMode::Current, SignalDeliveryTiming::Monthly, SignalDeliveryRepeat::WhilePending,
    ['time' => '09:00', 'timezone' => 'user', 'days' => [20, 'last']],
);
$source = new SignalModelSource(
    'sample-pay.payroll',
    dates: ['cutoff' => 'input_cutoff_at'],
    conditions: [['field' => 'time.state', 'operator' => 'in', 'value' => ['pending', 'failed']]],
    references: ['time' => [
        'resource_key' => 'sample-time.closing', 'local_field' => 'closing_public_id', 'permission' => 'sample-time.closing.read',
    ]],
);
$group = new SignalTopicGroup('sample-pay.payroll', 'sample-pay.signal.group');
$changes = new SignalDeliveryRule('changes', SignalQueryMode::Changes, SignalDeliveryTiming::NextBriefing, SignalDeliveryRepeat::OncePerChange);
$extended = new SignalTopic(
    'sample-pay.closing.read', 'sample-pay.signal.closing', 'sample-pay.signal.description', ['sample-pay.payroll.read'],
    group: $group, source: $source, delivery: [$weekly, $relative, $monthly, $changes],
);
$extendedWire = $extended->toArray();
$currentDay = SignalDeliveryRule::fromArray([
    ...$relative->toArray(), 'schedule' => [...$relative->schedule, 'catch_up' => false],
]);
if ($currentDay->toArray()['schedule']['catch_up'] !== false) {
    throw new RuntimeException('Relative Signal rules preserve explicit catch-up settings.');
}
if (SignalTopic::fromArray($extendedWire) != $extended
    || $extendedWire['delivery'][1]['schedule']['offsets_days'] !== [-30, -20]
    || $extendedWire['source']['references']['time']['permission'] !== 'sample-time.closing.read'
    || $extendedWire['group'] !== ['key' => 'sample-pay.payroll', 'title_key' => 'sample-pay.signal.group']) {
    throw new RuntimeException('Signal groups, model sources and combined schedules must round-trip.');
}

$external = new AgentToolDeclaration(
    key: 'sample-review.inspection.share',
    tier: AgentToolTier::Confirm,
    routing: AgentToolRouting::external(
        AgentToolLane::DirectData,
        AgentToolSurface::Web,
    ),
    description: 'Share an inspection result with an external recipient.',
    method: 'POST',
    path: '/api/sample-review/inspections/{inspection}/share',
    permissions: ['sample-review.inspection.share'],
    facets: [AgentToolDeclaration::FACET_EXTERNAL_SHARE],
);

if ($external->routing->effect !== AgentToolEffect::External
    || $external->toArray()['facets'] !== [AgentToolDeclaration::FACET_EXTERNAL_SHARE]
) {
    throw new RuntimeException('External Agent declaration contract changed unexpectedly.');
}

$invalidFactories = [
    static fn () => new SignalTopic('sample-time.leave_changes.read', 'title', 'description', ['sample-time.leave_request.update']),
    static fn () => new AgentToolDeclaration(
        $topic->key, AgentToolTier::Confirm, AgentToolRouting::read(AgentToolLane::DirectData),
        'This source would require interactive confirmation.', 'GET', '/api/sample-time/me/leave-changes',
        $topic->permissions, signalTopic: $topic,
    ),
    static fn () => new SignalTopic($topic->key, 'title', 'description', $topic->permissions, group: $group),
    static fn () => new SignalTopic($extended->key, 'title', 'description', $extended->permissions, source: $source, delivery: [$weekly, $weekly]),
    static fn () => new SignalTopic($extended->key, 'title', 'description', $extended->permissions, delivery: [$relative]),
    static fn () => new SignalModelSource('sample-pay.payroll', conditions: [
        ['field' => 'unregistered.state', 'operator' => 'eq', 'value' => 'open'],
    ]),
    static fn () => SignalDeliveryRule::fromArray([
        ...$relative->toArray(), 'schedule' => [...$relative->schedule, 'offsets_days' => [-30, -30]],
    ]),
    static fn () => SignalDeliveryRule::fromArray([
        ...$relative->toArray(), 'schedule' => [...$relative->schedule, 'catch_up' => 'false'],
    ]),
    static fn () => SignalDeliveryRule::fromArray([
        ...$weekly->toArray(), 'schedule' => [...$weekly->schedule, 'start_date' => '2026-02-29'],
    ]),
    static fn () => new AgentToolRouting(
        lanes: [],
        effect: AgentToolEffect::Read,
    ),
    static fn () => new AgentToolRouting(
        lanes: ['primary' => AgentToolLane::DirectData],
        effect: AgentToolEffect::Read,
    ),
    static fn () => new AgentToolRouting(
        lanes: [AgentToolLane::DirectData],
        effect: AgentToolEffect::Read,
        preconditions: ['selected' => 'legal_entity_selected'],
    ),
    static fn () => new AgentToolDeclaration(
        key: 'sample-time.personal_time_leave.read',
        tier: AgentToolTier::Auto,
        routing: AgentToolRouting::read(AgentToolLane::DirectData),
        description: 'Invalid list-shaped input schema.',
        method: 'GET',
        path: '/api/sample-time/personal-leave',
        permissions: ['sample-time.leave_balance.read'],
        inputSchema: [],
    ),
    static fn () => new AgentToolDeclaration(
        key: 'sample-time.personal-time-leave.read',
        tier: AgentToolTier::Auto,
        routing: AgentToolRouting::read(AgentToolLane::DirectData),
        description: 'Only the App namespace may use kebab-case.',
        method: 'GET',
        path: '/api/sample-time/personal-leave',
        permissions: ['sample-time.leave_balance.read'],
    ),
    static fn () => new AgentToolDeclaration(
        key: 'sample-review.inspection.share',
        tier: AgentToolTier::Confirm,
        routing: AgentToolRouting::external(
            AgentToolLane::DirectData,
            AgentToolSurface::Web,
        ),
        description: 'External effects require an explicit facet.',
        method: 'POST',
        path: '/api/sample-review/inspections/{inspection}/share',
        permissions: ['sample-review.inspection.share'],
    ),
    static fn () => new AgentToolDeclaration(
        key: 'sample-review.inspection.update',
        tier: AgentToolTier::Confirm,
        routing: AgentToolRouting::mutate(
            AgentToolLane::DirectData,
            AgentToolSurface::Data,
        ),
        description: 'Internal mutations cannot claim the external-share facet.',
        method: 'PATCH',
        path: '/api/sample-review/inspections/{inspection}',
        permissions: ['sample-review.inspection.update'],
        facets: [AgentToolDeclaration::FACET_EXTERNAL_SHARE],
    ),
    static fn () => new AgentToolDeclaration(
        key: 'sample-review.inspection.share',
        tier: AgentToolTier::Auto,
        routing: AgentToolRouting::external(
            AgentToolLane::DirectData,
            AgentToolSurface::Web,
        ),
        description: 'External-share declarations cannot default below confirm.',
        method: 'POST',
        path: '/api/sample-review/inspections/{inspection}/share',
        permissions: ['sample-review.inspection.share'],
        facets: [AgentToolDeclaration::FACET_EXTERNAL_SHARE],
    ),
];

foreach ($invalidFactories as $factory) {
    try {
        $factory();
    } catch (InvalidArgumentException) {
        continue;
    }

    throw new RuntimeException('Invalid Agent SDK declaration was accepted.');
}

fwrite(STDOUT, "Agent contracts passed.\n");
