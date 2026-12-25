---
status: published
version: 1.0.0
date: 2026-12-25
title: 참조 조회와 공용 문서 계약 전환
description: Laravel SDK 1.0 도입 전에 참조 조회와 이벤트 발행, 파일 가져오기 코드를 전환하세요.
---

**SDK 지원 변경 예정** — 업그레이드 전에 Core와 앱 런타임의 1.0 지원 여부를 확인하세요. 곧 Laravel SDK와 React SDK 모두 1.0 이상만 지원합니다. 0.x 지원 종료일과 전환 일정은 별도로 공지합니다. [SDK 사용 시작하기](https://developers.nexia.to/ko/docs/app-sdk-overview)

## 리소스 참조 조회 전환

`IdentityQueries`는 0.11.3부터 사용 중단 대상입니다. 기존 혼합 배치는 1.0에서도 항목 순서와 개별 권한·오류를 유지합니다. 새 조회에는 `Party`·`User` 모델과 `PersonProfileDirectory`를 사용하세요.

리소스 참조 조회 9종을 `ResourceReferenceQueries::query()`와 `queryBatch()`로 통합했습니다. `options()` 대신 선택자 메서드를 사용하세요. 공급자가 문맥 필터와 정렬을 직접 처리하는 경우에만 `allowLegacyContextFilters()`를 `useProviderFilters()`로 바꾸세요. 필드 조건과 정렬은 계속 스키마로 검증합니다.

조건은 새 조회를 반환합니다. `page()` 또는 `limit()`만으로 빈 검색어를 조회할 수 있습니다. 필드 조건이나 정렬이 있으면 `limit()`은 1~100건의 첫 페이지를 반환합니다. 기간 조회의 기본 페이지 크기는 500건입니다. ID 외의 필드에는 정수와 불리언을 사용할 수 있습니다. 불리언은 `"1"`과 `"0"`으로 전달합니다. 본인 검색의 단독·일괄 권한 판정과 불리언 비교에는 대응하는 Core와 앱 런타임이 필요합니다.

일반 검색의 `limit()`은 1~100건입니다. 범위를 벗어나면 전송 전에 `INVALID_ARGUMENT`를 반환합니다. 일반 검색의 중복 ID와 요청 건수 초과는 `QUERY_FAILED`로 처리합니다. 구형 계약 검사기에 참조 조회 메서드 9종의 호출 검사를 추가했습니다.

## 공용 문서 계약

공용 문서는 `DocumentDataSourceProvider`와 `DocumentDataQuery`를 사용하세요. 기존 전자서명 이름도 지원합니다. 공용 타입 10개의 PHP 리플렉션 이름이 DocumentData 기준으로 바뀝니다. 보호값이 있는 결과 객체의 저장 이름은 유지합니다.

## 기존 저장 객체 복원

구형 SDK에서 저장한 문서 소스에 개인 문서 설정이 없으면 복원 후에도 설정하지 않은 상태로 유지합니다. 결재, 예약 작업, 알림, 가져오기 등에서 나중에 추가한 속성은 저장된 값이 없을 때만 기본값을 적용합니다. 이전 SDK와 문서 정보를 교환하려면 표준 전송 형식을 사용하세요.

## 1.0 필수 변경

조회와 인력 배정 조회에는 `ResourceReferenceQueries`를 사용하세요. 공급자 계약과 선택 검증은 유지합니다. 페이지는 앱 매니페스트에 선언하고 빈 번역 표식은 제거하세요. 프로세스에 포함한 결정 추천은 `DecisionResultTemplateDescriptor`로 전환하세요. 0.11.11의 결재 액션 힌트를 사용했다면 권한이 확인된 작업이나 편집기를 검증한 후 힌트를 제거하세요. 새 이벤트는 `EventDraft`와 `EventPublisher`로 발행하고 수신·재처리에는 `EventEnvelope`를 유지하세요.

파일 가져오기는 `AuthorizedImportFileStore::receiveLocal()` 대신 검사에 통과한 업로드의 식별자로 `claim()`을 호출하세요. 같은 리소스·사용자·법인 범위에서 파일 ID로 `find()` 또는 `withLocalCopy()`를 사용하고 임시 경로는 저장하지 마세요.

`findActiveLegalEntity()`, `findActiveLegalEntityByKey()`, `legalEntityKeyByPublicId($id, true)`는 법인의 활성 상태와 조직 Party 연결을 모두 확인합니다. 기본 키 조회에는 이 조건을 적용하지 않습니다.
