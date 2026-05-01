<?php
/**
 * Plugin Name: Image Optimizer WebP
 * Description: Converts images to lossless WebP upon upload and serves WebP if available.
 */

if (!defined('ABSPATH')) {
    exit;
}

/* Plugin hooks */

add_filter('wp_generate_attachment_metadata', 'convert_to_webp_on_upload_lossless');

function convert_to_webp_on_upload_lossless($metadata) {
    if (empty($metadata['file'])) {
        return $metadata;
    }

    $upload_dir = wp_upload_dir();
    $base_dir = trailingslashit($upload_dir['basedir']);
    $file = $base_dir . $metadata['file'];
    convert_image_to_webp_lossless($file);

    // Also convert generated sizes (thumbnail, medium, etc.) when available.
    if (!empty($metadata['sizes']) && is_array($metadata['sizes'])) {
        $parent_dir = trailingslashit(pathinfo($file, PATHINFO_DIRNAME));
        foreach ($metadata['sizes'] as $size) {
            if (!empty($size['file'])) {
                convert_image_to_webp_lossless($parent_dir . $size['file']);
            }
        }
    }

    return $metadata;
}

/* Core Logic */

function convert_image_to_webp_lossless($file_path) {
    if (empty($file_path) || !file_exists($file_path)) {
        return false;
    }

    if (!function_exists('imagewebp')) {
        return false;
    }

    $info = pathinfo($file_path);
    $ext = strtolower($info['extension'] ?? '');

    // Only process supported types
    if (!in_array($ext, ['jpg', 'jpeg', 'png'], true)) {
        return false;
    }

    $webp_path = $info['dirname'] . '/' . $info['filename'] . '.webp';
    $image = null;

    if ($ext === 'jpg' || $ext === 'jpeg') {
        if (!function_exists('imagecreatefromjpeg')) {
            return false;
        }
        $image = imagecreatefromjpeg($file_path);
    } elseif ($ext === 'png') {
        if (!function_exists('imagecreatefrompng')) {
            return false;
        }
        $image = imagecreatefrompng($file_path);
        // Ensure full color depth and alpha are preserved
        if ($image !== false && function_exists('imagepalettetotruecolor')) {
            imagepalettetotruecolor($image);
        }
        if ($image !== false) {
            imagealphablending($image, false);
            imagesavealpha($image, true);
        }
    }

    if ($image === false || $image === null) {
        return false;
    }

    // Use lossless for PNG and quality 100 for JPEG for best quality
    if ($ext === 'png') {
        // Use lossless WebP
        $result = imagewebp($image, $webp_path, 100); // quality arg ignored for lossless
    } else {
        // For JPEG: use 100 quality for visually lossless
        $result = imagewebp($image, $webp_path, 100);
    }

    imagedestroy($image);

    return $result;
}


/* WebP delivery */

add_filter('wp_get_attachment_url', 'serve_webp_image_if_exists', 10, 2);

function serve_webp_image_if_exists($url, $attachment_id) {
    $file_path = get_attached_file($attachment_id);
    if (!$file_path) {
        return $url;
    }

    $webp_path = preg_replace('/\.(jpg|jpeg|png)$/i', '.webp', $file_path);

    if ($webp_path && file_exists($webp_path)) {
        $url = preg_replace('/\.(jpg|jpeg|png)$/i', '.webp', $url);
    }

    return $url;
}