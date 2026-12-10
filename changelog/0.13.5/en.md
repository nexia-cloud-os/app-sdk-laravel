---
status: published
version: 0.13.5
date: 2026-12-10
title: Personal document and approval declarations
description: Declare personal document layouts, batch signature review fields, and access-end approval evidence.
---

- `DocumentDataSourceDescriptor` accepts an optional `personalDocument` declaration for owner-scoped read permissions, previous permission names, field layouts, and equivalent permission renames.
- `SignatureDocumentDataFieldDescriptor` accepts optional `showInBatchReview` for fields displayed during batch signature review.
- `ApprovalFormBindingDescriptor` accepts optional `accessEndReservation` with the approved party/date fields and an App-owned scheduled work key.

Existing declarations remain compatible. Adopt the corresponding Core and runtime support before using the new declarations.

- [Electronic signature contracts](https://developers.nexia.to/docs/app-sdk-electronic-signature-contracts)
- [Approval contracts](https://developers.nexia.to/docs/app-sdk-approval-contracts)
