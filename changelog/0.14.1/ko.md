---
status: published
version: 0.14.1
date: 2026-12-18
title: 리소스 목록 검색
description: 부분 문자열 필터와 복수 검색어를 지원합니다.
---

Laravel SDK 0.14.1에서 부분 문자열 필터를 `ContainsText`로 선언할 수 있습니다. 여러 검색어를 조합하려면 권한 범위를 적용한 쿼리에 `->filters($listQuery, true)`를 호출하세요. 기존 단일 인수 호출은 그대로 동작합니다. 텍스트 필터는 호환되는 Core를 적용한 뒤 사용하세요.

[Resource 계약](https://developers.nexia.to/ko/docs/app-sdk-resource-contracts) [SDK](https://github.com/nexia-cloud-os/app-sdk/blob/laravel-v0.14.1/packages/laravel/src/Resources/ResourceSearch.php)
