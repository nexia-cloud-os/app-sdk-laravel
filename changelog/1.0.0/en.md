---
status: published
version: 1.0.0
date: 2026-12-25
title: Reference queries and shared document contracts
description: Migrate reference reads, event publishing and file imports before adopting Laravel SDK 1.0.
---

**Upcoming SDK support change** — Confirm that your Core host and App runtime support 1.0 before upgrading. Nexia will soon support only Laravel and React SDK versions 1.0 and later. We will announce the migration schedule and the end date for 0.x support separately. [Start using the SDK](https://developers.nexia.to/docs/app-sdk-overview)

## Resource reference query migration

`IdentityQueries` has been deprecated since 0.11.3. Existing mixed batches in 1.0 retain item order, individual authorization and errors. Use the `Party` and `User` models and `PersonProfileDirectory` for new reads.

Use `ResourceReferenceQueries::query()` and `queryBatch()` for all nine reference reads. Replace `options()` with typed selectors. Replace `allowLegacyContextFilters()` with `useProviderFilters()` only when the provider handles context filters and sort. Fluent field filters and ordering still require schema validation.

Each selector returns a new query. Use `page()` or `limit()` alone for an empty search term. With field filters or sorting, `limit()` returns the first page of 1 to 100 items. Range pages default to 500 items. Non-ID fields accept integers and booleans, with booleans sent as `"1"` or `"0"`. Use a matching Core and App runtime for consistent self-service checks across single and batch searches and for boolean comparisons.

Ordinary searches accept limits from 1 to 100. Invalid bounds return `INVALID_ARGUMENT` before dispatch. Duplicate IDs or excess rows in an ordinary search return `QUERY_FAILED`. The retired symbol checker now detects calls to the nine retired reference reads.

## Shared document contracts

Use `DocumentDataSourceProvider` and `DocumentDataQuery` for shared documents. Signature names still work. Ten shared types now report their DocumentData names in PHP reflection. Protected results retain their existing storage identity.

## Restoring stored objects

Document sources saved before personal document settings were available remain unconfigured. Newer properties on approvals, scheduled work, notifications and imports receive their defaults only when absent. Use the documented wire format to exchange document metadata with older SDKs.

## Required changes for 1.0

Use `ResourceReferenceQueries` for reads and workforce assignments. Keep provider contracts and selection validation in place. Move page declarations to the App manifest and remove obsolete translation markers. Replace inline process decision hints with `DecisionResultTemplateDescriptor`. Apps using the 0.11.11 approval action hint must verify the authorized operation or editor before removing the hint. Publish new events with `EventDraft` and `EventPublisher`. Continue to receive and replay `EventEnvelope`.

Replace `AuthorizedImportFileStore::receiveLocal()` with `claim()` using a clean upload intent. Pass the file ID to `find()` or `withLocalCopy()` and keep the same resource, actor and Legal Entity. Never persist a temporary path.

For active Legal Entity reads, check both active status and the organization Party. This applies to `findActiveLegalEntity()`, `findActiveLegalEntityByKey()` and `legalEntityKeyByPublicId($id, true)`. The default key lookup remains unfiltered.
