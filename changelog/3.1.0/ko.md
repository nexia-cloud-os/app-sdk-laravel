---
status: published
version: 3.1.0
date: 2027-01-02
title: 공용 디렉터리 저장
description: 현재 사용자의 권한으로 개인·조직 기본정보와 공용 기준정보를 조회하고 저장합니다.
---

- 일반 앱도 `Party::withDetails()`로 기본정보를 조회하고 `create()`, `update()`, `save()`로 저장할 수 있습니다. 거래처와 함께 저장할 때는 기존 `FoundationRecords`를 사용합니다. 호환되는 SDK, Core와 앱 런타임이 필요합니다. 디렉터리 모델에서 `insertUsing()`과 `updateOrInsert()`도 지원합니다. 해당 권한이 있는 앱 사용자는 개인·조직을 보관하고 복원할 수 있습니다. [리소스 참조](https://developers.nexia.to/docs/platform-extensions-resource-references) [SDK](https://github.com/nexia-cloud-os/app-sdk-laravel#counterparty-identity)

- 일반 앱에서 기존 사용자 권한으로 법인·운영 조직·사업장과 공용 기준정보를 조회하고 저장할 수 있습니다. 계정 생성·비활성화·재활성화는 기존 계정 정책을 따릅니다. 일반 앱도 기존 `FoundationRecords`로 재무·품목과 허용된 인력 작업을 저장할 수 있습니다. [SDK](https://developers.nexia.to/docs/building-apps-sdk-query-migration)
