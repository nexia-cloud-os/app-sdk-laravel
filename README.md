# Nexia App SDK for Laravel

Preserve existing locks during investigation. Check the resolved Laravel and
React versions against the target host. Migrate unsupported versions before
development or submission. See the
[SDK migration guide](https://developers.nexia.to/docs/app-sdk-overview).

`nexia-cloud-os/sdk-laravel` provides the `Nexia\*` PHP contracts,
Laravel adapters, and focused conformance helpers used by Nexia App Packages.

Install this package through the Nexia Composer repository configured by the
host. Its public namespace and wire values are preserved from the integrated
SDK package during the package split.

For package development, run `composer test` from this directory. The PHP
package does not require the React package or Node tooling.

For lists, reports, bulk changes and reviewed file transfers, see the
[large data processing guide](docs/LARGE-DATA-PROCESSING.md).

## Migrating to 2.0

Use this source only with a host that supports the same SDK generation. Keep
existing Apps on their approved locks until the matching runtime is available.
Do not combine 1.x and 2.x in a single SDK requirement.

- Replace `IdentityQueries` with models under `Nexia\Laravel\Directory`
  and `Party::profiles($keys)`. Split mixed batches by authority and purpose.
  Keep input positions, repeated keys, missing values and per-item failures.
- Use Eloquent for ordinary reads of already authorized data. Filter the allowed
  keys before paging or projecting fields. All 15 public Directory interfaces,
  `SiteEligibility` and `HostReferenceResolver` are removed in 2.0. Use
  `$record->legalEntity`, `$unit->context()` and `User::activeActor()` for
  host-backed decisions. Never import internal adapters. Verify the database
  supports each projection before switching the App.
- Use `ApprovalRequirements::availabilityFor`, `AttachmentStore::listForTargets`
  and `OfficialSealUseService::activeForLegalEntity` for service-specific reads.
  Replace required reads with a nullable lookup and explicit failure handling.
  The [migration table](https://developers.nexia.to/docs/building-apps-sdk-query-migration)
  lists the retired methods and the remaining host paths. Remove both the
  Legal Entity hierarchy revision lookup and its model shortcut. Neither host
  maintains a revision value.
- Implement `Nexia\DocumentData\Contracts\DocumentDataSourceProvider` with
  `DocumentDataQuery` and `DocumentDataResult` from `Nexia\DocumentData`.
  Use `DocumentDataContractDescriptor` and `DocumentDataFieldDescriptor` in
  `Nexia\AppDescriptors`. Keep the signature-specific contribution and source
  descriptor. Restore stored PHP objects in their original SDK before exchanging
  validated payloads. Never rewrite serialized class names in place.

## Migrate legacy reference reads

When upgrading from an older SDK, remove the 1.x manifest hook
`tenantFilamentResources()` and the retired `ContributionTestHost`.
Test App contributions and the manifest directly. Update test doubles.
Inject `ResourceReferenceQueries` for
reads, including calls to `WorkforceAssignments::resolve()`. Keep
`ResourceReferences` for `authorized()` and `hasProvider()`.

Use the `Party` and `User` directory models for new identity reads and
`Party::profiles($keys)` for supported profile reads. SDK 2 removed
the deprecated `IdentityQueries` compatibility entry point.

```php
use Nexia\ResourceReference\ReferenceQueryResult;

$base = $queries->query($key, $context);
$one = ReferenceQueryResult::items($base->where('id', $id)->get())[0] ?? null;
$byId = ReferenceQueryResult::byId($base->whereIn('id', $ids)->get());
$page = ReferenceQueryResult::page($base->search($term)->page(1, 25)->get());
```

Start each replacement with `$queries->query($key, $context)`. Append `get()`
to a single selector or pass an ordered list of selectors to `queryBatch()`.

| 0.x caller | Current selector |
| --- | --- |
| `resolve()` | `where('id', $id)` |
| `resolveMany()` | `whereIn('id', $ids)` |
| `search()` | `search($text)->limit($limit)` |
| `searchPage()` | `search($text)->page($page, $size)` |
| `searchEffectiveRange()` | `searches($terms)->effectiveRange($from, $until)->limit($limit)` |
| `searchEffectiveRangePage()` | `effectiveRange($from, $until)->page($page, $size)` |
| `searchCompleteEffectiveRange()` | `searches($terms)->effectiveRange($from, $until)->complete()` |
| `resolveManyGrouped()` | Batch ID selectors with each group's context, `asOf()` and `effectiveThrough()`. |
| `searchBatch()` | Batch independent `search($text)->limit($limit)` selectors. |
| `ResourceReferenceQuery::options()` | Use named selectors, `where()`, `whereIn()` and `orderBy()`. |
| `allowLegacyContextFilters()` | `useProviderFilters()` for provider-handled context only. |

For ordinary searches use up to 160 characters and `limit(1)` through
`limit(100)`. To read more, follow the returned page metadata. Page numbers
start at 1 and stop at 100,000. Page sizes accept 1 to 1,000, with ordinary
searches capped at 100 by the host. Range list limits accept 1 to 100,000.
Invalid bounds fail with `INVALID_ARGUMENT` before dispatch. Duplicate IDs
or too many rows in an ordinary search fail with `QUERY_FAILED`. Different
effective dates can legitimately refer to the same ID.

Run `php vendor/nexia-cloud-os/sdk-laravel/bin/check-retired-symbols.php src tests`
from the App root. Review dynamic calls and untyped wrappers separately.

When extending a read, reuse a selector or provider contribution first.
Add a public contract only for a shared capability with distinct semantics.
Document its owner, scope, failure behavior and a migration example, and
test both single and batched reads when both are supported.

Count and paginate the same authorized selection. `ResourceReferencePage`
rejects rows beyond the reported total. A short or empty page alone does
not establish that a migration or synchronization has read every row.

Preserve the original actor and scope. A failed read must not become an
empty result. Check each result of `queryBatch([$first, $second])->get()`
in input order, including partial failures. Use `useProviderFilters()`
only for provider-owned context filters. Owner contributions still implement
their declared methods. New event publishers use `EventDraft` with
`EventPublisher`. Keep `EventEnvelope` for receipt and replay.

In SDK 1.x, for `OrganizationDirectory::findActiveLegalEntity()`,
`findActiveLegalEntityByKey()` and `legalEntityKeyByPublicId($id, true)`,
verify that the active entity has an organization Party. Older Core versions
may check status alone. The default key lookup omits this filter. Always
check actor permissions separately.

For imports, replace `AuthorizedImportFileStore::receiveLocal()` with
`claim($uploadIntentPublicId, $resourceKey, $legalEntityKey, $actor)` for a
clean upload. Retain the returned file ID. Use `find()` to recheck access and
`withLocalCopy()` to process the file inside the callback. Never persist the
temporary path or retry an uncertain claim as a new upload.

Remove obsolete page-element and translation marker registrations. Declare
pages in the App manifest and keep App translations in their existing catalogs.
Use `DecisionResultTemplateDescriptor` for reusable DMN starters. Save a
decision before referencing it from a process. Do not pass `decisions` to
`ProcessTemplateDescriptor`. For Apps upgrading from 0.11.11, remove
`agentSubmissionActionKey` and verify the corresponding authorized submission
operation or registered editor on the target host.

## Resource list search

Laravel SDK 0.14.1 adds `ContainsText` for partial text filters. Call `->filters($listQuery, true)` on an authorized query for multiple keywords. Existing one-argument calls keep their behavior. Enable text fields after adopting a compatible Core.

## Register a Signal topic

Return an `AgentToolDeclaration` with a `SignalTopic` from your existing
`AgentToolContribution::agentTools()`. Core uses the same topic metadata for
its built-in sources. Add the title and description keys to your App's catalog
translations. Use a stable namespaced key so saved subscriptions survive updates.

```php
use Nexia\Agent\AgentToolDeclaration;
use Nexia\Agent\AgentToolLane;
use Nexia\Agent\AgentToolRouting;
use Nexia\Agent\AgentToolTier;
use Nexia\Agent\SignalTopic;

$topic = new SignalTopic(
    key: 'sample-time.leave_changes.read',
    titleKey: 'sample-time.signal.leave_changes',
    descriptionKey: 'sample-time.signal.leave_changes_description',
    permissions: ['sample-time.leave_request.read'],
    guidance: 'Prioritize requests that need the employee’s attention.',
);

return [new AgentToolDeclaration(
    key: $topic->key,
    tier: AgentToolTier::Auto,
    routing: AgentToolRouting::read(AgentToolLane::DirectData),
    description: 'Recently changed leave requests for the current employee.',
    method: 'GET',
    path: '/api/legal-entities/{legalEntity:public_id}/sample-time/me/signal/leave-changes',
    permissions: $topic->permissions,
    signalTopic: $topic,
)];
```

Use a dedicated App-owned GET route with one existing App read permission. Use
your ordinary permission middleware and record-level filters for the signed
actor. The route can be tenant-wide or scoped to the resolved Legal Entity.
Core applies current App admission, permission and Agent tool policy on both
scheduled collection and history reads.

- For collection, accept `since`, `until`, `today_end` and `limit` as query
  parameters. The dates are ISO 8601 timestamps. Return the most recently
  changed visible records in the window, with a stable ordering for ties.
- For history, accept `ids[]` and `limit`. Return only the requested records
  the actor can still read. Apply the permission and record policy again.
- Return `{"items":[...]}`. Each item requires a stable public string `id`, a
  short `title`, and a relative in-app `href`. Include `changed_at` in collection
  responses. The optional `state` and `due_at` fields supply briefing context.
  Return an empty list when the actor has no matching records.

Core sends a bounded sample of the selected records to the summarizer. Keep
optional guidance about which facts to prioritize. Introduce the declaration
only on a Core installation that supports Signal topics.

### Grouped topics

On a Core version that accepts group metadata, set `group` to a
`SignalTopicGroup` with an App-owned key and a catalog translation key. Use the
same key and title for every topic in a group. Topic keys, descriptions and
read permissions continue to apply individually.

### Model-backed topics

Implement `SignalTopicContribution::signalTopics()` and return a list of
`SignalTopic` declarations. For example, a Resource can send a weekly reminder
for requests that still need approval.

```php
return [new \Nexia\Agent\SignalTopic(
    'example.pending_requests', 'example.signal.pending', 'example.signal.pending_help',
    ['example.request.read'],
    source: new \Nexia\Agent\SignalModelSource(
        'example.request',
        conditions: [['field' => 'state', 'operator' => 'eq', 'value' => 'pending']],
        hrefTemplate: '/apps/example/requests/{id}',
    ),
    delivery: [new \Nexia\Agent\SignalDeliveryRule(
        'weekly', \Nexia\Agent\SignalQueryMode::Current, \Nexia\Agent\SignalDeliveryTiming::Weekly,
        \Nexia\Agent\SignalDeliveryRepeat::WhilePending,
        ['time' => '09:00', 'timezone' => 'user', 'weekdays' => [1]],
    )],
)];
```

Relative delivery rules accept `catch_up: false` in their schedule to skip
occurrences from earlier calendar days in the configured timezone.

The source must be an owned public Resource with a registered authorization
model and a row view policy. The Runtime uses its canonical `public_id`,
declared label fields and existing grant. A reference uses a declared local
ID field and the referenced Resource's read permission. The provider can be
the same App or a declared prerequisite App. Referenced conditions and date
aliases use `alias.field` and only authorized public fields.

Use `changed_at` for explicit change rules and declare the date alias used by
a relative rule. The rule accepts a next check, delay in minutes, daily or
weekly selection, monthly or quarterly days (including `last`), or signed
calendar-day offsets from the date alias. Use dates such as a due date or an
expiration date maintained by the App. Topics support up to 32 windows across
rules and relative offsets. Calendar rules use the subscriber timezone or the
tenant business timezone and run at the next eligible hourly check. A
matching record appears once per briefing, and pending records can reappear
at later occurrences. The SDK, Runtime and Core must all support this contract.

## Report a handled operation failure

Use `OperationFailure::with()` when a governed write returns a successful HTTP
status and some or all of its work failed. Pass the existing object-shaped
response and one or more failure reasons.

```php
use Nexia\AppRuntime\OperationFailure;

return response()->json(OperationFailure::with(
    ['data' => $result],
    'batch_update',
    new OperationFailure('validate_item', 'item_access_denied', count: $failedCount, httpStatus: 403),
));
```

The helper attaches up to eight reasons. Use fixed operation, stage, and code
identifiers. Each starts with a letter and contains up to 100 letters, digits,
dots, underscores, or hyphens. Exclude account IDs, tenant data, and exception
text. The helper skips invalid reasons and omits out-of-range optional counts
and inner HTTP statuses. Pass no reasons to return the original payload.

The helper performs no I/O. A compatible Core reports these diagnostics in
the Developer Console after the existing production write receipt completes.
See [Test an App](https://developers.nexia.to/docs/building-apps-test-an-app).

## Reference conditions for governed writes

Use `PartyWritePreconditions` when an App save depends on selected Party properties:

```php
use Nexia\Identity\Contracts\Actor;
use Nexia\Identity\Contracts\PartyWritePreconditions;

app(PartyWritePreconditions::class)->register(
    app(Actor::class),
    $partyPublicId,
    ['person' => true, 'archived' => false],
);
// Save App-owned data after registration using your normal App transaction.
```

This requires the matching Core/runtime implementation, a host-governed mutating
request, the current actor, and `directory.party.read`. Agent custom tools must
declare that permission. Ordinary delegated resource actions do not yet support
this callback. Unsupported execution contexts reject the call.

Choose only conditions your operation needs: `person`, `organization`, and
`archived` are strict booleans. At least one is required. Use canonical lowercase
Party public IDs, with at most 100 distinct targets per request. Identical
registration is repeatable; changing a registered target's conditions is rejected.
Registration itself changes no Party or App business data.

Core checks these conditions during registration and again under its own row
locks before finalizing the App's success. If a condition changed or a Party
vanished, the operation needs review even if App data already committed. Preserve
the pending result and inspect saved data; do not blindly create another request.
Closing review retains saved data and does not report success or undo the write.

This method does not hold Core locks for the App transaction or promise a shared
rollback. Use the explicit party and organization conditions; local-only directory
lock methods are not part of the shared SDK.
This contract requires coordinated SDK/Core/runtime adoption; package publication
does not prove that the selected App runtime has adopted the contract.

## Functional currency

Legal Entity objects may implement `Nexia\Organization\Contracts\HasFunctionalCurrency`.
Check the interface before calling `functionalCurrencyCode()` and
`functionalCurrencyMinorUnit()`. Both return nullable values: absence does not imply
KRW. Use a compatible Core and App runtime and validate currency and precision at
write boundaries. This contract does not itself enable foreign-currency posting or settlement.

## Organization conditions

Use the current actor with `OrganizationWritePreconditions::register()` before App
persistence. Legal-entity activity and dated unit membership/effectiveness are
separate predicates; choose only those needed by the operation:

```php
use Nexia\Organization\Contracts\OrganizationWritePreconditions;

$conditions = app(OrganizationWritePreconditions::class);
$conditions->register(app(Actor::class), [
    'type' => 'legal_entity',
    'id' => $legalEntityPublicId,
    'expected' => ['active' => true],
]);
$conditions->register(app(Actor::class), [
    'type' => 'operating_unit',
    'id' => $operatingUnitPublicId,
    'legal_entity_id' => $legalEntityPublicId,
    'as_of' => $businessDate, // YYYY-MM-DD; effective-until is exclusive.
    'expected' => ['affiliated' => true, 'effective' => true],
]);
```

These IDs are public UUIDs. `active` uses the LegalEntity contract's active
organization meaning. `affiliated` checks the unit's legal-entity relationship on
the supplied date; `effective` checks the unit's own status and effective period.
A missing identity fails regardless of the selected boolean. Registration requires
visibility through this App's declared organization permissions and current grants.
A delegated custom tool must declare the relevant permission and retain its exact
selected organization scope, even if the actor can access other organizations.
Standard delegated create/update/delete actions use only their selected resource
permission and organization scope for these conditions. They gain no directory
read or profile-write permission.

Party and organization conditions share one 100-target request limit. Identical
registrations are repeatable; predicates for an already registered target/date
cannot be replaced. Completion checks both kinds under Core locks; a later conflict
requires review and may retain App data. Matching SDK, Core, runtime image and
operator callback routes must be adopted together. This is not a replacement for
shared-transaction lock methods or support for ordinary delegated resource actions.

## Reports and actions / 리포트와 액션

A Resource Module can implement `ReportContribution::reports()` and return
`ReportDefinition` values containing an existing `CompositionSpec` and presentation.
Core runs the same authorized Composition query for standalone reports and dashboard
placements. App definitions are read-only; editing saves a new user-owned report.
Ordinary Resource lists remain Resource pages. Widgets place reports, actions or
content and do not create an additional business permission.

Declare Resource operations in `ResourceDescriptor::actions` using
`Nexia\Actions\ActionDefinition`. App-wide operations belong to an
`ActionContribution` and use `ActionTargets::None`. Declare `None`, `One` or `Many`
targets and explicit `ActionPlacement` values. Human placements require a label
key; a single-target route contains `{id}` (or its declared `targetParameter`).
Keep the business handler and authorization in the owning App API. Ordinary CRUD
continues to use `ResourceMutationDescriptor`.

The public `NxActions` host component receives a resource key, placement, optional
current targets and legal-entity scope. Core binds the current selection or offers
an authorized target picker. `onSuccess` refreshes the owning view. Palette commands
are not automatically offered as dashboard widgets. Native catalogs transport inert
report/action definitions; signed requests retain existing permission and receipt
recovery checks. A matching Core and sandbox runtime is required.

리소스 모듈은 `ReportContribution::reports()`에서 기존 `CompositionSpec`과 표현
정의를 담은 `ReportDefinition`을 제공합니다. 앱 원본은 읽기 전용이며 편집하면
사용자 소유 사본으로 저장합니다. 단독 실행과 대시보드 배치는 동일한 조회·권한
계약을 사용합니다. 일반 리소스 목록은 그대로 유지하며 위젯에 별도 업무 권한을
추가하지 않습니다.

리소스 액션은 `ResourceDescriptor::actions`, 앱 전체 액션은 `ActionContribution`에
선언합니다. `ActionDefinition`의 대상 수와 허용 위치를 명시하고 기존 업무 API와
권한 검사를 재사용합니다. `NxActions`에 현재 대상과 법인 문맥을 넘기면 Core가
대상을 연결하거나 선택창을 제공합니다. 팔레트 명령은 대시보드에 자동 노출하지
않습니다. 샌드박스는 선언 데이터만 전달하며 실행·실패 복구는 기존 서명 요청
경로를 사용합니다.

## Developer support / 개발자 지원

Report SDK, setup, CLI, Docker, AI-tool and sandbox problems in the [central developer support tracker](https://github.com/nexia-cloud-os/developer-support/issues). Search existing issues first and include package versions and minimal reproduction steps. Never attach credentials, private Core source or customer data.

SDK·개발환경·CLI·Docker·AI 도구·샌드박스 문제는 [통합 이슈 창구](https://github.com/nexia-cloud-os/developer-support/issues)에 신고하세요. 기존 이슈를 먼저 검색하고 패키지 버전과 최소 재현 단계를 포함하세요. 인증 정보, 비공개 Core 소스와 고객 데이터는 첨부하지 마세요.

## Isolated App execution limits

Isolated App reports feed complete, owner-authorized public Resource projections into the existing Composition SQL planner. Grouped and conditional measures, sorting, comparisons and declared reference relationships reuse that engine. App models and DB connections stay in the runtime. Each Resource read uses a read-only repeatable-read transaction; separate resources are not one distributed snapshot. The source budget is 10,000 records and 1 MiB per Resource plus the shared execution deadline. Missing fields, duplicate identities, incomplete pages, revoked authority and exceeded budgets fail closed. Large analyses should use owner-published reporting projections. Existing result limits remain 100 rows or 500 aggregate buckets. Native reads currently use one selected Legal Entity/Operating Unit context.

## 격리 앱의 실행 범위

격리 앱 리포트는 소유 앱이 권한 검사한 완전한 공개 Resource 데이터를 기존 Composition SQL 계획기에 연결합니다. 그룹·조건부 집계, 정렬, 기간 비교와 명시적 참조 관계는 기존 엔진을 재사용합니다. 앱 모델과 DB 연결은 런타임에 유지합니다. 각 Resource 조회는 읽기 전용 repeatable-read 트랜잭션이며 서로 다른 리소스가 하나의 분산 스냅샷이라는 뜻은 아닙니다. Resource당 10,000건·1 MiB와 공통 실행 시간 제한을 적용합니다. 필드 누락·중복 식별자·불완전한 페이지·권한 회수·한도 초과는 실패로 처리합니다. 대규모 분석은 소유 앱이 공개한 리포팅 projection을 사용합니다. 결과 제한은 기존대로 행 100개·집계 구간 500개이며 Native 조회는 현재 선택한 법인·운영 조직 한 개의 문맥을 사용합니다.

## Shared host compatibility

Core-owned models retain the `HasMedia` and owner-authorization interfaces. Core
registers local media storage by calling `NexiaModel::enableLocalMedia()` in its
provider registration before any model boots. App runtimes must leave it
disabled: local media relations fail closed and model deletion does not query a
local media table. Use existing attachment host contracts in isolated Apps.
Apps require the canonical `nexia-cloud-os/sdk-laravel` package. Previous Composer
package names are not aliases; dependency locks must use the canonical identity.

### Scoped Backend settings

Declare `SettingDefinition` entries through `SettingsContribution`. With the matching
Core update, ordinary App requests can read declared settings without adding
`settings.read` to `platform.required_capabilities`. Existing declarations remain
valid. Background work still needs its own `settings.read` callback.
The selected isolated Runtime implements
`Nexia\Settings\Contracts\AppSettings`; the host determines the App, Tenant and
environment. Core reads declarations from the accepted runtime catalog and
preserves the existing settings APIs. Reads require an authenticated actor and an active, host-selected App execution scope; they never infer another App from a caller-supplied key.

```php
$value = app(\Nexia\Settings\Contracts\AppSettings::class)
    ->get('tenant', 'my-app.access-key');
$result = $value->use(function (#[\SensitiveParameter] $key) {
    // Pass the value only to the intended integration. Return a safe business result.
});
```

Use `app` explicitly for a shared App setting. Identically named keys in the two
scopes never fall back to each other. A missing required value blocks the lookup;
there is no implicit activation-wide requirement. Values are read afresh on each
call. Replacement/revocation affects subsequent lookups, including retries, but
cannot recall an external request or plaintext already acquired by in-flight code.
Do not retain `SettingValue` or captured plaintext in a shared cache, job payload,
log, exception, frontend response or static property. JSON/debug metadata contains
only `configured` and `version`; serialization is refused.

### External HTTP and MCP operations

Resolve `Nexia\Integrations\Contracts\ExternalIntegrations` to execute a registered
operation shared with your App. Core retains the endpoint and credentials; Apps
pass an operation public ID, validated business input, and a stable idempotency key.
The current actor must have permission to use the connection. Matching Core and
container runtime support must be adopted with this SDK contract.

Call `submit()` after your App transaction commits, preferably from durable App
work. Declare `integration.submit` and `integration.result` in that work handler's
`platform_callbacks`. Submission inside an App transaction is rejected because an
App rollback cannot undo a Core receipt or external effect.

```php
$integrations = app(\Nexia\Integrations\Contracts\ExternalIntegrations::class);
$id = $integrations->submit($actor, $operationId, ['order' => $orderReference], $requestKey);
$result = $integrations->result($actor, $id);
```

Submission returns an execution ID, not external success. Results can be `queued`,
`running`, `retrying` (signed webhooks), `succeeded`, `failed`, `cancelled`, or `unknown`; only the original App
and actor with current connection access can retrieve them. Identical submissions
reuse the same execution. Reusing the key with changed input is rejected.
`unknown` means the external effect may have occurred: reconcile with the provider
before explicitly starting another request. Revocation prevents subsequent use;
it cannot recall a request already sent. Do not log returned business data.

## Staged tenant migrations

PHP SDK 0.10.1 accepts an optional `tenant_migration_phases.contract` list in
`nexia.json`. Alternatively, put the same `contract` list in
`database/tenant-migration-phases.json`; do not declare both locations. The file
form is also supported by older SDK-based developer tools. List unique migration
basenames without `.php`, for example:

```json
"tenant_migration_phases": {
  "contract": ["2026_10_18_000001_add_document_reference"]
}
```

For the file form, its whole contents are `{"contract": ["2026_10_18_000001_add_document_reference"]}`.
Use a contract phase when the previous runtime still needs a column or constraint
that the migration removes or replaces. Keep the new App usable before the
contract phase runs; for example, an old uniqueness constraint may temporarily
reject values that the new version eventually permits. Add a new migration
instead of changing an already deployed one. Run `nexia check` and review the
submission's migration results; source checks do not verify production cutover.

Use this only with a host and runtime supporting staged migrations. Listed
migrations run after the previous runtime has retired; all other migrations
remain in the preparation phase. The new App must keep its ordinary screens
working until the deferred tables or constraints are ready. The platform binds
the declaration to the submitted migration files and checksums. This declaration
does not authorize a developer to bypass retirement or replay uncertain writes.
Apps without this field retain their existing migration behavior.

### Conditional profile contributions

`SlotWidgetDescriptor` accepts optional `availabilityResourceKey`. For the
Core-owned `profile.team.overview` API-v2 slot, declare an App-owned resolvable
ResourceDescriptor and ResourceReferenceResolutionContribution. The contract
must be discoverable (`publicForIntegration: true`); it may remain excluded
from Builder (`publicForBuilder: false`). Public discovery does not grant data
access. The resolver accepts the actor public ID only with the same actor,
selected Legal Entity and `<app-key>.profile-availability` purpose. Return a
ResolvedResourceReference with only `fields.visible: bool` after independent
permission/population checks. Lookup failures should propagate, not become false.

Requires the matching Core host. The host hides false results and shows retry
on unresolved or invalid responses. The optional field is omitted from legacy
wire declarations when null. Profile props remain v2; `visibility: owner`
describes workspace ownership, never permission to read or grant data for
other people. Every App endpoint must enforce its own subject authorization.


### Shared document data

`Nexia\DocumentData\Contracts\DocumentDataHost` separates metadata discovery
from owner-authorized value resolution. Contributions use
`AppDescriptors\DocumentDataSourceDescriptor` and explicitly declare purposes.
Use `DocumentDataSourceProvider` with `DocumentDataQuery` and `DocumentDataResult`.
The Signature names remain compatible. The two protected result classes keep
their original PHP storage identity so both versions can restore private fields.
Use the documented wire format across hosts and avoid dispatch by PHP class name.
Stored fields written before 0.13.5 default to exclusion from batch review.
Sources without personal document settings remain unconfigured on restore.
Do not send native PHP objects to those readers. A field opting into batch
review requires a host that supports it.

The matching Core and native
runtime must be adopted before an App consumes this host: PHP SDK 0.10.10,
Core 0.8.152 and Manager 0.1.0-alpha.75 or later. See the
[document-data reference](https://developers.nexia.to/docs/app-sdk-electronic-signature-contracts)
for stable bindings, pagination and unchanged protected-result limits.

### Grouped Resource Reference resolution

Check [Permissions and roles](https://developers.nexia.to/docs/architecture-permissions-and-roles)
for the difference between a grant boundary and its subjects. Before using a
batch for migration or synchronization, follow the
[reference guide](https://developers.nexia.to/docs/platform-extensions-resource-references)
and run the partial-result example in
[Test an App](https://developers.nexia.to/docs/building-apps-test-an-app).

Use one immutable selector per effective date with an injected
`ResourceReferenceQueries $references`. Keep the actor, Legal Entity,
operating unit and purpose in the authorized resolution context. Supply
`DateTimeImmutable` dates. Only opt into shared failure when every request
may fail together.

```php
$base = $references->query($resourceKey, $context)->whereIn('id', $resourceIds);
$dates = ['first-date' => $firstDate, 'second-date' => $secondDate];
$queries = [];
foreach ($dates as $date) {
    $queries[] = $base->asOf($date)->effectiveThrough($date);
}
$batch = $references->queryBatch($queries)->allowSharedFailure()->get();
if ($batch['status'] !== 'success') {
    throw new RuntimeException('Reference group unavailable.');
}
$resolved = [];
foreach (array_keys($dates) as $index => $key) {
    $resolved[$key] = [];
    foreach ($batch['data'][$index]['data'] as $item) {
        $resolved[$key][$item->resourceId] = $item;
    }
}
```

Missing or denied IDs may be omitted. Never retry them through an unscoped
lookup. Use schema-validated fields by default. Only use `useProviderFilters()`
when the owner explicitly handles the context filters and sort. Providers can
ignore these hints. They cannot grant access. Fluent field filters and sorting
still require a query schema. Supply at most 20 filter fields across the
context and fluent calls. Use `orderBy('label', 'desc')` for descending order.
The leading minus belongs only in the context form `sort: '-label'`.

The transport splits requests into at most 31 groups and
400 total selectors, with at most 100 unique IDs per group fragment. Bound the
consumer's input window too: transport splitting does not bound the entire
input collection or an owner's in-memory result size.

Owners opt in explicitly by implementing
`Nexia\ResourceReference\Contracts\ResourceReferenceGroupedResolutionContribution`,
which extends `ResourceReferenceBatchResolutionContribution`. Its
`resolveManyGrouped(array $groups, ResourceReferenceResolutionContext $context)`
returns `array<group-key, array<resource-id, ResolvedResourceReference>>`.
Register the same resolver contribution as before; implement the inherited
single/batch paths as well. Deploy the compatible SDK and host/runtime dispatch
before adopting this interface. The matching runtime calls the grouped owner
once per bounded request; owners without this capability keep the existing
per-group batch/single resolution fallback. A grouped HTTP call alone therefore
does not prove that owner SQL is batched.

Inside the grouped owner, read relevant local rows and relations once for the
bounded selector set, then evaluate each group's exact date, filters and
`effective_through`. Preserve the owner's interval boundaries (including any
exclusive end date), timezone and assignment precedence. A broad min/max date
query only supplies candidates; it must not substitute one date's result for
another's. Return each reference with its group's exact `asOf` and enforce live
actor, organization, purpose and record authorization for every group. Reusing
loaded models within this invocation is allowed; caching authorization across
requests or treating a denied reference as permission to read a projection is
not.

Measure both sides of this boundary in focused tests. Use an isolated App
fixture with repeated IDs across dates and units, count outgoing host calls and
owner SQL separately, and assert a query budget that does not multiply by
rows × dates × units. Compare small and large inputs, first/last effective-day
boundaries, denied actors, separate invocations after data changes, and legacy
fallback results. Record elapsed time and peak memory without logging IDs,
payloads or tokens. Finally time the actual authorized workflow, including file
reading and result preparation; a mocked transport benchmark is not end-to-end
performance evidence.

## Restricted candidate pages / 제한된 후보 조회

Use a dedicated resource to check known candidates for a declared purpose.
The provider needs a Laravel SDK containing `RestrictedResourceReferenceProvider`
(2.1.2 lacks it). First install the compatible SDK in the provider and runtime,
then enable matching Manager and Core support before registering the provider.
Enable the consumer last. Reverse this order for rollback. Existing resources
and consumer query methods stay unchanged.

이미 알고 있는 후보를 특정 업무에서 확인할 때 전용 리소스를 사용합니다.
공급 앱과 런타임에 `RestrictedResourceReferenceProvider`를 포함한 Laravel
SDK를 먼저 설치하세요. 2.1.2에는 이 클래스가 없습니다. 호환되는 Manager와
Core를 적용한 뒤 공급자를 등록하고 소비 앱을 활성화합니다. 롤백은 역순으로
진행합니다. 기존 리소스와 소비 앱의 조회 메서드는 유지됩니다.

### Provider / 공급 앱

Extend `Nexia\ResourceReference\RestrictedResourceReferenceProvider` in a
dedicated contribution. Do not implement other reference contribution
interfaces. Ordinary ID lookup returns null and older runtimes cannot
dispatch the candidate method. Leave ordinary providers' `querySchema()`
unchanged.

별도 공급자에서 `Nexia\ResourceReference\RestrictedResourceReferenceProvider`를
상속하세요. 다른 참조 공급 인터페이스를 함께 구현할 수 없습니다. 일반 ID
조회는 null을 반환하며 구 실행기는 후보 전용 메서드를 호출할 수 없습니다.
일반 공급자의 `querySchema()`는 변경하지 않습니다.

Use an active `ResourceDescriptor` with `publicForBuilder: false`,
`publicForIntegration: true`, `searchSchema: []`, `actions: []` and
`mutation: null`. Exclude this resource from composition. Declare the filter
and up to 20 distinct output fields per purpose in `fieldSchema`, using names
matching `[a-z][a-z0-9_]{0,79}`. The SDK reserves `id` for direct lookups.

활성 리소스 설명자에 `publicForBuilder: false`, `publicForIntegration: true`,
`searchSchema: []`, `actions: []`, `mutation: null`을 지정하고 합성 대상에서
제외합니다. 후보 필터와 목적별 출력 필드 최대 20개를 중복 없이 `fieldSchema`에
등록합니다. 이름은 `[a-z][a-z0-9_]{0,79}`를 따르며 `id`는 직접 조회용 예약어입니다.

Declare 1–50 stable rules in `restrictedReads()`. Prefix both purpose and
active `.read` permission with the consumer App key (160 characters maximum
each). Match the permission's assignment scope to the population.

`restrictedReads()`에 고정된 규칙 1~50개를 선언합니다. 목적과 활성 `.read`
권한은 모두 소비 앱 키로 시작하며 각각 160자 이하입니다. 권한 부여 범위와
대상 집단을 일치시키세요.

```php
protected function key(): string
{
    return 'sample-owner.candidate';
}

public function restrictedReads(): array
{
    return [
        'sample-consumer.assignment' => [
            'permission' => 'sample-consumer.assignment.read',
            'population' => 'legal_entity',
            'filter' => 'candidate_id',
            'fields' => ['name'],
        ],
    ];
}
```

Implement `authorized($context)` to verify the declared rule through
`SubjectPermissionAuthorizer`. In `resolveCandidates($ids, $context)`, check
current membership and owner row policy using local data before counting.
Return each visible ID once with `resourceId` and `display` equal to the
requested ID, the requested `asOf` and only approved scalar or null fields.
Omit links, revisions, state and protected values. Return a single
`ResourceReferencePage` with `perPage` equal to the number of candidates
and `total` equal to the visible count. No further callbacks are available.

`authorized($context)`에서 `SubjectPermissionAuthorizer`로 선언한 규칙을
검증합니다. `resolveCandidates($ids, $context)`에서 공급 앱의 현재 소속과
행 정책을 적용한 뒤 허용된 후보만 한 번씩 반환합니다. `resourceId`와
`display`는 요청 ID로, `asOf`는 요청 시점으로 설정합니다. 허용 필드의 단일
값이나 null만 제공하며 링크·버전·상태·보호 값은 제외합니다. 한 페이지의
`ResourceReferencePage`에 전체 후보 수를 `perPage`로, 허용된 건수를
`total`로 지정합니다. 추가 콜백은 지원하지 않습니다.

### Consumer / 소비 앱

Check the business permission first. Use the current user, legal entity and
business date. For `operating_unit`, pass the exact unit in the same entity.
Send a list of 1–50 distinct, trimmed string IDs (1–160 characters each).
Use no other filters, text search, sorting, protected values or date ranges.

업무 권한을 먼저 확인합니다. 현재 사용자와 법인 및 업무 기준일을 사용하고
`operating_unit`이면 해당 법인에 연결된 정확한 운영조직을 지정합니다.
앞뒤 공백이 없는 문자열 ID(1~160자) 1~50개를 중복 없이 목록으로 보냅니다.
다른 필터, 검색어, 정렬, 보호 값, 기간 조건은 사용하지 않습니다.

```php
$context = new \Nexia\ResourceReference\ResourceReferenceResolutionContext(
    $legalEntity, $actor, $today, 'sample-consumer.assignment',
);
$result = $references->query('sample-owner.candidate', $context)
    ->whereIn('candidate_id', $ids)->page(1, count($ids))->get();
$page = \Nexia\ResourceReference\ReferenceQueryResult::page($result);
if ($page === null || $page->total !== count($page->items)) {
    throw new RuntimeException('Candidate page unavailable.');
}
```

For larger sets, split each scope into chunks of up to 50. Request page 1
with the actual size of each chunk, including the last. When using
`queryBatch()`, check every result in order and keep partial results separate.
Propagate failures. An omitted candidate may be inaccessible. Never infer
deletion, complete a migration or retry with a broader lookup.

후보가 많으면 범위별로 50개 이하로 나누고 마지막 묶음까지 각 묶음의 실제
건수로 1페이지를 요청합니다. `queryBatch()`를 사용할 때는 개별 결과를 순서대로
검사하고 부분 결과를 구분하세요. 실패는 호출자에게 전달합니다.
누락된 후보는 접근 범위 밖일 수 있으므로
삭제나 이관 완료의 근거로 삼거나 더 넓은 권한으로 다시 조회하지 않습니다.

## Optional custom read batching

A read-only JSON GET controller method may declare `#[Nexia\AppRuntime\BatchableRead]`.
The catalog exporter discovers its registered routes; the existing SDK HTTP API
continues to work without declaration. See [read batching](docs/read-batching.md)
for authorization boundaries, non-blocking development info and rollout order.

## Paged import review

The optional [paged import review contract](docs/paged-import-review.md) requires `PagedImportDecisionProvider` in the installed SDK and support in both Core and the App runtime. Existing imports remain unchanged.

## Released optional contracts

The table records historical release versions for migration. Check the current
host range and runtime capabilities before choosing a package.
Apps must adopt the required PHP package and keep actor/record authorization.
SDK installation alone does not enable an App workflow.

| Contract | PHP SDK | Procedure |
| --- | --- | --- |
| `PersonLegalEntityAccess::end` | 0.10.13 | [Company access termination](https://developers.nexia.to/en/docs/app-sdk-sdk-contracts) |
| `ApprovalSubmissionHost` | 0.10.15 | [Background submission](https://developers.nexia.to/en/docs/app-sdk-approval-contracts) |
| `PersonProfileHistory::pageForAuthorizedHr` owner reference | 0.10.15 | [Authorized profile history](https://developers.nexia.to/en/docs/app-sdk-sdk-contracts) |
| `IncrementalResourceImportPipeline` and `resultRowsPath` | 0.10.16 | [Resumable imports](https://developers.nexia.to/en/docs/building-apps-import-and-export) |

Implementations of `PersonProfileHistory` must accept the final optional
`?ResourceRef $authorizationResource = null` parameter. An owner reference is
not a permission grant; callers omitting it still need directory authority.
Approval receipts are not completed cases, and pending import checkpoints are
not eligible batches. Keep uncertain results under their original request keys.

### Party business classifications and relationships

`Party::roles()` and `Party::relationships()` read active roles and directed relationships in
batches. `Party::searchByRoles()` filters by role codes and an independent person /
organization filter. The current actor needs directory read authority; results
are limited to Parties and relationship endpoints that actor can see. A role
such as `core.customer` is a classification of a Party, not a directed edge.

For a host-governed write, include `roles` or `relationships` in
`PartyWritePreconditions::register()` when the selected Party must still satisfy
those conditions. Relationship conditions use `code`, `direction` (`incoming`
or `outgoing`), and `other_party_public_id`. Registration does not prove the
App write completed: the host checks again at completion and a later conflict may
require review with App data retained. The matching Core and runtime are needed.

### Independent reference searches

Build a list of `$references->query($key, $context)->search($text)->limit($limit)`
selectors and execute `$references->queryBatch($queries)->get()`. Inspect the
outer error and every item status in input order. Use `allowSharedFailure()`
only if neighboring reads may fail together. Each owner authorizes its own
read. For ordinary pages use `page($number, 25)`. Use `page($number, 500)`
explicitly to preserve the default effective-range window across pages.

### Optional batch identity and complete range queries

On SDK 1.x, compatible hosts may implement `BatchActorDirectory::findByPublicIds()` and `BatchCanonicalPartyDirectory::findCanonicalByPublicIds()`. Check for each optional interface before use and retain the existing single-ID lookup. Actor visibility and Party merge/visibility semantics remain unchanged; missing or invisible parties are omitted.

For paged reads across legal entities, build one `query($key, $context)->effectiveRange($from, $until)->page($page, $perPage)` per entity. When a transport failure may affect neighboring reads, execute them with `queryBatch($queries)->allowSharedFailure()->get()`. Each result belongs to its original input position. A supporting runtime can combine the exchanges. Older transports continue to execute queries individually.

Use `$references->query($key, $context)->searches($terms)->effectiveRange($from, $until)->complete()->get()`.
Owners implement `ResourceReferenceCompleteEffectiveRangeSearchContribution`
and return `null` if the authorized result cannot be completed within the
supplied limit. Handle `COMPLETE_RANGE_UNAVAILABLE` separately from a
successful empty list. Preserve the same authorization and filters in any
fallback. Never treat a partial result as complete. Existing effective-range searches accept explicit limits up to 100,000, while the omitted limit remains 10,000. Existing response size limits still apply. Adopt matching Core and App runtime versions before using these capabilities; this SDK release alone does not update them.

## Read shared Foundation references

Use `ResourceReferenceQueries` on a supporting host for direct reads of
`core.foundation_item` and `core.foundation_counterparty`. Select IDs with
`where('id', $id)` or `whereIn('id', $ids)`, and use `queryBatch()` for
independent reads. Inspect each result status before using its data. On form
save, use `ResourceReferenceSelections::resolve()` with the declared field,
actor, record's Legal Entity and effective date. Preserve the values applied
to the transaction.

The same contracts support shared finance references when the Core host
provides the target and the Legal Entity has the catalog records. The
[Resource Reference guide](https://developers.nexia.to/docs/platform-extensions-resource-references)
lists the finance targets and grants and explains how to preserve existing IDs.

## Write shared records

Resolve `Nexia\Foundation\Contracts\FoundationRecords` on a matching runtime.
Keep `ResourceReferenceSelections::resolve()` for declared selection validation.
Apps built against older SDKs keep their runtime binding. New code uses only `FoundationRecords`.

Apps with a signed write and the exact optional capability
`foundation.records.create.<resource_key>` or `foundation.records.update.<resource_key>`
may write finance catalogs. Core checks the actor's management grants. Use
`create($actor, $resourceKey, $legalEntityPublicId, $attributes, $requestId)` or
`update($actor, $resourceKey, $legalEntityPublicId, $publicId, $revision, $attributes, $requestId)`.
Supply the complete editable fields, including status. Keep the returned `public_id`
and `revision`. Reuse the request UUID only for an unchanged retry.
Supported targets are accounts, fiscal periods, payment terms, financial institutions,
company accounts, cost centers, profit centers and projects.
For `core.foundation_item`, use `create` with code, name, base_unit_public_id and tracking_mode.
Use `update` with the returned ID and revision, an enabled Legal Entity, code and name.
Mapping external identities through `map` and `register` still requires publication approval.

### Save directory models

Keep existing App locks for existing calls. Use the matching SDK and runtime
for model writes. After the managed views or CLI snapshot have been refreshed,
filter Parties by `type`, Operating Units by `name`, `unit_type` or `visual_color`,
and Sites by `name` or `site_type`. Existing aliases still work. Use
`Party::with(['legalEntity', 'user'])` and `OperatingUnit::with('children')`
for eager loading. These relationships return basic directory rows.
Contact details and business numbers are available through authorized detail
reads and lookups. They are not SQL columns on the basic view.

Use `create()`, model `update()` and `save()` from a signed App write request. Declare
`foundation.records.create.<resource_key>` or `foundation.records.update.<resource_key>`
under `optional_capabilities`. Keep `public_id` in queries. A save runs in Core and
does not write to the SQL view. Prefer the returned model over a local snapshot
that may still show old values. Eloquent `insert()`, `insertGetId()`, filtered
`update()`, `delete()` and `restore()` use the same host. Each batch is one
transaction within the runtime request size and deadline. Filters run on the
basic projection. Keep IDs in the query and check for stale local data.
`delete()` archives a Party, deactivates a User or marks a structure record
inactive. `restore()` reverses that state. Permission checks include Party
delete or restore and the corresponding account lifecycle action.
Use `insertUsing()` with a query builder, Eloquent relationship or closure to copy selected rows. For grouped
queries and unions, select the target model's `public_id` in every branch. A batch
changes each ID once. `updateOrInsert()` looks up a match on the basic projection
before sending the write. Another request may change the record in between.
Use lookup fields that Core also accepts when creating a record.
Direct SQL writes and database-native upserts would bypass the host's permission and revision checks.
Use the Eloquent builder for writes. Physical deletion is unavailable because Core retains shared identities.
`insertGetId($fields)` returns the local key. Request `insertGetId($fields, 'public_id')` for the public ID.
A filtered `restore()` targets only inactive, archived or deactivated rows. Refresh the managed views
or CLI snapshot before using Legal Entity `status`.

`Party::details()`, `Party::roles()` and `Party::relationships()` split distinct public IDs into
groups of 100. Results use lowercase IDs and omit inaccessible records. Each response still has
a size limit. Reduce the selection if a response is too large.

To create a login for an existing person, select the person's `key` and call
`$person->user()->create($fields)` with a name, email and `legal_entity_public_id`.
The relationship supplies `party_key`. Omit `person_party_public_id` in that call.
With `User::create()`, either identifier can select the person. Supply only one.
Include `public_id` when loading models with `withDetails()`. A `pluck()` call
returns only values from the basic projection.

To move an Operating Unit, call `$unit->parent()->associate($parent)` and
`$unit->save()`. Use `dissociate()` and save to clear the parent. Core checks the
entity and hierarchy. Supply only one of `parent_key` and `parent_public_id`.
Core rejects unknown top-level structure fields.

Keep the fields you edit in the original query. For Party and structure models
without a revision, a save compares edited fields loaded under the same names.
On conflict, reload and review the changes before retrying. Use
`Party::withDetails()` for profile edits with a revision. A filtered batch
does not compare each row with a previously displayed form. Keep batches small
enough to fit one request, since the full write payload stays in memory.

| Model | Resource key | Fields and authority |
| --- | --- | --- |
| `Party` | `directory.party` | Shared profile fields with directory read and the corresponding write permission |
| `LegalEntity` | `enterprise.legal_entity` | Legal Entity form fields and enterprise structure read and write permissions |
| `OperatingUnit` | `operating_unit.structure` | Operating Unit fields, including the owning `legal_entity_public_id` on creation |
| `Site` | `enterprise.site` | Site fields and owning `legal_entity_public_id` on creation |
| `User` | `tenant.user` | Immediate account creation with explicit `legal_entity_public_id`, or status changes to `deactivated` or `active` with the corresponding lifecycle permission |

Unit and Site writes need enterprise structure read and the corresponding create or update permission.
User writes require user read access. Use the invitation flow for SSO pre-registration.
Reactivating an unverified user preserves the verification requirement. Use the linked Party for contact edits.

```php
use Nexia\Laravel\Directory\Site;

$site = Site::create(['legal_entity_public_id' => $entityId, 'code' => 'S01', 'name' => 'Warehouse']);
$site->update(['name' => 'Main warehouse']);
```

### Counterparty identity

With matching Core, SDK and runtime versions, use the Party model directly in
a signed App request. Declare `foundation.records.create.directory.party` and/or
`foundation.records.update.directory.party` under `optional_capabilities`.
The actor needs `directory.party.read` and the corresponding create or update grant.

```php
use Nexia\Laravel\Directory\Party;

$created = Party::create(['type' => 'organization', 'legal_name' => $name]);
$created->update(['contact_phone' => $phone]);
$party = Party::withDetails()->where('public_id', $partyId)->firstOrFail();
$party->website_url = $url;
$party->save();
```

Filter on the basic view, keeping `public_id` in the selection. `withDetails()`
hydrates visible profiles in batches of 100. For exact IDs use
`Party::details([$partyId])->get($partyId)` (null when missing or invisible).
Model writes send changed fields to Core. A basic model fetches its revision
at save time. For forms retain the revision from the original detail read.
Login policies remain separate from profile edits.

For `core.foundation_counterparty`, use the existing `FoundationRecords` with
`foundation.records.create.core.foundation_counterparty` or
`foundation.records.update.core.foundation_counterparty` in the signed App.
Read the Party via the reference's `fields.party_public_id`. Keep the relationship
ID separate. A `type_locked` Party cannot be edited through the relationship.
Pass `role_codes` with either `party_public_id` or a new `party` to `create`.
You can include `code`, `notes`, `classifications` and a new organization's
`contact` in the same transaction. Adding a contact requires `directory.relationship.create`.
Reuse the same request ID and payload when retrying a write after a lost response.
Pass the relationship ID, observed `revision` and only `['party' => $changes]`
to `update`. Changes apply to all links to the same Party. A stale revision
requires a fresh read. [Resource References](https://developers.nexia.to/docs/platform-extensions-resource-references)

## Publish an identity to the shared item catalog

Use `Nexia\Foundation\Contracts\FoundationRecords` from an installed App's
signed write request. The matching Core and App runtime must be available,
and the App declares `foundation.item_publication` in
`platform.optional_capabilities` in `nexia.json`. An App with a scoped callback
grant can publish items and still use ordinary file attachments.
A tenant administrator enables the App for a Legal Entity with
`PUT /api/legal-entities/{legalEntityPublicId}/foundation/catalog/publishers/{appPublicId}`
and `{"enabled":true}`. The current actor must have shared item read and use
management permissions for that Legal Entity. `register` also requires the
tenant-wide item management permission.

- `map($actor, 'core.foundation_item', $legalEntityPublicId, $externalId, $itemPublicId)` connects
  the case-sensitive external ID to an existing item available to the selected
  Legal Entity. Use this when an App takes over an existing shared item.
- `register($actor, 'core.foundation_item', $legalEntityPublicId, $externalId, $attributes)` creates and connects a new shared item.
  Supply `code`, `name`, `base_unit_public_id` and optionally `tracking_mode`
  (defaults to `none`). Core rejects a code already used in the catalog.

Both methods return the shared item public ID. Repeating the same operation
with the same values returns that ID. An external ID is scoped to the App and
Legal Entity and stays linked to its original item. An administrator can
revoke publication with `{"enabled":false}`.

## Migrate item publication and finance writes

Laravel SDK 0.14.0 removed `ItemPublications`. Use `FoundationRecords` in 1.0. Keep the existing lock until the runtime
accepts the target SDK and Core supports signed writes. Use the
authenticated `$actor` and authorized Legal Entity public ID from the write
request. Keep the same external ID when migrating an existing link.

For `map` and `register`, insert the resource key after the actor. Move the
positional registration fields into an array. Choose one operation per item.
Set `$existingItemId` to the selected shared ID, or to `null` for a new item.
Use the App's stable external ID and validated item fields.

```php
use Nexia\Foundation\Contracts\FoundationRecords;

$records = app(FoundationRecords::class);
$key = 'core.foundation_item';
$itemId = $existingItemId !== null
    ? $records->map($actor, $key, $entityId, $externalId, $existingItemId)
    : $records->register($actor, $key, $entityId, $externalId, [
        'code' => $code, 'name' => $name, 'base_unit_public_id' => $unitId,
        'tracking_mode' => 'none',
    ]);
```

Both branches return the item public ID. The actor needs item read and use
management permissions for the Legal Entity. Registration also requires
tenant-wide item management permission.

For an App writing a cost center, declare
`foundation.records.create.core.foundation_cost_center` for creation or
`foundation.records.update.core.foundation_cost_center` for updates. Each
action requires `core.foundation_cost_center.manage` for the Legal Entity.
Pass a complete set of editable fields. Use `null` for `$previous` on creation
and the last saved result when editing.

```php
use Nexia\Foundation\Contracts\FoundationRecords;

$records = app(FoundationRecords::class);
$key = 'core.foundation_cost_center';
$fields = [
    'code' => '00010', 'name' => $name, 'status' => 'active',
    'valid_from' => null, 'valid_until' => null,
];
$saved = $previous === null
    ? $records->create($actor, $key, $entityId, $fields, $requestId)
    : $records->update($actor, $key, $entityId, $previous['public_id'],
        $previous['revision'], $fields, $requestId);
```

Persist `$saved['public_id']` and `$saved['revision']` together. Generate a
request UUID for each distinct operation and reuse it only for an identical
retry. On a revision conflict, reload and review the current record before
submitting a new update.

### Standalone directory tests

With PDO SQLite available, call `Nexia\Testing\DirectoryFixture::forTest()` after
setting up a fresh Laravel application for each test. Register the identities
used by that scenario, for example `$fixture->entity(1, $owner)->actor($actor, [1])`.
The fixture uses an isolated in-memory connection for directory models and
keeps App data on the normal connection. It requires CLI PHPUnit or a Laravel
application in the testing environment. It cannot replace an installed host.

Membership and unit affiliations represent the selected scenario. Test the
actual effective dates, permissions, evidence locks, and cross-database queries
on a platform runtime. No permission is granted by registering an identity.

For SQL subqueries on PostgreSQL, pass the isolated App test connection on
the first call to `DirectoryFixture::forTest($connection)`. It creates
session-local tables under `pg_temp`. Use a fresh connection or roll back
the transaction that created the tables before the next test.

### Standalone resource reference tests

Mock `Nexia\Testing\ReferenceQueryFixture` and supply owner replies such as
`record($key, $id, $context)` or `matches($key, $search, $context, $limit)`.
Bind it as `ResourceReferenceQueries`. The SDK runs the selectors and batch
result handling. Use `Nexia\Testing\ReadsReferenceSelectors` in handwritten
test hosts implementing the same contract. Test transport and authorization
separately with the runtime.

Use `Nexia\Testing\BatchedReferenceQueryFixture` to assert paired searches
with `batchMatches` or grouped ID reads with `groupedRecords`. Return grouped
results under the SDK's original group keys. Searches with different actors
or legal entities still run separately.

### Archived installation seeders

Use `Nexia\AppRuntime\ArchivedSeedVersion` only with a supporting Core and
Manager. Preserve the published class order and exact file contents under
`database/seed-history/{version}.json` as `seeders` and `sources`. Pass the
number of a new executable version. Only pending installations run that
replacement in the original position. Use an ordinary additional version to
correct existing data.
