<?php
function admin_audit($adminId, $action, $targetAdminId = null, $details = null) {
    global $pdo;
    $ipAddress = isset($_SERVER['REMOTE_ADDR']) && filter_var($_SERVER['REMOTE_ADDR'], FILTER_VALIDATE_IP)
        ? $_SERVER['REMOTE_ADDR']
        : '';
    $query = $pdo->prepare(
        'INSERT INTO admin_audit_log (admin_id, action, target_admin_id, details, ip_address)
         VALUES (?, ?, ?, ?, ?)'
    );
    $query->execute([
        (int)$adminId,
        substr((string)$action, 0, 64),
        $targetAdminId !== null ? (int)$targetAdminId : null,
        $details !== null ? substr((string)$details, 0, 255) : null,
        $ipAddress,
    ]);
}
