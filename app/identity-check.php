<?php
declare(strict_types=1);

function identityRate(string $id): void {
    limitRate('identity-check', 15);
    $bucket = lookup('identity-attempt:'.$id);
    q('INSERT INTO rate_limits(bucket,hits,expires_at) VALUES(?,1,DATE_ADD(UTC_TIMESTAMP(),INTERVAL 15 MINUTE)) ON DUPLICATE KEY UPDATE hits=IF(expires_at<=UTC_TIMESTAMP(),1,hits+1),expires_at=IF(expires_at<=UTC_TIMESTAMP(),DATE_ADD(UTC_TIMESTAMP(),INTERVAL 15 MINUTE),expires_at)', [$bucket]);
    if ((int)one('SELECT hits FROM rate_limits WHERE bucket=?', [$bucket])['hits'] > 10) fail(429, 'RATE_LIMIT', 'ลองตรวจสอบหลายครั้งเกินไป กรุณารอ 15 นาที');
}
function identityApplicant(array $body): array {
    $id = fieldString($body, 'idcard', 13);
    if (!validCitizenId($id)) fail(422, 'INVALID_ID', 'กรุณาใส่บัตรประชาชนให้ถูกต้อง');
    identityRate($id);
    $app = one('SELECT a.id,a.status,a.access_hash,LOWER(HEX(a.public_id)) public_id,p.birth_date FROM applicants person JOIN applications a ON a.applicant_id=person.id JOIN system_state s ON s.active_year_id=a.year_id JOIN application_profiles p ON p.application_id=a.id WHERE person.identity_lookup=?', [lookup($id)]);
    return [$id, $app];
}
function identityRoutes(string $path, string $method): void {
    if ($method !== 'POST' || !in_array($path, ['/applications/identity-check','/applications/identity-verify'], true)) return;
    $body = body();
    [, $app] = identityApplicant($body);
    $approved=$app&&in_array($app['status'],['APPROVED','PASSED'],true);
    if ($path === '/applications/identity-check') jsonOut(['registered' => (bool)$app,'approved'=>(bool)$approved]);
    if($approved)fail(403,'APPLICATION_APPROVED','ข้อมูลการสมัครได้รับการอนุมัติแล้ว หากต้องการแก้ไขข้อมูลให้ติดต่อโรงเรียน');
    $birth = dateValue(fieldString($body, 'birth_date', 20, true));
    if (!$app || !hash_equals((string)$app['birth_date'], $birth)) fail(401, 'VERIFY_FAILED', 'เลขประชาชนหรือวันเดือนปีเกิดไม่ถูกต้อง');
    sessionStart();
    admissionRegenerateSession(true);
    $_SESSION['app_id'] = (int)$app['id'];
    $_SESSION['app_until'] = time() + 1800;
    $_SESSION['app_credential'] = hash('sha256', $app['access_hash']);
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
    jsonOut(['public_id' => $app['public_id'], 'csrf' => $_SESSION['csrf']]);
}
