---
status: published
version: 0.14.0
date: 2026-12-17
title: 기준정보 쓰기 계약 통합
description: 업데이트 전에 품목 발행 코드를 FoundationRecords로 전환하세요.
---

이번 버전에서 `ItemPublications`가 제거됩니다. 0.13.12에서 먼저 `FoundationRecords`의 `map` 또는 `register`로 전환하세요. 사용자 다음에 `core.foundation_item`을 전달하고 외부 ID를 유지하세요. 등록 필드는 배열로 묶습니다. 대상 런타임이 0.14.0을 지원할 때 업데이트하세요. 기존 서명과 권한 요건은 유지됩니다.

[리소스 참조](https://developers.nexia.to/ko/docs/platform-extensions-resource-references)
