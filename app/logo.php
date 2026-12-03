<?php
declare(strict_types=1);

function logoRoutes(string $path, string $method): void {
    if ($method === 'GET' && preg_match('~^/logo/([a-f0-9]{48})$~D', $path, $match)) {
        $file = ROOT.'/storage/logos/'.$match[1].'.png';
        if (!is_file($file)) fail(404, 'NOT_FOUND');
        if(defined('KNW_LARAVEL'))admissionFileResponse($file,'image/png');
        header('Content-Type: image/png');
        header('Cache-Control: public, max-age=86400');
        readfile($file);
        exit;
    }
    if ($method !== 'POST' || $path !== '/superadmin/logo') return;
    $user = actor(true);
    csrf();
    $file = $_FILES['file'] ?? null;
    if (!$file || $file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name']) || $file['size'] > 5 * 1024 * 1024) fail(422, 'INVALID_UPLOAD', 'เลือกภาพขนาดไม่เกิน 5 MB');
    $info = @getimagesize($file['tmp_name']);
    if (!$info || $info[0] * $info[1] > 12000000 || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true)) fail(422, 'INVALID_IMAGE', 'รองรับภาพ JPG หรือ PNG ขนาดไม่เกิน 12 ล้านพิกเซล');
    $source = $info[2] === IMAGETYPE_JPEG ? @imagecreatefromjpeg($file['tmp_name']) : @imagecreatefrompng($file['tmp_name']);
    if (!$source) fail(422, 'INVALID_IMAGE', 'ไม่สามารถอ่านไฟล์ภาพได้');
    $scale = min(1, 512 / max($info[0], $info[1]));
    $width = max(1, (int)round($info[0] * $scale));
    $height = max(1, (int)round($info[1] * $scale));
    $image = imagecreatetruecolor($width, $height);
    imagealphablending($image, false);
    imagesavealpha($image, true);
    $clear = imagecolorallocatealpha($image, 255, 255, 255, 127);
    imagefill($image, 0, 0, $clear);
    imagecopyresampled($image, $source, 0, 0, 0, 0, $width, $height, $info[0], $info[1]);
    // Remove only near-white pixels connected to an edge; enclosed white details remain intact.
    $white = static function(int $x, int $y) use ($image): bool {
        $c = imagecolorat($image, $x, $y);
        return (($c >> 24) & 127) < 120 && (($c >> 16) & 255) >= 245 && (($c >> 8) & 255) >= 245 && ($c & 255) >= 245;
    };
    $stack = [];
    for ($x = 0; $x < $width; $x++) { $stack[] = [$x, 0]; $stack[] = [$x, $height - 1]; }
    for ($y = 1; $y < $height - 1; $y++) { $stack[] = [0, $y]; $stack[] = [$width - 1, $y]; }
    while ($stack) {
        [$x, $y] = array_pop($stack);
        if (!$white($x, $y)) continue;
        $left = $x;
        while ($left > 0 && $white($left - 1, $y)) $left--;
        $above = false; $below = false;
        for ($i = $left; $i < $width && $white($i, $y); $i++) {
            imagesetpixel($image, $i, $y, $clear);
            if ($y > 0) { $w = $white($i, $y - 1); if ($w && !$above) $stack[] = [$i, $y - 1]; $above = $w; }
            if ($y + 1 < $height) { $w = $white($i, $y + 1); if ($w && !$below) $stack[] = [$i, $y + 1]; $below = $w; }
        }
    }
    $dir = ROOT.'/storage/logos';
    if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) throw new RuntimeException('Logo storage unavailable');
    $id = bin2hex(random_bytes(24));
    if (!imagepng($image, $dir.'/'.$id.'.png')) throw new RuntimeException('Logo write failed');
    imagedestroy($source); imagedestroy($image);
    audit((int)$user['id'], 'UPLOAD_LOGO', 'system', '1');
    jsonOut(['url' => 'api/v1/logo/'.$id], 201);
}
