# Scheduled company access removal

Use [`ScheduledPersonAccessEnds`](../src/Identity/Contracts/ScheduledPersonAccessEnds.php) after the Core callback and App runtime support are deployed.

- Reserve under the authenticated user. Pass the person, company, source record, effective date, and designated work key. Store the opaque reservation ID with the source record. The same reservation returns the same ID.
- Cancel using the authenticated user and saved ID when the source no longer requires removal.
- Declare `person_access.execute_reserved_end` in that scheduled job's `platformCallbacks`. On or after the effective date, recheck the source record and continuing employment before calling `execute` with the saved ID. The host rechecks the installation, schedule, date, and reserving user's current authority.

Before upgrading the SDK, update the Core callbacks and add both methods to any custom implementation of `ScheduledPersonAccessEnds`. Apps that only call the existing methods need no changes.

- Use `reverse($actor, $reservationId, $reason)` to correct a reservation. Check for `restored`, `cancelled` or `review_required` before showing the result.
- Declare `person_access.report_end_failure` in the scheduled job’s `platformCallbacks`. Call `reportFailure($reservationId)` only when the job stops retrying. The host reports the incident once per reservation.

# 법인 접근 종료 예약

Core 콜백과 App 런타임이 지원되는 환경에서 [`ScheduledPersonAccessEnds`](../src/Identity/Contracts/ScheduledPersonAccessEnds.php)를 사용합니다.

- 인증된 사용자로 당사자, 법인, 원본 기록, 효력일, 예약 작업 키를 전달해 종료를 예약합니다. 반환된 예약 ID를 원본 기록과 함께 저장합니다. 같은 예약은 같은 ID를 반환합니다.
- 종료가 불필요해지면 인증된 사용자와 저장된 ID로 취소합니다.
- 지정 작업의 `platformCallbacks`에 `person_access.execute_reserved_end`를 선언합니다. 효력일부터 원본 기록과 계속 고용 여부를 다시 확인한 뒤 저장된 ID로 `execute`를 호출합니다. 호스트는 설치, 작업 일정, 날짜, 예약자의 현재 권한을 다시 확인합니다.

SDK를 올리기 전에 Core 콜백을 먼저 적용하세요. `ScheduledPersonAccessEnds`를 직접 구현했다면 아래 두 메서드를 추가하세요. 기존 메서드를 호출만 하는 앱은 수정할 필요가 없습니다.

- 잘못된 예약은 `reverse($actor, $reservationId, $reason)`로 정정합니다. 반환값이 `restored`, `cancelled`, `review_required` 중 어느 것인지 확인한 후 결과를 표시하세요.
- 예약 작업의 `platformCallbacks`에 `person_access.report_end_failure`를 선언하세요. 재시도를 종료한 최종 실패에만 `reportFailure($reservationId)`를 호출합니다. 호스트는 예약당 한 번만 알립니다.
