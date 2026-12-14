---
status: published
version: 0.13.8
date: 2026-12-14
title: Shared item publication and approval document values
description: Register shared items through an authorized App and show stored values in approval tables.
---

An installed App may map or register a shared item with `ItemPublications` when the tenant grants publication for the Legal Entity. Adopt the matching Core and runtime. Use `ResourceReferenceQueries` for direct reads and `ResourceReferenceSelections::resolve()` when validating an App field on save. [Resource References](https://developers.nexia.to/docs/platform-extensions-resource-references)

An approval document table column may declare `display_key` for a stored display value. Adopt the matching Core renderer. [Approval document schema](https://developers.nexia.to/docs/app-sdk-approval-contracts#approvaldocumentschema)
