---
status: published
version: 0.11.10
date: 2026-12-01
title: Batched date-range pages
description: Read dated pages for multiple legal entities using the existing query batch API.
---

- When a shared failure is acceptable, Apps can use the existing `queryBatch($queries)->allowSharedFailure()->get()` to fetch dated pages for multiple legal entities. Matching host and runtime versions can combine the exchanges while checking each entity independently. [Resource References](https://developers.nexia.to/docs/platform-extensions-resource-references).
