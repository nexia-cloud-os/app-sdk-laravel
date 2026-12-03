---
status: published
version: 0.12.2
date: 2026-12-03
title: 업무 문서 발급
description: 앱 문서 유형을 선언하고 Core에 발급을 요청합니다.
---

## 업무 문서 발급 정보

앱이 업무 문서 유형과 문서 데이터 소스 버전을 선언하고, 대응하는 Core·런타임을 통해 발급을 요청할 수 있습니다. 요청에는 동일 작업을 식별하는 키, 인증된 사용자, 법인, 대상 레코드 참조를 전달합니다. 발급 용도와 기타 상세 용도, 제출처는 발급 이력과 PDF에 표시됩니다. `BusinessDocumentHost::status()`로 처리 결과를 조회합니다. [개발자 가이드](https://developers.nexia.to/ko/docs/app-sdk-electronic-signature-contracts) · [PHP SDK 소스](https://github.com/nexia-cloud-os/app-sdk-laravel/tree/main/src)
