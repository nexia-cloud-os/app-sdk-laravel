---
status: published
version: 2.0.1
date: 2026-12-26
title: 독립 앱 시험용 기준정보와 참조 조회 도구
description: 테스트에서 기준정보와 공급자 응답을 준비하고 같은 범위의 검색을 일괄 처리할 수 있습니다.
---

- 독립 Laravel 시험에서 `Nexia\Testing\DirectoryFixture`로 SQLite 메모리 DB 또는 PostgreSQL 임시 테이블에 기준정보를 준비할 수 있습니다. 설치된 호스트는 교체할 수 없습니다.
- `Nexia\Testing\ReferenceQueryFixture`로 공급자 응답을 지정하고 SDK의 `query()`와 `queryBatch()`를 시험할 수 있습니다.
- 같은 권한 범위에서 일반 검색과 공급자가 필터를 처리하는 검색을 함께 요청하면 지원하는 전송 계층에서 한 번에 조회합니다. 항목별 필터와 오류는 독립적으로 유지합니다.
