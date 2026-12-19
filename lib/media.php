<?php
declare(strict_types=1);

/** Return a safe upload-root-relative path or an explicit HTTP(S) URL. */
function wbMediaPath(?string $stored, string $kind): string
{
    if (!in_array($kind, ['hotels','rooms','avatars'], true)) return '';
    $value = trim(str_replace('\\', '/', (string)$stored));
    if ($value === '' || strtolower($value) === 'null') return '';
    if (preg_match('~^https?://~i', $value)) {
        $parts = parse_url($value);
        return is_array($parts) && !empty($parts['host']) && !isset($parts['user']) && !isset($parts['pass']) ? $value : '';
    }
    while (str_starts_with($value, '../')) $value = substr($value, 3);
    while (str_starts_with($value, './')) $value = substr($value, 2);
    $value = ltrim($value, '/');
    $marker = 'HotelReservationSystem/uploads/';
    $at = strpos($value, $marker);
    if ($at !== false) $value = substr($value, $at + strlen($marker));
    elseif (str_starts_with($value, 'uploads/')) $value = substr($value, 8);
    if ($value === '' || preg_match('~[\x00-\x1f:%?#]~', $value) || str_contains($value, '..')) return '';
    if (!str_contains($value, '/')) $value = $kind . '/' . $value;
    return preg_match('~^(hotels|rooms|avatars)/[^/]+$~uD', $value) ? $value : '';
}

/** null means an external image whose availability has not been checked. */
function wbMediaExists(?string $stored, string $kind): ?bool
{
    $path = wbMediaPath($stored, $kind);
    if ($path === '') return false;
    if (preg_match('~^https?://~i', $path)) return null;
    $root = realpath(__DIR__ . '/../HotelReservationSystem/uploads');
    $file = $root === false ? false : realpath($root . '/' . $path);
    return $file !== false && str_starts_with($file, $root . DIRECTORY_SEPARATOR) && is_file($file) && is_readable($file);
}
