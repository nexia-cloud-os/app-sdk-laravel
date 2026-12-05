---
status: published
version: 0.12.5
date: 2026-12-05
title: 모델 기반 Signal 주제
description: 공개 리소스 모델과 참조, 발송 일정을 Signal에 선언합니다.
---

`SignalTopicContribution`으로 App이 소유한 공개 리소스에 주제를 등록하고 기존 읽기 정책을 적용하세요. 변경, 미처리, 리소스 날짜를 기준으로 발송 규칙을 설정할 수 있습니다. 상대 일정에서 `catch_up: false`를 지정하면 지나간 날짜를 다시 발송하지 않습니다. 모델 기반 주제와 기존 주제 모두 번역된 그룹으로 묶을 수 있습니다.

이 주제를 사용하는 App을 제출하기 전에 모델 기반 Signal을 지원하는 Core와 App Runtime을 적용하세요. [Contribution 계약](https://developers.nexia.to/ko/docs/app-sdk-contribution-contracts).
