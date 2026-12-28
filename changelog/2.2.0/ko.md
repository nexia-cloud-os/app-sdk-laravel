---
status: published
version: 2.2.0
date: 2026-12-29
title: 제한된 후보 조회
description: 공급자가 허용한 업무에서 최대 50개의 알려진 ID를 확인합니다.
---

공급 앱은 `RestrictedResourceReferenceProvider`를 상속하고 `restrictedReads()`에 허용할 소비 업무를 선언할 수 있습니다. 소비 앱은 기존 `whereIn()`과 `page()`로 알려진 ID를 한 번에 최대 50개까지 확인합니다. 공급 앱과 런타임에 새 공급자 클래스가 포함된 Laravel SDK를 먼저 설치하세요. 2.1.2에는 이 클래스가 없습니다. 호환되는 Manager와 Core를 적용한 뒤 공급자를 등록하고 소비 앱을 활성화합니다. 기존 리소스는 변경할 필요가 없습니다. [리소스 참조](https://developers.nexia.to/docs/platform-extensions-resource-references)
