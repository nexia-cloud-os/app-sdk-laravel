---
status: published
version: 2.2.0
date: 2026-12-29
title: Restricted candidate pages
description: Check up to 50 known IDs under a provider-approved purpose.
---

Providers can extend `RestrictedResourceReferenceProvider` and declare permitted consumer purposes in `restrictedReads()`. Consumers use existing `whereIn()` and `page()` methods to check up to 50 known IDs per request. Install the Laravel SDK containing the new provider class in the provider App and runtime first (2.1.2 lacks it). Enable matching Manager and Core support before registering the provider, then enable the consumer. Existing resources require no changes. [Resource references](https://developers.nexia.to/docs/platform-extensions-resource-references)
