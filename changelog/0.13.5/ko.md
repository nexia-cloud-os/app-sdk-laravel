---
status: published
version: 0.13.5
date: 2026-12-10
title: 개인문서 및 결재 선언
description: 개인문서 양식, 일괄 서명 검토 필드 및 접근 종료 결재 증거를 선언합니다.
---

- `DocumentDataSourceDescriptor`의 선택 인자 `personalDocument`에서 앱 소유 조회 권한, 이전 권한 이름, 필드 배치 및 동등한 권한 이름 변경을 선언할 수 있습니다.
- `SignatureDocumentDataFieldDescriptor`의 선택 인자 `showInBatchReview`로 일괄 서명 검토에서 표시할 필드를 선언할 수 있습니다.
- `ApprovalFormBindingDescriptor`의 선택 인자 `accessEndReservation`에 승인 문서의 당사자·날짜 필드와 앱 소유 예약 작업 키를 선언할 수 있습니다.

기존 선언과 호환됩니다. 새 선언은 대응 Core 및 런타임을 채택한 뒤 사용하세요.

- [전자서명 계약](https://developers.nexia.to/docs/app-sdk-electronic-signature-contracts)
- [결재 계약](https://developers.nexia.to/docs/app-sdk-approval-contracts)
