---
status: published
version: 0.15.2
date: 2026-12-25
title: External database writer status
description: Distinguish account issuance from pending IP configuration.
---

Use the optional `writer_status` field on actor-authorized `network()` reads to distinguish account issuance from IP setup. During issuance, `writer_idle_seconds` reports time since the last update. Older Core versions may omit both fields. Keep using `status()` for connection readiness. [External database writers](https://developers.nexia.to/docs/building-apps-external-database-writers)
