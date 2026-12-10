---
status: published
version: 0.13.6
date: 2026-12-10
title: Required read permissions for dashboard widgets
description: Require all declared read permissions for a selected-legal-entity widget.
---

A legal-entity dashboard widget can require every additional read permission by setting `requiresAllAdditionalReadPermissions: true`. Use Core 0.20.3 and its matching catalog exporter before enabling the option. Existing declarations retain their current behavior.

[Dashboard widget guide](https://developers.nexia.to/docs/platform-extensions-add-dashboard-widget) · [SDK source](https://github.com/nexia-cloud-os/app-sdk-laravel/tree/v0.13.6/src/Dashboard)
