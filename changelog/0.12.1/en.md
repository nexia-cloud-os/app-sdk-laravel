---
status: published
version: 0.12.1
date: 2026-12-02
title: Approval completion in case summaries
description: Read the recorded completion timestamp in an approval case summary.
---

A compatible Core and App runtime can supply the ISO 8601 timestamp in `ApprovalCaseSummary::completedAt`. Older hosts may omit it, in which case the value is null.
