---
status: published
version: 0.13.10
date: 2026-12-15
title: 전자결재 회수 가능 여부
description: 앱에서 현재 사용자의 전자결재 회수 가능 여부를 조회합니다.
---

## 결재 회수 가능 여부

결재 조회의 `paginate()`, `first()`, `find()` 결과에 현재 사용자의 회수 가능 여부 `can_recall`이 포함됩니다. 이관 문서는 `false`를 반환합니다. 이전 호스트에서 필드가 없으면 회수 동작을 숨기세요. 실제 회수 시 Core가 권한과 문서 상태를 다시 확인합니다. [결재 SDK 안내](https://developers.nexia.to/ko/docs/app-sdk-approval-contracts)
