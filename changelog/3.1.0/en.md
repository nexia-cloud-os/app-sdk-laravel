---
status: published
version: 3.1.0
date: 2027-01-02
title: Shared directory writes
description: Read and edit profiles, organization data and shared catalogs with the current actor’s permissions.
---

- Apps can read shared profiles with `Party::withDetails()`, save with `create()`, `update()` or `save()`, and use `FoundationRecords` for counterparty writes. Use matching SDK, Core and runtime versions. Directory models also support `insertUsing()` and `updateOrInsert()`. Apps can archive and restore Parties with the corresponding permissions. [Resource References](https://developers.nexia.to/docs/platform-extensions-resource-references) [SDK](https://github.com/nexia-cloud-os/app-sdk-laravel#counterparty-identity)

- Apps can read and save Legal Entities, Operating Units, Sites and shared catalogs with the actor’s permissions. Account creation, deactivation and reactivation retain the existing account rules. Ordinary Apps can use `FoundationRecords` for finance, item and authorized workforce writes. [SDK](https://developers.nexia.to/docs/building-apps-sdk-query-migration)
