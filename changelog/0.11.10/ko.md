---
status: published
version: 0.11.10
date: 2026-12-01
title: 여러 법인의 기간별 페이지 일괄 조회
description: 기존 일괄 조회 API로 여러 법인의 기간별 페이지를 조회할 수 있습니다.
---

- 여러 법인의 기간별 페이지를 함께 읽을 때 한 요청의 실패가 같은 묶음에 영향을 줘도 된다면 기존 `queryBatch($queries)->allowSharedFailure()->get()`을 사용하세요. 이 최적화를 지원하는 호스트와 런타임은 법인별 권한을 확인하면서 전송을 묶습니다. [리소스 참조](https://developers.nexia.to/docs/platform-extensions-resource-references).
