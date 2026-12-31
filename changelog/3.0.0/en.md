---
status: published
version: 3.0.0
date: 2026-12-31
title: Correct scheduled access removal
description: Custom adapters must implement two new methods before upgrading.
---

Use `ScheduledPersonAccessEnds::reverse` to correct a reservation and `reportFailure` to report a terminal failure after retries end. Update custom implementations before installing 3.0.0. Apps that only call the previous methods can keep their 2.x constraints. Use the new methods only on hosts and runtimes that support both callbacks. [SDK contracts](https://developers.nexia.to/docs/app-sdk-sdk-contracts) · [Integration guide](https://github.com/nexia-cloud-os/app-sdk-laravel/blob/v3.0.0/docs/scheduled-company-access.md)
