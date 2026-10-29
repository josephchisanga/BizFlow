<?php

declare(strict_types=1);

/**
 * compress_images.php, resize + compress marketing photos for the slideshow.
 *
 * Run once from the command line after dropping full-size downloads into
 * marketing-photos-original/:
 *
 *     php bin/compress_images.php
 *
 * Reads originals from   <project>/marketing-photos-original/  (kept out of the
 * web root, do not deploy it) and writes web-ready copies to
 * <project>/assets/marketing-photos/ at max 1920px wide, JPEG quality 78.
 *
 * Needs the GD extension. If GD is off, enable `extension=gd` in php.ini, OR
 * compress in the browser at https://squoosh.app (resize to 1920px, MozJPEG 78)
 * and save straight into assets/marketing-photos/.
 */

$root      = dirname(__DIR__);
$sourceDir = $root . '/marketing-photos-original/';
$outputDir = $root . '/assets/marketing-photos/';
$maxWidth  = 1920;
$quality   = 78;

if (!extension_loaded('gd')) {
    fwrite(STDERR,
        "GD extension is not enabled, so this script cannot run.\n" .
        "  Option 1: enable `extension=gd` in your php.ini and restart, then re-run.\n" .
        "  Option 2: compress at https://squoosh.app (resize 1920px, MozJPEG ~78)\n" .
        "            and save the files straight into assets/marketing-photos/.\n");
    exit(1);
}

if (!is_dir($sourceDir)) {
    fwrite(STDERR, "No originals folder found at: {$sourceDir}\n" .
        "Create it and put your downloaded photos there first.\n");
    exit(1);
}
if (!is_dir($outputDir) && !mkdir($outputDir, 0755, true) && !is_dir($outputDir)) {
    fwrite(STDERR, "Could not create output folder: {$outputDir}\n");
    exit(1);
}

$files = glob($sourceDir . '*.{jpg,jpeg,JPG,JPEG,png,PNG}', GLOB_BRACE) ?: [];
if ($files === []) {
    echo "Nothing to compress, {$sourceDir} is empty.\n";
    exit(0);
}

$done = 0;
foreach ($files as $file) {
    $info = @getimagesize($file);
    if ($info === false) {
        echo "Skipped (not an image): " . basename($file) . "\n";
        continue;
    }
    [$width, $height, $type] = $info;

    $source = $type === IMAGETYPE_PNG ? @imagecreatefrompng($file) : @imagecreatefromjpeg($file);
    if (!$source) {
        echo "Skipped (could not read): " . basename($file) . "\n";
        continue;
    }

    $newWidth  = min($width, $maxWidth);
    $newHeight = (int) round($height * ($newWidth / $width));
    $resized   = imagecreatetruecolor($newWidth, $newHeight);
    imagecopyresampled($resized, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

    // Always output .jpg (photos don't need transparency).
    $outName = preg_replace('/\.(png|jpe?g)$/i', '.jpg', basename($file));
    imagejpeg($resized, $outputDir . $outName, $quality);

    imagedestroy($source);
    imagedestroy($resized);

    $kb = round(filesize($outputDir . $outName) / 1024);
    echo "Compressed: {$outName}  ({$width}x{$height} -> {$newWidth}x{$newHeight}, {$kb}KB)\n";
    $done++;
}

echo "Done. {$done} image(s) written to assets/marketing-photos/.\n";
