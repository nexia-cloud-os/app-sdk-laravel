---
status: published
version: 2.1.2
date: 2026-12-28
title: Resource Reference query validation
description: Check filters, ordering and page totals before consuming results.
---

Use up to 20 filter fields per query. Pass a bare field name to `orderBy('label', 'desc')`. A leading minus in the field name now fails validation. The context form `sort: '-label'` is unchanged. Compatible hosts can batch schema-checked pages selected through context filters or an implicit first page. In a mixed batch, ID queries without filters or sorting no longer require a schema because another query uses filters.

Effective-range page batches now separate actors and purposes. A single actor can still query multiple legal entities together. Individual replies retain their results and errors. A transport failure can still fail the whole batch.

A Resource Reference page now rejects rows beyond its reported total. For example, page 2 can contain at most one row when the total is 501 and the page size is 500. Use the same filters and scope for the count and the page. Short and empty pages remain valid.
