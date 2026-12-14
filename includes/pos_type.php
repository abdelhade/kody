<?php
/**
 * نوع نظام POS من الإعدادات: barcode / clothes / market
 */

if (!function_exists('kody_normalize_pos_type')) {
    function kody_normalize_pos_type($posType): string
    {
        $posType = strtolower(trim((string) $posType));
        if ($posType === 'supermarket') {
            $posType = 'market';
        }
        $allowed = ['barcode', 'clothes', 'market', 'tables', 'restaurant'];
        return in_array($posType, $allowed, true) ? $posType : 'barcode';
    }
}

if (!function_exists('kody_pos_script')) {
    function kody_pos_script($posType): string
    {
        switch (kody_normalize_pos_type($posType)) {
            case 'clothes':
                return 'pos_clothes.php';
            case 'market':
                return 'pos_supermarket.php';
            case 'tables':
            case 'restaurant':
                return 'pos_tables.php';
            default:
                return 'pos_barcode.php';
        }
    }
}

if (!function_exists('kody_pos_page_from_type')) {
    function kody_pos_page_from_type($posType, bool $fromSubdir = false): string
    {
        $page = kody_pos_script($posType);
        return $fromSubdir ? ('../' . $page) : $page;
    }
}

if (!function_exists('kody_pos_edit_page')) {
    function kody_pos_edit_page($posType): string
    {
        return kody_normalize_pos_type($posType) === 'market' ? 'pos_supermarket.php' : 'pos_barcode.php';
    }
}

if (!function_exists('kody_pos_page_from_request')) {
    function kody_pos_page_from_request($posType, bool $fromSubdir = false): string
    {
        $script = kody_pos_script($posType);
        $referer = (string) ($_SERVER['HTTP_REFERER'] ?? '');
        if ($referer !== '' && preg_match('~/(pos_[a-z0-9_]+\.php)~i', $referer, $m)) {
            $script = $m[1];
        }
        return $fromSubdir ? ('../' . $script) : $script;
    }
}
