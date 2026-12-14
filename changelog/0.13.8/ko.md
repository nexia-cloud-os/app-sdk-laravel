---
status: published
version: 0.13.8
date: 2026-12-14
title: 공용 품목 발행과 결재 문서 표시값
description: 권한을 받은 앱에서 공용 품목을 등록하고 결재 문서 표에 저장된 표시값을 사용할 수 있습니다.
---

테넌트에서 해당 법인의 공용 품목 발행을 허용하면 설치 앱은 `ItemPublications`로 외부 품목을 연결하거나 새로 등록할 수 있습니다. 대응 Core와 런타임이 필요합니다. 직접 읽을 때는 `ResourceReferenceQueries`를, 앱 필드의 저장 검증에는 `ResourceReferenceSelections::resolve()`를 사용합니다. [리소스 참조](https://developers.nexia.to/ko/docs/platform-extensions-resource-references)

결재 문서 표 열은 `display_key`로 저장된 표시값을 지정할 수 있습니다. 대응 Core 렌더러를 함께 적용하세요. [결재 문서 스키마](https://developers.nexia.to/ko/docs/app-sdk-approval-contracts#approvaldocumentschema)
