---
status: published
version: 0.11.11
date: 2026-12-02
title: Optional approval submission action
description: Declare the owning App action to use when filing a business form.
---

- Approval bindings can declare their owning App submission action with `agentSubmissionActionKey`. Adopt the matching Core and runtime decoder before publishing this field. Existing bindings keep their wire identities.
