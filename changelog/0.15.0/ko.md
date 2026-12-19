---
status: published
version: 0.15.0
date: 2026-12-20
title: 인력 참조와 원천 발행
description: 기준일별 배치를 조회하고 검토한 인력 변경분을 전송합니다.
---

`WorkforceAssignments::resolve`로 기준일별 배치를 일괄 조회합니다. 테넌트 공통 인력 생성 시 `FoundationRecords::create`의 법인 인수에 `null`을 전달합니다. 이 버전 적용 전에 구현체가 null을 허용하도록 변경하세요. 다른 기록은 소유자가 필요합니다.

승인된 예약 작업에서 호환되는 Core와 런타임을 통해 `WorkforcePublicationControl`, `WorkforcePublications`, `WorkforceHandover`를 사용할 수 있습니다. 배치 수신과 법인별 명부 공개를 따로 확인하세요.

[Developer Docs](https://developers.nexia.to/ko/docs/platform-extensions-resource-references)
