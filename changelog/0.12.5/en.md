---
status: published
version: 0.12.5
date: 2026-12-05
title: Model-backed Signal topics
description: Declare public Resource models, related Resources, and delivery schedules for Signal.
---

Use `SignalTopicContribution` to register a Signal topic on an owned public Resource and its existing read policy. Specify delivery rules for changes, pending records, or dates. Relative rules can set `catch_up: false` to skip earlier calendar days. Localized groups can organize model-backed and legacy topics.

Adopt Core and App Runtime versions that support model-backed Signal before submitting an App that declares these topics. [Contribution contracts](https://developers.nexia.to/docs/app-sdk-contribution-contracts).
