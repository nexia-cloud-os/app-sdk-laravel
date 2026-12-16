---
status: published
version: 0.14.0
date: 2026-12-17
title: Shared record writes only
description: Move item publication to FoundationRecords before upgrading.
---

This breaking release removes `ItemPublications`. On 0.13.12, switch to `FoundationRecords::map` or `register`. Pass `core.foundation_item` after the actor, keep the external ID and group registration fields in an array. Upgrade after the target runtime accepts 0.14.0. Existing signed writes still require the same grants.

[Resource references](https://developers.nexia.to/en/docs/platform-extensions-resource-references)
