---
status: published
version: 0.15.1
date: 2026-12-23
title: 가져오기 한도 설정
description: 가져오기 파이프라인에 행 수와 업로드 크기 한도를 지정합니다.
---

모델 전송의 기본 가져오기 한도는 10만 행입니다. 이전 한도를 유지하려면 카탈로그를 다시 만들기 전에 `rowLimits`를 명시하세요. 파이프라인에 `maxRows`와 `maxUploadBytes`를 선택적으로 선언할 수 있습니다. 생략한 항목은 전송하지 않습니다. 새 항목을 선언하기 전에 Core와 런타임 모두 해당 항목을 지원하는 Laravel SDK로 갱신하세요.

[리소스 데이터 가져오기·내보내기](https://developers.nexia.to/ko/docs/building-apps-import-and-export)
