---
status: published
version: 0.12.2
date: 2026-12-03
title: Business document issuance
description: Declare App document types and request issuance through Core.
---

## Business document issuance details

Apps can declare a business document type, reference the exact version of their document data source and request issuance through the matching Core and runtime. Pass a stable idempotency key, the authenticated actor, the legal entity and the record reference. Core records the purpose, optional details and recipient in the history and PDF. Use `BusinessDocumentHost::status()` to retrieve the receipt. [Developer guide](https://developers.nexia.to/docs/app-sdk-electronic-signature-contracts) · [PHP SDK source](https://github.com/nexia-cloud-os/app-sdk-laravel/tree/main/src)
