---
status: published
version: 0.13.7
date: 2026-12-12
title: 전자결재 업무 계약
description: 업무 앱 결재선에서 부서 구분과 후결을 지원합니다.
---

결재선 단계에 `section`과 `can_advance`를 전달할 수 있습니다. 구분을 생략한 단계는 기안 부서에 속하며 유관 부서 단계보다 앞에 와야 합니다. 구분을 명시한 단계에서는 모든 참여자의 구분과 역할 유형이 같아야 합니다. 결재선을 변환할 때 두 필드를 보존하고 대응 Core와 PHP SDK를 적용하세요. [결재 계약](https://developers.nexia.to/ko/docs/app-sdk-approval-contracts)

## 취소 신청과 원본 결재 연결

후보는 현재 사용자가 기안해 최종 승인된 원본입니다. 이미 진행 중이거나 승인된 취소 신청이 있는 원본은 제외됩니다. 선택한 원본의 공개 ID를 `BoundApprovalSubmission` 또는 `CurrentBoundApprovalSubmission`의 `cancellationSourcePublicId`로 전달합니다. Core는 상신 시 같은 법인·기안자·소유 앱인지와 원본의 취소 가능 여부를 다시 확인합니다. 취소 신청을 연결하려면 대응 Core와 PHP SDK를 함께 적용하세요. 기존 상신은 원본 ID를 생략할 수 있습니다.
