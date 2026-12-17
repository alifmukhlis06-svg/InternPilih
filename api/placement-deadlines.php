<?php
// Proposed InternPilih demo deadlines, not confirmed official UiTM deadlines.
const PLACEMENT_TIMEZONE = 'Asia/Kuala_Lumpur';
const PLACEMENT_DEADLINE_NOTICE = 'Proposed InternPilih demo deadlines; not confirmed official UiTM deadlines. All closing dates include the full day in Malaysia time (MYT, UTC+08:00).';

function placementNow(): DateTimeImmutable {
    return new DateTimeImmutable('now', new DateTimeZone(PLACEMENT_TIMEZONE));
}

function placementSchedule(): array {
    static $schedule = null;
    if ($schedule !== null) return $schedule;
    $rows = db()->query("SELECT setting_key, setting_value FROM system_settings WHERE setting_key IN ('internship_application_open','main_offer_deadline','placement_confirmation_deadline','document_completion_deadline','internship_start_date','internship_end_date','offer_response_period_days')")->fetch_all(MYSQLI_ASSOC);
    $schedule = array_column($rows, 'setting_value', 'setting_key');
    if (count($schedule) !== 7) respondError('Placement schedule is incomplete. Contact the coordinator.', 503, 'schedule_migration_required');
    return $schedule;
}

function placementWindow(string $action, array $schedule, ?DateTimeImmutable $now = null): array {
    $today = ($now ?? placementNow())->setTimezone(new DateTimeZone(PLACEMENT_TIMEZONE))->format('Y-m-d');
    $keys = ['record'=>'main_offer_deadline','confirm'=>'placement_confirmation_deadline','upload'=>'document_completion_deadline'];
    $labels = ['record'=>'Offer recording','confirm'=>'Placement confirmation','upload'=>'Placement document uploads and replacements'];
    $date = $schedule[$keys[$action]];
    $beforeOpening = $today < $schedule['internship_application_open'];
    $closed = $today > $date;
    $pretty = (new DateTimeImmutable($date))->format('j F Y');
    return ['open'=>!$beforeOpening && !$closed,'deadline'=>$date,
        'closes_before'=>(new DateTimeImmutable($date, new DateTimeZone(PLACEMENT_TIMEZONE)))->modify('+1 day')->format(DATE_ATOM),
        'message'=>$beforeOpening ? $labels[$action] . ' opens on ' . $schedule['internship_application_open'] . ' (Malaysia time).'
            : ($closed ? $labels[$action] . ' closed on ' . $pretty . ', 11:59 pm Malaysia time. ' . ($action === 'upload' ? 'Coordinators can still review submitted files. ' : '') . 'Contact your coordinator.'
                : $labels[$action] . ' is open through ' . $pretty . ', 11:59 pm Malaysia time.')];
}

function requirePlacementWindow(string $action): void {
    $window = placementWindow($action, placementSchedule());
    if (!$window['open']) respondError($window['message'], 409, 'placement_' . $action . '_closed', ['deadline'=>$window['deadline'],'timezone'=>PLACEMENT_TIMEZONE]);
}

function placementResponseDeadline(array $offer, array $schedule): string {
    $days = max(1, min(90, (int)$schedule['offer_response_period_days']));
    $dates = [(new DateTimeImmutable($offer['offer_date']))->modify('+' . $days . ' days')->format('Y-m-d'), $schedule['placement_confirmation_deadline']];
    if (!empty($offer['deadline'])) $dates[] = $offer['deadline'];
    return min($dates);
}

function placementSchedulePayload(): array {
    $schedule = placementSchedule();
    $start = new DateTimeImmutable($schedule['internship_start_date']);
    $end = new DateTimeImmutable($schedule['internship_end_date']);
    $weeks = (int)ceil(((int)$start->diff($end)->format('%a') + 1) / 7);
    return ['schedule'=>$schedule,'semester'=>$start->format('j M') . '–' . $end->format('j M Y') . ' (' . $weeks . ' weeks)',
        'duration_weeks'=>$weeks,'timezone'=>PLACEMENT_TIMEZONE,'current_date'=>placementNow()->format('Y-m-d'),
        'deadline_notice'=>PLACEMENT_DEADLINE_NOTICE,'deadline_status'=>'proposed_internpilih',
        'response_rule'=>'Respond by the earliest of the organisation deadline, offer date + ' . (int)$schedule['offer_response_period_days'] . ' days, or ' . (new DateTimeImmutable($schedule['placement_confirmation_deadline']))->format('j F Y') . '. Late offers may have fewer days; no deadline is extended.',
        'actions'=>['record'=>placementWindow('record',$schedule),'confirm'=>placementWindow('confirm',$schedule),'upload'=>placementWindow('upload',$schedule)]];
}
