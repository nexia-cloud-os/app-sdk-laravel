---
status: published
version: 0.13.6
date: 2026-12-10
title: 대시보드 위젯의 필수 조회 권한
description: 선택 법인 위젯에서 선언한 조회 권한을 모두 요구합니다.
---

법인 대시보드 위젯은 `requiresAllAdditionalReadPermissions: true`로 추가 조회 권한을 모두 요구할 수 있습니다. 옵션을 사용하기 전에 Core 0.20.3과 대응 카탈로그 내보내기를 적용하세요. 기존 선언의 동작은 그대로입니다.

[대시보드 위젯 안내](https://developers.nexia.to/ko/docs/platform-extensions-add-dashboard-widget) · [SDK 소스](https://github.com/nexia-cloud-os/app-sdk-laravel/tree/v0.13.6/src/Dashboard)
