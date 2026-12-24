---
status: published
version: 0.15.2
date: 2026-12-25
title: 외부 DB 계정 발급 상태
description: 외부 DB 계정 발급 대기와 IP 설정 대기를 구분할 수 있습니다.
---

사용자 권한으로 호출한 `network()`의 선택 필드 `writer_status`로 계정 발급 대기와 허용 IP 설정 대기를 구분할 수 있습니다. 발급 중에는 `writer_idle_seconds`로 마지막 변경 이후 경과 시간을 확인하세요. 이전 Core에서는 두 필드가 없을 수 있습니다. 접속 가능 여부는 계속 `status()`로 확인하세요. [외부 DB 쓰기 계정](https://developers.nexia.to/ko/docs/building-apps-external-database-writers)
