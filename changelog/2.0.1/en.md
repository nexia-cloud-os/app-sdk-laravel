---
status: published
version: 2.0.1
date: 2026-12-26
title: Directory and reference fixtures for standalone App tests
description: Set up directory records and provider replies in tests and combine compatible searches within one scope.
---

- Use `Nexia\Testing\DirectoryFixture` for standalone Laravel tests with in-memory SQLite or temporary PostgreSQL tables. It cannot replace an installed host.
- Supply provider replies with `Nexia\Testing\ReferenceQueryFixture` to exercise SDK `query()` and `queryBatch()` in tests.
- Supported transports now combine a plain search and a provider-filtered search in the same scope. Each request keeps its filters and error status.
