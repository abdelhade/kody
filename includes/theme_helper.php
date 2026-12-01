<?php
/**
 * مساعد توحيد السمة (Light / Dark) لكل شاشات النظام.
 * الأولوية: كوكيز المتصفح (ui_theme) ← إعدادات النظام (settings.bodycolor) ← light.
 */

if (!function_exists('kody_normalize_theme')) {
    function kody_normalize_theme(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $v = strtolower(trim($value));
        if ($v === '') {
            return null;
        }
        if (in_array($v, ['dark', 'monokai', 'tokyo_night'], true)) {
            return 'dark';
        }
        if (in_array($v, ['light', 'solarized_white'], true)) {
            return 'light';
        }
        return null;
    }
}

if (!function_exists('kody_resolve_theme')) {
    function kody_resolve_theme(?array $rowstg = null): string
    {
        if (isset($_COOKIE['ui_theme'])) {
            $fromCookie = kody_normalize_theme((string) $_COOKIE['ui_theme']);
            if ($fromCookie !== null) {
                return $fromCookie;
            }
        }
        if (is_array($rowstg) && isset($rowstg['bodycolor'])) {
            $fromDb = kody_normalize_theme((string) $rowstg['bodycolor']);
            if ($fromDb !== null) {
                return $fromDb;
            }
        }
        return 'light';
    }
}
