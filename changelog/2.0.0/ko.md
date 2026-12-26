---
status: published
version: 2.0.0
date: 2026-12-26
title: Directory 조회를 권한 범위 내 모델 조회로 전환
description: Eloquent 조회와 공통 문서 공급자를 사용하고 이전 Manifest 메서드를 제거하세요.
---

SDK 2.0에서는 구현이 없는 시험 계약 `ContributionTestHost`와 `AppManifest::tenantFilamentResources()`를 제거합니다. 앱의 Manifest에서 해당 메서드를 삭제하세요. 기여 테스트는 앱의 기여 클래스와 생성된 Manifest를 직접 검증합니다.

Laravel SDK 2.0에서 `IdentityQueries`와 Directory 인터페이스 15개와 `HostReferenceResolver`, `SiteEligibility`, 공통 문서 데이터의 이전 서명 타입 이름을 제거합니다. 항상 `null`을 반환한 `LegalEntity::hierarchyRevision()` 호출도 제거하세요. 허용된 데이터는 읽기 전용 모델로 조회하고 자격 판단은 호스트에 맡기세요. 문서 공급자는 `DocumentDataSourceProvider`를 구현합니다. [조회 전환표](https://developers.nexia.to/ko/docs/building-apps-sdk-query-migration)와 [문서 계약](https://developers.nexia.to/ko/docs/app-sdk-electronic-signature-contracts)을 확인하고 대응 호스트가 준비된 뒤 잠금을 변경하세요. [공개된 조회 인터페이스](https://github.com/nexia-cloud-os/app-sdk-laravel/blob/main/src/ResourceReference/Contracts/ResourceReferenceQueries.php)

2.0에서 Party 병합·표시명·활성 검색과 사업장 범위 조회는 관리형·로컬 DB 모두 현재 호출자 권한을 확인합니다. 운영조직 잠금은 해당 연결의 트랜잭션 밖에서 거부합니다. 법인과 운영조직의 공개 ID·표시명은 앱에서 승인한 대상만 사용합니다. 같은 이름의 로컬 테이블은 조회하지 않습니다.
