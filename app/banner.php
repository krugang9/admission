<?php
declare(strict_types=1);

function bannerRoutes(string $path, string $method): void {
    if ($method === 'GET' && preg_match('~^/banner/([a-f0-9]{48})$~D', $path, $m)) {
        $file = ROOT.'/storage/banners/'.$m[1].'.jpg';
        if (!is_file($file)) fail(404, 'NOT_FOUND');
        if(defined('KNW_LARAVEL'))admissionFileResponse($file,'image/jpeg');
        header('Content-Type: image/jpeg');
        header('Cache-Control: public, max-age=86400');
        readfile($file);
        exit;
    }
    if ($method !== 'POST' || $path !== '/superadmin/banner') return;
    $user = actor(true);
    csrf();
    $file = $_FILES['file'] ?? null;
    if (!$file || $file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name']) || $file['size'] > 5 * 1024 * 1024) fail(422, 'INVALID_UPLOAD', 'เลือกภาพขนาดไม่เกิน 5 MB');
    $info = @getimagesize($file['tmp_name']);
    if (!$info || $info[0] * $info[1] > 12000000 || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true)) fail(422, 'INVALID_IMAGE', 'รองรับภาพ JPG หรือ PNG ขนาดไม่เกิน 12 ล้านพิกเซล');
    $image = $info[2] === IMAGETYPE_JPEG ? @imagecreatefromjpeg($file['tmp_name']) : @imagecreatefrompng($file['tmp_name']);
    if (!$image) fail(422, 'INVALID_IMAGE', 'ไม่สามารถอ่านไฟล์ภาพได้');
    $dir = ROOT.'/storage/banners';
    if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) throw new RuntimeException('Banner storage unavailable');
    $id = bin2hex(random_bytes(24));
    $canvas = imagecreatetruecolor($info[0], $info[1]);
    imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
    imagecopy($canvas, $image, 0, 0, 0, 0, $info[0], $info[1]);
    if (!imagejpeg($canvas, $dir.'/'.$id.'.jpg', 88)) throw new RuntimeException('Banner write failed');
    imagedestroy($image);
    imagedestroy($canvas);
    audit((int)$user['id'], 'UPLOAD_BANNER', 'system', '1');
    jsonOut(['url' => 'api/v1/banner/'.$id], 201);
}
