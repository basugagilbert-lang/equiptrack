<?php
function home_for_role() {
    if (($_SESSION['role'] ?? '') === 'admin') return 'dashboard.php';
    if (($_SESSION['role'] ?? '') === 'student') return 'my_items.php';
    return 'index.php';
}

function password_change_redirect_for($type, $mustChange, $page, $method = 'GET', $action = '') {
    if (!$mustChange) return null;
    if ($type === 'student') return $page === 'account.php' ? null : 'account.php';
    if (in_array($type, ['instructor', 'staff'], true)) {
        return $page === 'profile.php' && ($method !== 'POST' || $action === 'password')
            ? null
            : 'profile.php';
    }
    return null;
}
