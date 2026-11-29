<?php

/**
 * Seeds demo data for trying the video-visit flow:
 *   - patient "Demo Patient" with patient-portal access
 *   - a "Video Visit" appointment with the admin user starting right now
 *
 * Run inside the OpenEMR container (it reads the DB credentials OpenEMR wrote):
 *   docker compose exec -T -e DEMO_PORTAL_PASSWORD=... openemr php < scripts/seed-demo.php
 *
 * Re-running moves the demo appointment to the current time.
 */

require '/var/www/localhost/htdocs/openemr/sites/default/sqlconf.php';

$portalPassword = getenv('DEMO_PORTAL_PASSWORD') ?: '';
if (strlen($portalPassword) < 12) {
    fwrite(STDERR, "Set DEMO_PORTAL_PASSWORD (at least 12 characters).\n");
    exit(1);
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$db = new mysqli($host, $login, $pass, $dbase, (int) $port);
$db->set_charset('utf8mb4');

function one(mysqli $db, string $sql, array $params = []): ?array
{
    $stmt = $db->prepare($sql);
    if ($params) {
        $stmt->bind_param(str_repeat('s', count($params)), ...$params);
    }
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    return $row ?: null;
}

function run(mysqli $db, string $sql, array $params = []): void
{
    $stmt = $db->prepare($sql);
    if ($params) {
        $stmt->bind_param(str_repeat('s', count($params)), ...$params);
    }
    $stmt->execute();
}

$category = one($db, "SELECT pc_catid FROM openemr_postcalendar_categories WHERE pc_constant_id = 'jitsi_video_visit'");
if ($category === null) {
    fwrite(STDERR, "Video Visit category missing; has the emr-init job finished?\n");
    exit(1);
}
$provider = one($db, "SELECT id FROM users WHERE username = ?", [getenv('OE_USER') ?: 'admin']);
$facility = one($db, "SELECT id FROM facility ORDER BY id LIMIT 1");

// --- patient ----------------------------------------------------------------
$patient = one($db, "SELECT pid FROM patient_data WHERE pubpid = 'DEMO-001'");
if ($patient === null) {
    $next = one($db, "SELECT COALESCE(MAX(pid), 0) + 1 AS pid FROM patient_data");
    run(
        $db,
        "INSERT INTO patient_data (uuid, pid, pubpid, fname, lname, DOB, sex, email, allow_patient_portal, date, regdate)
         VALUES (UNHEX(REPLACE(UUID(), '-', '')), ?, 'DEMO-001', 'Demo', 'Patient', '1990-01-01', 'Female',
                 'demo.patient@example.com', 'YES', NOW(), CURDATE())",
        [$next['pid']]
    );
    $patient = ['pid' => $next['pid']];
}
$pid = (string) $patient['pid'];

$hash = password_hash($portalPassword, PASSWORD_DEFAULT);
run(
    $db,
    "INSERT INTO patient_access_onsite (pid, portal_username, portal_login_username, portal_pwd, portal_pwd_status)
     VALUES (?, 'demo-patient', 'demo-patient', ?, 1)
     ON DUPLICATE KEY UPDATE portal_pwd = VALUES(portal_pwd), portal_pwd_status = 1, portal_fail_counter = 0",
    [$pid, $hash]
);

// --- appointment, starting at the current minute ---------------------------
$tz = one($db, "SELECT gl_value FROM globals WHERE gl_name = 'gbl_time_zone'")['gl_value'] ?? '';
date_default_timezone_set($tz !== '' ? $tz : 'UTC');
$start = new DateTimeImmutable(date('Y-m-d H:i:00'));
$end = $start->modify('+30 minutes');
$recurrspec = 'a:6:{s:17:"event_repeat_freq";s:0:"";s:22:"event_repeat_freq_type";s:1:"0";s:19:"event_repeat_on_num";s:1:"1";s:19:"event_repeat_on_day";s:1:"0";s:20:"event_repeat_on_freq";s:1:"0";s:6:"exdate";s:0:"";}';

run($db, "DELETE FROM openemr_postcalendar_events WHERE pc_pid = ? AND pc_title = 'Demo video visit'", [$pid]);
run(
    $db,
    "INSERT INTO openemr_postcalendar_events
       (uuid, pc_catid, pc_multiple, pc_aid, pc_pid, pc_title, pc_time, pc_hometext, pc_informant,
        pc_eventDate, pc_endDate, pc_duration, pc_recurrtype, pc_recurrspec, pc_startTime, pc_endTime,
        pc_alldayevent, pc_apptstatus, pc_prefcatid, pc_location, pc_eventstatus, pc_sharing,
        pc_facility, pc_billing_location, pc_room)
     VALUES (UNHEX(REPLACE(UUID(), '-', '')), ?, 0, ?, ?, 'Demo video visit', NOW(), '', 1,
             ?, '0000-00-00', 1800, 0, ?, ?, ?, 0, '-', 0, '', 1, 1, ?, ?, '')",
    [
        $category['pc_catid'], $provider['id'], $pid,
        $start->format('Y-m-d'), $recurrspec, $start->format('H:i:s'), $end->format('H:i:s'),
        $facility['id'] ?? 0, $facility['id'] ?? 0,
    ]
);
$eid = $db->insert_id;

echo "Demo patient pid={$pid}, portal login: demo-patient / (DEMO_PORTAL_PASSWORD), email demo.patient@example.com\n";
echo "Video visit appointment eid={$eid} at {$start->format('Y-m-d H:i')} - {$end->format('H:i')} ({$tz})\n";
