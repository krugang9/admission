<?php
declare(strict_types=1);
require_once ROOT.'/app/pdf.php';

/** Uses the same version and lease rules as the background PDF worker. */
function ensureApplicationPdf(int $applicationId): ?array {
    $claim = tx(function() use ($applicationId) {
        $app = one('SELECT id,version FROM applications WHERE id=? FOR UPDATE', [$applicationId]);
        if (!$app) fail(404, 'NOT_FOUND');
        $document = one("SELECT * FROM documents WHERE application_id=? AND version=? AND kind='PDF'", [$applicationId, (int)$app['version']]);
        $rendererModified = max(filemtime(ROOT.'/app/pdf.php'), filemtime(ROOT.'/resources/templates/admission_form_a4_2pages.pdf'), filemtime(ROOT.'/resources/templates/field-map-v4.1.json'));
        if(is_file(ROOT.'/.env'))$rendererModified=max($rendererModified,filemtime(ROOT.'/.env'));
        $evidenceModified=one("SELECT UNIX_TIMESTAMP(updated_at) changed FROM settings WHERE setting_key='application_evidence'");
        $rendererModified=max($rendererModified,(int)ceil((float)($evidenceModified['changed']??0)));
        $evidenceModified=one("SELECT UNIX_TIMESTAMP(updated_at) changed FROM settings WHERE setting_key='application_evidence'");
        $rendererModified=max($rendererModified,(int)ceil((float)($evidenceModified['changed']??0)));
        if ($document && is_file(ROOT.'/storage/'.$document['storage_key']) && filemtime(ROOT.'/storage/'.$document['storage_key']) >= $rendererModified) return ['document' => $document];
        if ($document) {
            q('DELETE FROM documents WHERE id=?', [(int)$document['id']]);
            q("UPDATE jobs SET state='QUEUED',attempts=0,available_at=UTC_TIMESTAMP(),lease_token=NULL,lease_until=NULL WHERE application_id=? AND document_version=? AND kind='PDF'", [$applicationId, (int)$app['version']]);
        }
        queuePdf($applicationId, (int)$app['version']);
        $job = one("SELECT *,lease_until>UTC_TIMESTAMP() leased,available_at>UTC_TIMESTAMP() waiting FROM jobs WHERE application_id=? AND document_version=? AND kind='PDF' FOR UPDATE", [$applicationId, (int)$app['version']]);
        if ($job['state'] === 'RUNNING' && $job['leased']) return null;
        if ((int)$job['attempts'] >= 3) fail(503, 'PDF_FAILED', 'สร้างใบสมัครไม่สำเร็จ กรุณาติดต่อเจ้าหน้าที่');
        if ($job['state'] === 'QUEUED' && $job['waiting']) return null;
        $job['lease_token'] = random_bytes(16);
        q("UPDATE jobs SET state='RUNNING',attempts=attempts+1,lease_until=DATE_ADD(UTC_TIMESTAMP(),INTERVAL 5 MINUTE),lease_token=? WHERE id=?", [$job['lease_token'], (int)$job['id']]);
        return ['job' => $job];
    });
    if (!$claim) return null;
    if (isset($claim['document'])) return $claim['document'];
    $job = $claim['job']; $file = null;
    try {
        $app = one('SELECT LOWER(HEX(public_id)) public_id FROM applications WHERE id=?', [$applicationId]);
        $app = findApp($app['public_id']);
        $assignment = one('SELECT t.template_key,a.schedule FROM pdf_template_assignments a JOIN pdf_templates t ON t.id=a.template_id WHERE a.round_id=? AND a.grade=? AND t.active=1', [(int)$app['round_id'], (int)$app['grade']]);
        if (!$assignment || $assignment['template_key'] !== 'knw-v1') throw new RuntimeException('NO_TEMPLATE');
        $dir = ROOT.'/storage/pdf';
        if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) throw new RuntimeException('PDF_STORAGE');
        $key = 'pdf/'.bin2hex(random_bytes(24)).'.pdf'; $file = ROOT.'/storage/'.$key;
        $token = bin2hex(random_bytes(32));
        renderPdf(details($app), json_decode($assignment['schedule'], true, 512, JSON_THROW_ON_ERROR), $token, $file);
        $document = tx(function() use ($applicationId, $job, $app, $token, $key, $file) {
            $current = one('SELECT version FROM applications WHERE id=? FOR UPDATE', [$applicationId]);
            $lease = one('SELECT state,lease_token FROM jobs WHERE id=? FOR UPDATE', [(int)$job['id']]);
            if ($lease['state'] !== 'RUNNING' || !hash_equals($lease['lease_token'] ?? '', $job['lease_token'])) return null;
            if ((int)$current['version'] !== (int)$job['document_version'] || (int)$app['version'] !== (int)$job['document_version']) {
                q("UPDATE jobs SET state='DONE',error_code='SUPERSEDED',lease_token=NULL,lease_until=NULL WHERE id=?", [(int)$job['id']]);
                return null;
            }
            q("UPDATE verification_tokens SET revoked_at=UTC_TIMESTAMP() WHERE application_id=? AND scope='QR_VERIFY' AND revoked_at IS NULL", [$applicationId]);
            q("INSERT INTO verification_tokens(application_id,token_hash,scope,expires_at) VALUES(?,?,'QR_VERIFY',DATE_ADD(UTC_TIMESTAMP(),INTERVAL 2 YEAR))", [$applicationId, lookup('qr:'.$token)]);
            q("INSERT INTO documents(application_id,version,kind,storage_key,sha256) VALUES(?,?,'PDF',?,?)", [$applicationId, (int)$app['version'], $key, hash_file('sha256', $file, true)]);
            $documentId = (int)db()->lastInsertId();
            q("UPDATE jobs SET state='DONE',error_code=NULL,lease_token=NULL,lease_until=NULL WHERE id=?", [(int)$job['id']]);
            return one('SELECT * FROM documents WHERE id=?', [$documentId]);
        });
        if (!$document && is_file($file)) unlink($file);
        return $document;
    } catch (Throwable $error) {
        if ($file && is_file($file)) unlink($file);
        q("UPDATE jobs SET state=IF(attempts>=3,'FAILED','QUEUED'),available_at=DATE_ADD(UTC_TIMESTAMP(),INTERVAL 30 SECOND),lease_token=NULL,lease_until=NULL,error_code='PDF_GENERATION_FAILED' WHERE id=? AND lease_token=?", [(int)$job['id'], $job['lease_token']]);
        error_log('PDF generation: '.get_class($error).' '.$error->getMessage());
        fail(503, 'PDF_FAILED', 'สร้างใบสมัครไม่สำเร็จ กรุณาลองอีกครั้งหรือติดต่อเจ้าหน้าที่');
    }
}

function applicationPrintRoutes(string $path, string $method): void {
    if ($method === 'POST' && $path === '/applications/identity-print') {
        [, $app] = identityApplicant(body());
        if (!$app) fail(404, 'NOT_FOUND', 'ไม่พบใบสมัคร');
        $document = ensureApplicationPdf((int)$app['id']);
        if (!$document) jsonOut(['ready' => false, 'message' => 'กำลังสร้างใบสมัคร กรุณาลองอีกครั้งในอีกสักครู่'], 202);
        $info = one('SELECT a.admission_code,a.grade,p.name program_name FROM applications a JOIN programs p ON p.id=a.program_id WHERE a.id=?', [(int)$app['id']]);
        sessionStart();
        $ticket = bin2hex(random_bytes(24));
        // This grant permits PDF reading only; it never sets app_id or edit credentials.
        $_SESSION['print_grants'] = array_filter($_SESSION['print_grants'] ?? [], fn($grant) => $grant['until'] > time());
        if (count($_SESSION['print_grants']) >= 8) array_shift($_SESSION['print_grants']);
        $_SESSION['print_grants'][$ticket] = ['document_id' => (int)$document['id'], 'until' => time() + 900];
        jsonOut(['ready' => true, 'url' => 'api/v1/applications/print/'.$ticket, ...$info]);
    }
    if ($method === 'GET' && preg_match('~^/applications/print/([a-f0-9]{48})$~D', $path, $match)) {
        sessionStart();
        $grant = $_SESSION['print_grants'][$match[1]] ?? null;
        if (!$grant || $grant['until'] < time()) fail(401, 'PRINT_EXPIRED', 'ลิงก์พิมพ์หมดอายุ กรุณาค้นหาใบสมัครใหม่');
        $document = one("SELECT d.storage_key,a.admission_code FROM documents d JOIN applications a ON a.id=d.application_id AND a.version=d.version WHERE d.id=? AND d.kind='PDF'", [(int)$grant['document_id']]);
        if (!$document || !preg_match('~^pdf/[a-f0-9]{48}\.pdf$~D', $document['storage_key'])) fail(404, 'NOT_FOUND');
        $file = ROOT.'/storage/'.$document['storage_key'];
        if (!is_file($file)) fail(404, 'NOT_FOUND');
        if(defined('KNW_LARAVEL'))admissionFileResponse($file,'application/pdf','application-'.$document['admission_code'].'.pdf',true);
        admissionCloseSession();
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="application-'.$document['admission_code'].'.pdf"');
        header("Content-Security-Policy: default-src 'none'; frame-ancestors 'self'");
        header('Content-Length: '.filesize($file));
        readfile($file);
        exit;
    }
}
