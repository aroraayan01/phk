<?php
/* Visits are forgotten on time: the IP address after IP_DAYS, the rest after VISIT_DAYS.   php test/visits.php (uses PHK_DATA) */
if (!getenv('PHK_DATA')) exit("Set PHK_DATA to a throwaway folder\n");
require __DIR__ . '/../app/bootstrap.php';
$fails = 0; $ok = function (string $what, bool $yes) use (&$fails) { echo $yes ? '  ok ' : 'FAIL ', $what, "\n"; if (!$yes) $fails++; };
foreach ([0, IP_DAYS, IP_DAYS + 1, VISIT_DAYS, VISIT_DAYS + 1] as $d)
    q("INSERT INTO visitors (vid, day, first_at, seen_at, ip) VALUES (?, ?, datetime('now', ?), datetime('now', ?), '203.0.113.9')", ["testvisit$d", date('Y-m-d', strtotime("-$d days")), "-$d days", "-$d days"]);
forget_visits();
$left = q("SELECT vid, ip FROM visitors WHERE vid LIKE 'testvisit%'")->fetchAll(PDO::FETCH_KEY_PAIR);
$ok('IP kept up to ' . IP_DAYS . ' days', $left['testvisit0'] !== '' && $left['testvisit' . IP_DAYS] !== '');
$ok('then blanked, visit kept', ($left['testvisit' . (IP_DAYS + 1)] ?? null) === '' && ($left['testvisit' . VISIT_DAYS] ?? null) === '');
$ok('visit deleted after ' . VISIT_DAYS . ' days', !isset($left['testvisit' . (VISIT_DAYS + 1)]));
q("DELETE FROM visitors WHERE vid LIKE 'testvisit%'"); exit($fails ? 1 : 0);
