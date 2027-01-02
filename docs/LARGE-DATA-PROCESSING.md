# Large Data Processing Guide for Nexia Apps

Use this guide when records grow over time or a single operation can touch many rows.
Start with the public contracts in your App and the target sandbox.
Verify that counts and totals cover the authorized selection, ordinary reads stay responsive
and interrupted work leaves a result you can reconcile.

## Review checklist

- [ ] Define the authorized population, business date and row identity before calculating totals or selecting a page.
- [ ] Bound database reads, response bytes, memory and concurrent work independently.
- [ ] Verify that adding rows to a page does not produce one extra remote call per row.
- [ ] Distinguish a preview, a queued operation and a confirmed business change.
- [ ] Test a lost response after commit. Reconcile uncertain writes before retrying.
- [ ] Compare ordinary request latency and result integrity before and during bulk work.

## Choose a supported path

From the App directory, check [Start using the SDK](https://developers.nexia.to/docs/app-sdk-overview) and use these commands to find the relevant contracts. If the CLI lacks documentation support, open the links in this guide. A newly published package can be ahead of a target host. Check resolved versions in the build, the target's supported ranges, the browser exports and the current actor-visible catalog. A version constraint alone cannot establish compatibility.

```sh
nexia docs read app-sdk-overview --locale en
nexia docs read app-sdk-core-data-access --locale en
nexia docs read building-apps-add-api-and-authorization --locale en
nexia docs read platform-extensions-resource-references --locale en
nexia docs read app-sdk-governed-reports --locale en
nexia docs read building-apps-import-and-export --locale en
nexia docs read building-apps-test-an-app --locale en
```

| User intent | Start here | Verify before implementation |
|---|---|---|
| Display a small, closed enumeration | One bounded read | A schema or domain rule bounds both count and width. Today's row count is insufficient. |
| Browse growing App records | Generated Resource controller and model scopes | Exact owner targets, visible fields, supported filters, sort order and pagination response |
| Read Core-owned data | [Read and write Core data by resource](https://developers.nexia.to/docs/app-sdk-core-data-access) | Model availability on this database, authorized keys, purpose and required eligibility checks |
| Resolve another owner's records | [Reference another App record](https://developers.nexia.to/docs/platform-extensions-resource-references) | Provider capabilities, actor, owner, date, purpose and protected fields |
| Show a count or combine approved sources | [Choose a supported report query](https://developers.nexia.to/docs/app-sdk-governed-reports) | Published dimensions, fields, measures, relationships and supported execution plan |
| Import or export a Resource | [Import and export Resource data](https://developers.nexia.to/docs/building-apps-import-and-export) | Declared schema, effective limits, permissions, create semantics and available pipeline capabilities |
| Change business state | Existing owner command or supported SDK operation | Side effects, concurrency checks, transaction and recovery contract |

**Running example.** One million ledger entries are stored. The operator asks for 50 recent entries, a total for the month and names for 12 distinct counterparties. Page the entries, aggregate the entire authorized month by currency and resolve only the page's counterparties. If the user orders by counterparty name, the name must participate in the authorized ordering before pagination. Sorting the 50 display names cannot produce the correct first page.

Record the following before choosing an optimization.

```text
Action | row identity | authorized population and as-of time | expected growth
Rows examined and returned | encoded bytes | concurrent operations | failure outcome
Independent check of the expected result
```

## Establish one authorized population

1. Resolve the current actor, tenant and exact Legal Entity and Operating Unit pairs through the existing policy and target resolver. Two allowed pairs (A, X) and (B, Y) must never become four combinations through independent IN predicates. An empty authorized set must never remove a restriction.
2. Apply record visibility before computing counts, facets, totals or page boundaries. A successful check on one record grants no list access. A label projection cannot filter the underlying business records.
3. Declare which fields may be returned, searched, ordered and grouped. Sorting by a hidden field or exposing counts for a restricted group can reveal private information.
4. Reuse the same business filters, effective dates, deletion rules and time zone across detail, totals, selection and export. Convert a calendar day to a half-open interval from local midnight to the next local midnight. Test time changes and exact boundary timestamps.
5. If visibility requires an owner decision, use an authorized owner query or projection. When exact totals are impossible, use an existing response contract that permits unavailable totals or withhold the operation. Filtering an already paged result can reveal counts and lose visible rows.
6. Recheck authority on execution, continuation and download. Scope any permitted cache by authorization, organization, purpose, time and inputs. Avoid cross-request reuse of protected results when revocation cannot be enforced.

## Preserve the list contract

Follow the controller pattern in [Add a protected API](https://developers.nexia.to/docs/building-apps-add-api-and-authorization). For the standard controller, keep `ParsesResourceListQuery`, the declared field catalog and the generated organization handling. The generated Legal Entity path resolves targets and uses `scopeVisibleForLegalEntities()`. The tenant path authorizes `viewAny` and applies `visibleTo()`. Retain the appropriate path for the Resource.

In the generated controller’s list action, keep the existing authorization and response code. This excerpt assumes an App-owned model with the generated filter scopes, an already scoped builder, no joins, a unique numeric ID and a creation timestamp. The page sizes illustrate the scaffold. Preserve an existing endpoint's own bounds.

```php
$listQuery = $this->resourceListQuery($request, $resource, default: 25, maximum: 100);

$page = $visibleQuery
    ->filters($listQuery)
    ->defaultSort('created_at', 'desc')
    ->orderBy('id', 'desc')
    ->paginate($listQuery->perPage);
```

- Apply a unique tie-breaker only when necessary. Respect explicit user sorting. Qualify columns on joins and avoid repeating a key already used for ordering. Preserve fields required for ownership, actions, identity, relations and serialization.
- Keep the established page metadata and exact total where promised. Use cursor pagination only for an endpoint designed to accept it. Define a stable unique tuple, NULL behavior and direction. A cursor cannot freeze concurrent changes. For a fixed export use the supported snapshot or frozen selection contract.
- Reject unsupported sort columns, directions and filter operators. Bind values. Test literal wildcard characters, Korean text, long fields, blank searches and codes with leading zeros. Bound autocomplete results and avoid requests for every keystroke.
- Reset stale page, cursor and selection state on filter, scope or sort changes. Cancel obsolete reads or discard stale responses. Limit cached pages and clean up polling on navigation. Virtualizing rows only reduces rendering cost.
- Check the SQL behind computed flags, relationships, policies and serialization. For a page with thousands of children per parent, aggregate flags for the authorized page IDs or use indexed existence checks. Compare both plans under skew. Avoid loading every child to compute a Boolean.

### Query plans and indexes

For a frequent Legal Entity equality filter followed by newest-first ordering, test an index such as `(legal_entity_id, created_at DESC, id DESC)` against the real predicates. Include actual isolation keys where appropriate. Compare common and rare values, the busiest organization, the first page and a deep page. Inspect estimated versus actual rows, loops, blocks read and temporary sorts on an authorized isolated database. A sequential scan can be appropriate.

Check write amplification, index overlap, migration locks and rollback before adding an index. Backfill growing tables in bounded, restartable units outside an interactive request. Recheck representative plans after the data distribution changes.

## Keep reports correct

Start with `ReportDefinition::count()` for a generated count. Declare selectable fields in `fieldSchema`. Use the authorized Composition catalog for supported filters, aggregates and relationships. For App-specific calculations use the owning App's protected, bounded query where supported.

- Count the declared unit. Joining a 100-unit order to three lines can produce a total of 300. Aggregate lines by order first, or use an existence predicate. `SUM(DISTINCT amount)` also collapses two valid orders with equal amounts.
- Define currency, measurement unit, conversion date, precision and rounding. Combine partition averages using sums and counts. Distinct counts across overlapping partitions require global deduplication. Preserve zero, unknown, denied and unavailable as distinct outcomes without exposing protected facts.
- Decide whether totals and detail require the same snapshot. Report freshness when using a projection. Reconcile corrections, cancellations, deletes and duplicate events against the ledger.
- For plans that combine authorized data fetched from isolated runtimes, [Choose a supported report query](https://developers.nexia.to/docs/app-sdk-governed-reports) documents 10,000 records and 1 MiB per source and result limits of 100 rows or 500 aggregate buckets. Check the target plan. These figures apply to that path only. Narrow the request or use an approved aggregate when it cannot fit. Never present a partial sum as complete.

## Resolve references without per-row calls

Use supported directory models for authorized model reads and the specific host contract for current eligibility. For another App's records use `Nexia\ResourceReference\Contracts\ResourceReferenceQueries`. Collect IDs from the authorized page. Partition by resource, actor, organization, purpose, date, effective range and protection requirements before deduplication.

In the list action, before serializing the page, inject `$references` and supply the provider key and context. This excerpt assumes a bounded list of validated public string IDs and a single authorized context. It uses the SDK result projection. Let the existing boundary handle `ReferenceQueryFailure` while preserving the failure semantics.

```php
use Nexia\ResourceReference\ReferenceQueryResult;

$ids = array_values(array_unique($pageIds));
$byId = $ids === [] ? [] : ReferenceQueryResult::byId(
    $references->query($resourceKey, $context)->whereIn('id', $ids)->get()
);
$unresolved = array_diff($ids, array_keys($byId));
```

- Map back to the original rows to retain order and duplicates. A successful read can omit inaccessible or absent IDs. Avoid guessing why. Use an allowed placeholder for optional display. Block a dependent write until required references have been validated.
- Use `ReferenceQueryResult::items()` for lists and `::page()` for pages. Only `PAGE_UNAVAILABLE` maps to null in the page helper. Keep filters and ordering fixed as pages advance. Avoid mapping historical revisions solely by ID when several revisions must survive.
- For independent selectors from the same service, call `queryBatch($queries)->get()`. Check the outer error first, then each ordered item's status, error, data and page. Preserve independent successes only if partial display is valid. Use shared failure only if the workflow accepts it.
- Restricted providers require the declared candidate filter, permission and bounded page. Use that capability only when supported. Never fall back to ordinary lookup for denied restricted or protected reads. Keep protected values out of logs, caches and serialized snapshots.
- Measure both network calls and provider SQL. A caller batch can still trigger single-record lookups in the owner. Check the owner's batch contribution before assuming the query count is bounded.

## Design bulk changes for interruption

Choose the correctness boundary first. A balanced posting may require one atomic business operation. An independent set of changes may allow committed units with separate outcomes. Splitting SQL inside one transaction still retains locks until commit. Separately committed units survive later failures.

| Event | Required behavior | Acceptance check |
|---|---|---|
| Select all matching rows | Distinguish page selection from the entire filter. Record exclusions, cutoff and membership semantics. | A later insertion cannot silently expand a frozen selection. |
| Records change after review | Recheck authorization, version and business state at apply time. Check affected rows. | A concurrent edit survives or raises an explicit conflict. |
| A write changes the selection predicate | Advance by an immutable unique key or a frozen target set. | Removing processed rows from the filter cannot skip the next offset window. |
| Two deliveries arrive together | Use the existing atomic claim, receipt or unique operation constraint. Bind it to scope and input. | Only one worker applies the change. Reusing a key for a different payload fails. |
| Worker stops before commit | Roll back the unit. Advance progress only with committed work. | No progress marker gets ahead of the business rows. |
| Worker stops after commit | Reconcile durable receipts before any replay. | Balances, stock movements and notifications are applied once. |
| Cancellation or late failure | Stop scheduling new units. Settle the current unit and guard terminal transitions. | A late callback cannot replace success. Committed rows remain accounted for. |

Use owner commands for transitions. Verify that bulk SQL preserves policies, audit history, model events, dependent records, file cleanup and projections. Keep external effects out of a retried transaction unless the existing delivery and deduplication contract makes them safe. A database rollback cannot recall a sent message.

Queue only the operation identity and minimal authorized references. Restore the actor and scope on every attempt. Bound concurrency and retry counts. Assign responsibility for retries to the appropriate layer to avoid multiplying attempts across clients, workers and transport. Use backoff for transient, safely repeatable work. Stop on unchanged permission, validation or size failures. Keep an unknown outcome blocked until it is reconciled.

## Choose the correct transfer lifecycle

Use [Import and export Resource data](https://developers.nexia.to/docs/building-apps-import-and-export) and the installed SDK. Verify the registered catalog, permissions, administrator limits and available runtime capabilities before choosing a file size.

| Need | Existing contract | Critical boundary |
|---|---|---|
| Ordinary Resource transfer | `ExportImportable` and `transferColumns(TransferSchema $schema)` | Standard model import creates rows. A duplicate key does not request an upsert. Inspect row outcomes after errors. |
| Export a custom projection | `ResourceTransferExportSourceContribution` and `ResourceTransferExportSource` | Apply actor visibility and column restrictions to the source query. |
| Coordinate declared Resource actions | `ImportRecipeContribution` | Use only declared operations and their ownership checks. |
| Own validation, review or apply state | `ResourceImportPipelineContribution` and the App pipeline | Keep the reviewed source, mapping, batch, owner and permissions coupled. |
| Validate a repeatable row source | `ChunkedResourceImportPipeline::validateRowSource()` | Bound each batch. Each new traversal starts at the beginning. |
| Continue across queued invocations | `IncrementalResourceImportPipeline::validateNext()` and `applyNext()` | Confirm the catalog, host setting, queue consumers and runtime all support the path. |
| Recover a committed unit by work ID | `WorkCheckpointedResourceImportPipeline::applyNextForWork()` with `supportsWorkCheckpoint` | Store the signed work ID and result atomically with the business changes. |

For a table export, pass `transferMeta` to `ResourceTable`. Carry validated filters across all authorized pages and check field permissions again at the source. Use `exportKey` when the displayed column and export keys differ. Test hidden, restricted and missing columns.

For a review too large to return in one plan, check support for `PagedImportDecisionProvider`. Bind cursors to the batch, analysis generation and collection. Invalidate stale choices when the source changes. Reading a page never accepts a decision. Keep the complete plan path for unsupported decision types.

### Apply limits at the correct layer

Published model defaults are 10,000 rows per export part and 100,000 per import. Earlier registrations can retain 1,000 rows. An explicit lower limit still applies. Check the actual Resource. A large-file pipeline has separate constraints for file bytes, rows, columns, cells, mapped JSON and execution time. A workbook writer benchmark establishes no upload entitlement.

For example, a 1.5 million row CSV with 20 columns contains 30 million cells. Check every applicable ceiling before accepting it. A mapped row may exceed the transport budget even when the source file fits. Never split a single invalid row into unrelated records to bypass validation.

### Process a bounded unit

Inside `validateRowSource()`, use the repeatable `ResourceImportRowSource`. Here `$batchSize` is a positive value chosen from measured row widths and deadlines. The callbacks represent App-owned validation and persistence, with no per-row host calls.

```php
foreach ($rows->chunks($batchSize) as $batch) {
    $lookups = $resolveAuthorizedBatch($batch);
    $validateAndRecordBatch($batch, $lookups);
}
```

Keep the original `__line`, global duplicate checks and exact disposition counts. Retain a bounded preview. Validate the final row even if the preview succeeded. Avoid a second pass when one pass suffices. A chunk controls memory within a call. It cannot extend that call's deadline.

For incremental validation, use `SeekableResourceImportRowSource::slice($offset, $limit)`. Its keys are zero-based positions. Keep spreadsheet line numbers separate. Commit each unit's output and cursor together. A pending `ImportPipelineStep` cannot authorize apply. Return the final batch state only after the whole stage completes. Recheck reviewed references during apply.

For checkpointed apply, bind each work ID to the original actor, Legal Entity and batch. A repeated ID returns the saved result without advancing another unit. Keep ordinary apply compatible with the supported runtime. Never treat a queue acknowledgement as business completion.

For paged result details, use `resultRowsPath` only when supported. Authorize every page against the batch owner and scope. For an interrupted apply, return confirmed outcomes in the applied phase. An uncertain row cannot be counted as either committed or unprocessed. Cancellation stops future work and leaves earlier commits intact.

### Verify the complete file and API path

- Test encoding, BOM, quoted newlines, duplicate headers, blank rows, leading zeros, long numeric identifiers, dates, time zones, exact decimals and NULL versus empty strings. Check expanded workbook size, unusually wide sheets and long cells. Treat formulas and external links as untrusted.
- Use the shared safe export conversion for spreadsheet-sensitive text. Preserve genuine negative values and identifier types. Reuse styles. Measure the file writer, temporary storage and download response as well as the row iterator.
- Count encoded UTF-8 bytes including delimiters, escaping, metadata and page information. Bound both row count and payload size. Avoid retaining the original file, base64 copy, parsed rows and final JSON at once.
- On overflow, preserve the contract's rejection or continuation semantics. Continue after the last returned record only when paging is supported. Avoid an infinite retry on one oversized row. Never report a truncated file as complete.
- Protect input, temporary files, error details and outputs. Handle short writes, storage exhaustion, cancellation, expiry and download authorization. Retain recovery evidence only for the required lifetime.

## Keep Agent and MCP results verifiable

Use the same business tool, actor, scope, permissions and confirmation policy across channels. For “last month's total and top ten”, aggregate the complete authorized month, then rank the results. Include the time window, units, population, freshness and any sampling or truncation. If the available source cannot support the answer, state what is missing.

Use supported analysis operations and project only necessary fields. Measure transfer, decoding, dataframe construction, joins, global sorting and temporary storage individually. Bound work submitted concurrently. Reject or narrow unsupported requests without bypassing access controls or opening direct connections to another owner's database.

## Verify behavior under load

Follow [Test an App](https://developers.nexia.to/docs/building-apps-test-an-app). Use synthetic data and identical dependency locks, resource limits, input distributions and concurrency for comparisons. Alternate baseline and candidate runs. Choose the tests that cover the actual change.

| Test | Evidence to collect |
|---|---|
| List enrichment | Empty, 1 and 25 rows, maximum page and a supported batch boundary. Measure SQL, provider calls and hidden browser requests. Calls should grow with required batches and contexts. |
| Scope and accuracy | Two organizations with similar records, authorized and denied actors, revoked grants, equal sort keys, effective dates and skewed children. Compare expected IDs, counts, totals and forbidden-field absence. |
| Growth | Seed 1k, 10k, 50k, 100k, 500k and 1M stored rows as relevant. Record actual rows examined, processed and returned separately. |
| Width and limits | Korean text, numbers, dates, long JSON, mixed widths, repeated and unique references. Test one below, exactly at and one above each applicable row and byte limit. Verify the next ordinary request. |
| Contention | Run ordinary reads alone, then alongside one and several bulk jobs. Compare same-tenant and other-tenant latency, connection waits, queue age, locks and temporary usage. |
| Recovery | Interrupt early, middle and final units, before and after commit. Repeat delivery, revoke access, exhaust temporary storage and cancel. Reconcile receipts and side effects. |
| Sustained load | Track peaks and post-load baselines over time for memory, open connections, files, queues and errors. Report the duration and number of completed cycles. |

**Reconciliation example.** After removing 10,000 entries from 100,000, a count of 90,000 alone cannot detect the wrong deletions. Compare expected remaining IDs, sums, duplicate keys, receipts and unchanged records in a second organization.

**Hold the change** for a permission leak, silent truncation, wrong totals, duplicate effects, unsafe replay, a new failure or a reproducible regression. Compare against the endpoint's existing objectives. Avoid a universal latency threshold. If the sample is too small for useful percentiles or production metrics are unavailable, record that limitation.

```text
Operation and resolved SDK versions / host capabilities
Authorized population / independent expected result
Stored, processed and returned rows / encoded bytes
Resource limits / concurrency / duration / sample count
Baseline and candidate throughput, p95, p99, peak memory and CPU
SQL and remote calls / locks / temporary storage / network bytes / errors
Impact on ordinary users / recovery / cross-tenant checks
Verified upper bound for this path / unknowns / follow-up owner
```
