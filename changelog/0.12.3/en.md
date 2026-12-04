---
status: published
version: 0.12.3
date: 2026-12-04
title: Preserve approval document formatting
description: Retain additional formatting in sanitized approval documents.
---

Approval document sanitization preserves code blocks, dividers, and the starting number of ordered lists. The sanitizer now accepts long UTF-8 input up to the existing approval form limit. [Approval contracts](https://developers.nexia.to/docs/app-sdk-approval-contracts) · [DocumentBody source](https://github.com/nexia-cloud-os/app-sdk-laravel/blob/v0.12.3/src/Approval/Domain/Form/DocumentBody.php)
