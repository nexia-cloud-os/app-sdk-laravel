---
status: published
version: 0.15.0
date: 2026-12-20
title: Workforce references and publication
description: Resolve dated assignments and publish reviewed workforce changes.
---

Use `WorkforceAssignments::resolve` to group assignment lookups by date. When creating a tenant-wide worker, pass `null` for the legal entity in `FoundationRecords::create`. Implementations must accept the nullable parameter before adopting this version. Other records still require their owner.

An authorized scheduled publisher can use `WorkforcePublicationControl`, `WorkforcePublications` and `WorkforceHandover` with matching Core and runtime releases. Confirm each batch and directory release separately.

[Developer Docs](https://developers.nexia.to/docs/platform-extensions-resource-references)
