---
status: published
version: 0.12.3
date: 2026-12-04
title: 결재 본문 서식 유지
description: 결재 본문의 HTML을 정제할 때 더 많은 서식을 유지합니다.
---

결재 본문의 HTML을 정제할 때 코드 블록, 구분선, 번호 목록의 시작 번호를 유지합니다. 결재 양식의 기존 입력 한도에 해당하는 긴 UTF-8 본문도 잘리지 않습니다. [결재 계약](https://developers.nexia.to/ko/docs/app-sdk-approval-contracts) · [DocumentBody 소스](https://github.com/nexia-cloud-os/app-sdk-laravel/blob/v0.12.3/src/Approval/Domain/Form/DocumentBody.php)
