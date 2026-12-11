---
status: published
version: 0.13.7
date: 2026-12-12
title: Approval workflow contracts
description: Support approval sections and early advancement in app approval lines.
---

Approval steps accept `section` and `can_advance`. Steps without a section belong to the drafting department and must precede related department steps. When a stage declares a section, all its participants must belong to the same section and have the same step type. Preserve both fields when mapping approval lines and adopt the matching Core host and PHP SDK. [Approval contracts](https://developers.nexia.to/docs/app-sdk-approval-contracts)

## Linking a cancellation to an approved case

Candidates are final-approved originals submitted by the current user. An outstanding or approved cancellation excludes its original. Pass the selected public ID as `cancellationSourcePublicId` on `BoundApprovalSubmission` or `CurrentBoundApprovalSubmission`. At submission Core checks the legal entity, drafter, owning app and current eligibility again. Adopt the matching Core and PHP SDK together to use cancellation links. Existing submissions can omit the source ID.
