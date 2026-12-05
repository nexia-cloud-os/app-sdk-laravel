---
status: published
version: 0.12.6
date: 2026-12-05
title: Personal calendar sources
description: Declare an App Resource as a source for the host personal calendar.
---

Declare a resource’s existing personal calendar source with `CalendarSourceDescriptor` so users can select it in a compatible Core host’s personal calendar. App-only subscriptions keep the six-field event response. See the [calendar source contract](https://developers.nexia.to/docs/platform-extensions-resource-projections).

Adopt a Core host that supports personal calendar sources before making the source available. The App’s Resource read permission continues to apply. [SDK platform descriptors](https://github.com/nexia-cloud-os/app-sdk-laravel/tree/main/src/AppDescriptors).
