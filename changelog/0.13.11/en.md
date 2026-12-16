---
status: published
version: 0.13.11
date: 2026-12-16
title: Report reference bindings
description: Connect stored references to reports without exposing their identifiers.
---

## Report reference bindings

For a reference with multiple targets, declare `composition.relationship_binding` on both the stored ID and its target discriminator. Keep both fields non-selectable. Set `target_resource_key_field` to the discriminator and list the allowed targets in `accepted_resource_keys`. Existing selections need no migration.

A multi-entity provider can declare a parent in the same app with `public static function compositionParentResource(): string`. Apply both the child and parent read scopes before aggregation. Upgrade Core and the runtime before using either feature.

## Declared settings

With the matching Core update, ordinary app requests can read settings declared via `SettingsContribution` without adding `settings.read`. Existing declarations remain valid. Keep the required callbacks for background jobs.
