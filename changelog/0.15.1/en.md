---
status: published
version: 0.15.1
date: 2026-12-23
title: Import limits
description: Set row and upload limits for import pipelines.
---

Model transfers default to 100,000 import rows. Set `rowLimits` explicitly before regenerating a catalog to retain the previous limit. Pipelines may declare `maxRows` and `maxUploadBytes`. Omitted fields stay off the wire. Upgrade the Laravel SDK in Core and the runtime before publishing these fields.

[Import and export Resource data](https://developers.nexia.to/docs/building-apps-import-and-export)
