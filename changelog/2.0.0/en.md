---
status: published
version: 2.0.0
date: 2026-12-26
title: Replace Directory contracts with authorized model reads
description: Move directory reads to Eloquent, update document providers and remove obsolete manifest hooks.
---

SDK 2.0 removes the unimplemented test interface `ContributionTestHost` and `AppManifest::tenantFilamentResources()`. Delete that override from your manifest. Test the App’s contribution classes and generated manifest directly.

Laravel SDK 2.0 removes `IdentityQueries`, all 15 Directory interfaces, `HostReferenceResolver`, `SiteEligibility` and the former signature names for shared document data. Remove the unused `LegalEntity::hierarchyRevision()` lookup, which always returned `null`. Use read-only directory models for authorized reads and the model methods and authorized business services for protected decisions. Migrate providers to `DocumentDataSourceProvider`. Check [query replacements](https://developers.nexia.to/docs/building-apps-sdk-query-migration) and [document contracts](https://developers.nexia.to/docs/app-sdk-electronic-signature-contracts) before changing the SDK lock. A compatible host is required. [Published query interface](https://github.com/nexia-cloud-os/app-sdk-laravel/blob/main/src/ResourceReference/Contracts/ResourceReferenceQueries.php)

SDK 2 checks the current actor for canonical Party reads, label filters and ordering, active Party searches and Site eligibility on both managed and local databases. Operating unit locks require a transaction on the owning connection. Organization projections now use only approved Legal Entity and Operating Unit targets for IDs and labels, even when the App has local tables with matching names.
