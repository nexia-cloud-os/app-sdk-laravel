---
status: published
version: 0.12.6
date: 2026-12-05
title: 개인 캘린더 소스
description: 앱 리소스를 호스트 개인 캘린더의 소스로 선언할 수 있습니다.
---

`CalendarSourceDescriptor`로 리소스의 기존 개인 일정 소스를 선언하면 사용자가 호환 Core의 개인 통합 캘린더에서 선택할 수 있습니다. 앱별 구독은 기존 여섯 개 이벤트 필드를 사용합니다. [일정 소스 계약](https://developers.nexia.to/ko/docs/platform-extensions-resource-projections)을 참고하세요.

소스를 제공하기 전에 개인 캘린더 소스를 지원하는 Core를 적용하세요. 앱 리소스의 기존 읽기 권한이 계속 적용됩니다. [SDK 플랫폼 디스크립터](https://github.com/nexia-cloud-os/app-sdk-laravel/tree/main/src/AppDescriptors).
