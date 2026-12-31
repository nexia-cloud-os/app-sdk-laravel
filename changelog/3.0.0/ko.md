---
status: published
version: 3.0.0
date: 2026-12-31
title: 법인 접근 종료 예약 정정
description: 직접 구현한 어댑터는 업그레이드 전에 두 메서드를 추가하세요.
---

`ScheduledPersonAccessEnds::reverse`로 예약을 정정하고 재시도가 끝난 최종 실패만 `reportFailure`로 보고합니다. 직접 구현한 어댑터에 두 메서드를 추가한 뒤 3.0.0을 설치하세요. 기존 메서드만 호출하는 앱은 2.x 버전 범위를 유지할 수 있습니다. 두 콜백을 모두 지원하는 호스트와 런타임에서 새 메서드를 사용하세요. [SDK 계약](https://developers.nexia.to/ko/docs/app-sdk-sdk-contracts) · [연동 가이드](https://github.com/nexia-cloud-os/app-sdk-laravel/blob/v3.0.0/docs/scheduled-company-access.md)
