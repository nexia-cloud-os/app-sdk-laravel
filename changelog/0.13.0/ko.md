---
status: published
version: 0.13.0
date: 2026-12-06
title: 리소스 동작 위치 변경
description: 레코드 동작은 Resource 위치에 선언하세요.
---

Laravel SDK 0.13.0에서 `ActionPlacement::Inspector`를 제거했습니다. 레코드에 속한 동작은 `ActionPlacement::Resource`로 선언하고 등록된 상세 페이지에 연결하세요. SDK를 올리기 전에 선택한 PHP 런타임과 호스트의 호환성을 확인하세요.

[프런트엔드 호스트 계약](https://developers.nexia.to/docs/app-sdk-frontend-host-contracts#open-resource-details-beside-the-list)
