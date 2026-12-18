---
status: published
version: 0.14.1
date: 2026-12-18
title: Resource list search
description: Filter text by substring and combine search terms.
---

Laravel SDK 0.14.1 adds `ContainsText` for partial text filters. Call `->filters($listQuery, true)` on an authorized query for multiple keywords. Existing one-argument calls keep their behavior. Enable text fields after adopting a compatible Core.

[Resource contracts](https://developers.nexia.to/en/docs/app-sdk-resource-contracts) [SDK](https://github.com/nexia-cloud-os/app-sdk/blob/laravel-v0.14.1/packages/laravel/src/Resources/ResourceSearch.php)
