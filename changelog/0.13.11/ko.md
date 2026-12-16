---
status: published
version: 0.13.11
date: 2026-12-16
title: 리포트 참조 연결
description: 식별자를 화면에 표시하지 않고 저장된 참조를 리포트에 연결할 수 있습니다.
---

## 리포트 참조 연결

참조 대상이 여러 개라면 저장된 ID와 대상 구분 필드 양쪽에 `composition.relationship_binding`을 선언하고 두 필드 모두 선택할 수 없도록 설정하세요. `target_resource_key_field`에는 구분 필드명을, `accepted_resource_keys`에는 허용할 대상 목록을 지정합니다. 기존 선택값은 이관할 필요가 없습니다.

여러 법인을 조회하는 Provider는 `public static function compositionParentResource(): string`으로 같은 앱의 상위 문서를 지정할 수 있습니다. 집계 전에 상세와 상위 문서의 조회 범위를 모두 적용하세요. 두 기능 모두 사용 전에 Core와 런타임을 갱신해야 합니다.

## 앱 설정 읽기

호환되는 Core에서는 일반 앱 요청이 `SettingsContribution`으로 선언한 설정을 읽을 때 `settings.read`를 추가할 필요가 없습니다. 기존 선언은 계속 유효합니다. 백그라운드 작업에 필요한 콜백 선언은 유지하세요.
