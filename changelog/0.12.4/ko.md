---
status: published
version: 0.12.4
date: 2026-12-04
title: Signal 주제 선언
description: 기존 읽기 도구에서 일일 브리핑 주제를 선언할 수 있습니다.
---

- 기존 읽기 전용 Agent 기여에 `SignalTopic`을 추가해 App의 일일 브리핑 주제를 등록할 수 있습니다. 번역 키를 제공하고 최근 항목과 기록 ID를 각각 조회할 때 구독자의 권한을 적용하는 GET 처리기를 구현합니다. 이 선언을 포함한 App을 게시하기 전에 대응 Core를 적용합니다.
