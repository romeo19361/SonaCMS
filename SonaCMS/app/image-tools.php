<?php
// /SonaCMS/app/image-tools.php
// SonaCMS — https://www.sonacms.com
// Copyright (c) 2026 Peter Bishop / Tecky
// SPDX-License-Identifier: MIT
//
// Shared image helpers: resizing (used by upload.php), phone-photo rotation,
// and menu photo processing (used by menus.php). Requires the GD extension;
// every function fails soft (returns false) when GD isn't there.

if (!defined('SONA_IMAGE_TOOLS_LOADED')) {
    define('SONA_IMAGE_TOOLS_LOADED', true);

    /**
     * Read the EXIF "Orientation" value (1–8) from a JPEG, or 1 if absent.
     *
     * Phones save photos in the sensor's orientation and add a tag saying
     * which way is up. Browsers honour the tag, but GD ignores it — so once a
     * photo is resized, a portrait shot can come out sideways. Parsed by hand
     * (a few bytes of the file header) so the PHP exif extension isn't needed.
     */
    function sonaJpegOrientation(string $path): int
    {
        $fh = @fopen($path, 'rb');
        if (!$fh) {
            return 1;
        }
        $orientation = 1;
        if (fread($fh, 2) === "\xFF\xD8") {                     // JPEG start
            while (!feof($fh)) {
                $marker = fread($fh, 2);
                if (strlen($marker) < 2 || $marker[0] !== "\xFF") {
                    break;
                }
                $len = unpack('n', (string) fread($fh, 2))[1] ?? 0;
                if ($len < 2) {
                    break;
                }
                if ($marker[1] === "\xE1") {                     // APP1
                    $seg = (string) fread($fh, $len - 2);
                    if (strncmp($seg, "Exif\0\0", 6) === 0) {
                        $orientation = sonaTiffOrientation(substr($seg, 6));
                    }
                    break;
                }
                if ($marker[1] === "\xDA") {                     // image data: no EXIF
                    break;
                }
                fseek($fh, $len - 2, SEEK_CUR);
            }
        }
        fclose($fh);
        return $orientation;
    }

    /** Find tag 0x0112 (Orientation) in a TIFF block. Helper for the above. */
    function sonaTiffOrientation(string $tiff): int
    {
        if (strlen($tiff) < 8) {
            return 1;
        }
        $le = substr($tiff, 0, 2) === 'II';
        $u16 = fn(int $o) => unpack($le ? 'v' : 'n', substr($tiff, $o, 2))[1] ?? 0;
        $u32 = fn(int $o) => unpack($le ? 'V' : 'N', substr($tiff, $o, 4))[1] ?? 0;
        $ifd = $u32(4);
        if ($ifd + 2 > strlen($tiff)) {
            return 1;
        }
        $count = $u16($ifd);
        for ($i = 0; $i < $count; $i++) {
            $entry = $ifd + 2 + $i * 12;
            if ($entry + 12 > strlen($tiff)) {
                break;
            }
            if ($u16($entry) === 0x0112) {
                $value = $u16($entry + 8);
                return ($value >= 1 && $value <= 8) ? $value : 1;
            }
        }
        return 1;
    }

    /**
     * Turn a GD image the right way up for an EXIF orientation value.
     * imagerotate() turns anticlockwise, hence -90 for "rotate clockwise".
     */
    function sonaApplyOrientation(\GdImage $img, int $orientation): \GdImage
    {
        switch ($orientation) {
            case 2: imageflip($img, IMG_FLIP_HORIZONTAL); break;
            case 3: $img = imagerotate($img, 180, 0); break;
            case 4: imageflip($img, IMG_FLIP_VERTICAL); break;
            case 5: $img = imagerotate($img, -90, 0); imageflip($img, IMG_FLIP_HORIZONTAL); break;
            case 6: $img = imagerotate($img, -90, 0); break;
            case 7: $img = imagerotate($img, 90, 0); imageflip($img, IMG_FLIP_HORIZONTAL); break;
            case 8: $img = imagerotate($img, 90, 0); break;
        }
        return $img;
    }

    /** Load an image file into GD by extension, or false. */
    function sonaLoadImage(string $path, string $ext): \GdImage|false
    {
        return match ($ext) {
            'jpg', 'jpeg' => @imagecreatefromjpeg($path),
            'png'         => @imagecreatefrompng($path),
            'gif'         => @imagecreatefromgif($path),
            'webp'        => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false,
            default       => false,
        };
    }

    /** Big phone photos need more than PHP's default memory to decode. */
    function sonaRaiseImageMemory(): void
    {
        $limit = ini_get('memory_limit');
        if ($limit === '-1') {
            return;
        }
        $bytes = (int) $limit;
        $unit = strtolower(substr((string) $limit, -1));
        $bytes *= match ($unit) { 'g' => 1 << 30, 'm' => 1 << 20, 'k' => 1 << 10, default => 1 };
        if ($bytes < (256 << 20)) {
            @ini_set('memory_limit', '256M');
        }
    }

    /**
     * Resize an image down so its longest edge is at most $maxEdge pixels, and
     * write it to $destPath in the same format.
     *
     * Returns false (and writes nothing) when there's nothing to do: the image
     * is already web-sized AND the right way up. Already-optimised images are
     * left untouched to avoid generational quality loss. A sideways phone
     * photo is always rewritten, upright, even when it's small.
     *
     * Moved here from upload.php (3.3) so menus share it; behaviour is
     * unchanged apart from the rotation fix.
     */
    function resizeImage(string $srcPath, string $destPath, string $ext, int $maxEdge = 1800, int $jpegQuality = 82): bool
    {
        if (!function_exists('imagecreatefromjpeg')) {
            return false; // GD not available — store original as-is
        }

        $info = @getimagesize($srcPath);
        if ($info === false) {
            return false;
        }
        [$width, $height] = $info;

        $orientation = in_array($ext, ['jpg', 'jpeg'], true) ? sonaJpegOrientation($srcPath) : 1;

        if ($width <= $maxEdge && $height <= $maxEdge && $orientation === 1) {
            return false;
        }

        sonaRaiseImageMemory();
        $src = sonaLoadImage($srcPath, $ext);
        if (!$src) {
            return false;
        }
        if ($orientation !== 1) {
            $src = sonaApplyOrientation($src, $orientation);
            $width = imagesx($src);
            $height = imagesy($src);
        }

        // Scale DOWN to fit the longest edge (never up)
        $scale = min(1, $maxEdge / max($width, $height));
        $newW = max(1, (int) round($width * $scale));
        $newH = max(1, (int) round($height * $scale));

        $dst = imagecreatetruecolor($newW, $newH);

        // Preserve transparency for PNG and WebP
        if ($ext === 'png' || $ext === 'webp') {
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
            imagefilledrectangle($dst, 0, 0, $newW, $newH, $transparent);
        }

        imagecopyresampled($dst, $src, 0, 0, 0, 0, $newW, $newH, $width, $height);

        $ok = false;
        switch ($ext) {
            case 'jpg':
            case 'jpeg':
                $ok = imagejpeg($dst, $destPath, $jpegQuality);
                break;
            case 'png':
                $ok = imagepng($dst, $destPath, 6); // 6 = balanced compression
                break;
            case 'gif':
                $ok = imagegif($dst, $destPath);
                break;
            case 'webp':
                $ok = function_exists('imagewebp') ? imagewebp($dst, $destPath, $jpegQuality) : false;
                break;
        }

        imagedestroy($src);
        imagedestroy($dst);
        return $ok;
    }

    /**
     * Process an uploaded menu photo and store it in MENU_IMAGES_DIR.
     *
     * Always re-encoded as a JPEG (even small ones), which strips everything
     * the phone embedded — including the GPS location of the kitchen. Turned
     * upright, scaled to 1000px on the longest edge, transparent areas filled
     * white. Named after a hash of the result, like upload.php.
     *
     * @return array [true, 'hash.jpg'] or [false, 'reason for the user']
     */
    function sonaStoreMenuPhoto(string $tmpPath, string $originalName): array
    {
        if (!function_exists('imagecreatefromjpeg')) {
            return [false, 'Photo uploads need the PHP GD extension on the server.'];
        }
        if (!is_file($tmpPath) || filesize($tmpPath) > 25 * 1024 * 1024) {
            return [false, 'That photo is too large (25 MB limit).'];
        }

        $mimeToExt = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo ? finfo_file($finfo, $tmpPath) : '';
        if ($finfo) {
            finfo_close($finfo);
        }
        $ext = $mimeToExt[$mime] ?? null;
        if ($ext === null || @getimagesize($tmpPath) === false) {
            return [false, 'Please choose a JPG, PNG, GIF or WebP photo.'];
        }

        sonaRaiseImageMemory();
        $src = sonaLoadImage($tmpPath, $ext);
        if (!$src) {
            return [false, 'Could not read that photo. Please try another.'];
        }
        if ($ext === 'jpg') {
            $src = sonaApplyOrientation($src, sonaJpegOrientation($tmpPath));
        }

        $w = imagesx($src);
        $h = imagesy($src);
        $scale = min(1, 1000 / max($w, $h));
        $newW = max(1, (int) round($w * $scale));
        $newH = max(1, (int) round($h * $scale));

        $dst = imagecreatetruecolor($newW, $newH);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $newW, $newH, $w, $h);

        $tmpOut = tempnam(sys_get_temp_dir(), 'sona_menu_');
        $ok = $tmpOut !== false && imagejpeg($dst, $tmpOut, 82);
        imagedestroy($src);
        imagedestroy($dst);
        if (!$ok) {
            return [false, 'Could not process that photo.'];
        }

        if (!is_dir(MENU_IMAGES_DIR) && !@mkdir(MENU_IMAGES_DIR, 0755, true)) {
            @unlink($tmpOut);
            return [false, 'Could not create the menu photos folder (check permissions).'];
        }
        $name = hash_file('sha256', $tmpOut) . '.jpg';
        $dest = MENU_IMAGES_DIR . '/' . $name;
        if (!is_file($dest) && !@copy($tmpOut, $dest)) {
            @unlink($tmpOut);
            return [false, 'Could not save the photo (check folder permissions).'];
        }
        @chmod($dest, 0644);
        @touch($dest); // fresh mtime protects it from cleanup until saved
        @unlink($tmpOut);
        return [true, $name];
    }
}
