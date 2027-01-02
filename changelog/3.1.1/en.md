---
status: published
version: 3.1.1
date: 2027-01-02
title: Large import file handling
description: Temporary row storage detects incomplete writes and reads.
---

- Rows are written in batches. Write failures and changes in file length are detected. Existing import contracts remain compatible.
