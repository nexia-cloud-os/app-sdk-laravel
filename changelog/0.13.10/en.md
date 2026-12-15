---
status: published
version: 0.13.10
date: 2026-12-15
title: Approval recall availability
description: Read approval recall availability for the current user from an App.
---

## Approval recall availability

Approval query results from `paginate()`, `first()`, and `find()` include `can_recall` for the requesting user. Imported records return `false`. Treat a missing field on older hosts as unavailable. Core checks eligibility again when the user recalls a document. [Approval SDK guide](https://developers.nexia.to/docs/app-sdk-approval-contracts)
