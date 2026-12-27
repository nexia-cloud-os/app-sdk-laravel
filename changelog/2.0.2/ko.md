---
status: published
version: 2.0.2
date: 2026-12-27
title: 시험 코드의 폐기 계약 검사
description: 앱의 시험 대역과 TypeScript 타입 조회에서도 이전 SDK 경로를 확인하세요.
---

폐기 계약 검사기는 PHP 시험 대역에서 이전 참조 메서드를 호출하는 경우와 Vitest 모의 모듈이나 TypeScript의 `import()` 타입 조회에서 이전 내보내기 경로를 사용하는 경우도 찾습니다. 검사 결과에 따라 시험 코드의 참조 조회와 가져오기 경로를 수정하세요.
