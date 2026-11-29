<?php
function handle_employee_registration($type) {
    global $pdo;
    require_once __DIR__ . '/password_reset.php';

    $accountTypes = [
        'instructor' => [
            'table' => 'instructors',
            'setting_key' => 'instructor_auto_approve',
            'label' => 'Instructor',
            'has_position' => false,
            'has_phone' => false,
        ],
        'staff' => [
            'table' => 'staff',
            'setting_key' => 'staff_auto_approve',
            'label' => 'Staff',
            'has_position' => true,
            'has_phone' => true,
        ],
    ];
    if (!isset($accountTypes[$type])) throw new InvalidArgumentException('Unknown registration type.');
    $config = $accountTypes[$type];
    $values = [
        'employee_id' => '',
        'full_name' => '',
        'department' => '',
        'position' => '',
        'email' => '',
        'phone' => '',
        'birthday' => '',
    ];
    $error = '';

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        foreach (array_keys($values) as $key) {
            $values[$key] = isset($_POST[$key]) && is_string($_POST[$key]) ? trim($_POST[$key]) : '';
        }

        $ipAddress = isset($_SERVER['REMOTE_ADDR']) && is_string($_SERVER['REMOTE_ADDR'])
            ? $_SERVER['REMOTE_ADDR']
            : '';
        if ($ipAddress === '' || strlen($ipAddress) > 45) $ipAddress = 'unknown';
        $pdo->prepare('DELETE FROM registration_attempts WHERE attempted_at < DATE_SUB(NOW(), INTERVAL 15 MINUTE)')->execute();
        $attempts = $pdo->prepare(
            'SELECT COUNT(*) FROM registration_attempts WHERE ip_address=? AND attempted_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)'
        );
        $attempts->execute([$ipAddress]);

        if ((int)$attempts->fetchColumn() >= 5) {
            $error = 'Too many registration attempts. Please try again in 15 minutes.';
        } else {
            $recordAttempt = $pdo->prepare('INSERT INTO registration_attempts (ip_address, attempted_at) VALUES (?, NOW())');
            $recordAttempt->execute([$ipAddress]);

            $honeypot = isset($_POST['website']) && is_string($_POST['website']) ? trim($_POST['website']) : '';
            $password = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';
            $confirm = isset($_POST['confirm_password']) && is_string($_POST['confirm_password']) ? $_POST['confirm_password'] : '';
            $employeeId = $values['employee_id'];
            $fullName = $values['full_name'];
            $department = $values['department'];
            $position = $values['position'];
            $email = $values['email'];
            $phone = $values['phone'];
            $birthday = $values['birthday'];

            if ($honeypot !== '') {
                $error = 'Unable to complete registration. Please try again.';
            } elseif (!preg_match('/^[A-Za-z0-9-]{1,30}$/', $employeeId)) {
                $error = 'Employee ID is required and may contain only letters, numbers, and dashes (up to 30 characters).';
            } elseif ($fullName === '' || strlen($fullName) > 100) {
                $error = 'Full name is required and must be 100 characters or fewer.';
            } elseif ($department === '' || strlen($department) > 100) {
                $error = 'Office/department is required and must be 100 characters or fewer.';
            } elseif ($config['has_position'] && ($position === '' || strlen($position) > 100)) {
                $error = 'Position is required and must be 100 characters or fewer.';
            } elseif (strlen($email) > 150 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $error = 'Enter a valid email address (150 characters or fewer).';
            } elseif ($config['has_phone'] && strlen($phone) > 20) {
                $error = 'Phone number must be 20 characters or fewer.';
            } elseif ($birthday !== '' && !valid_birthday($birthday)) {
                $error = 'Enter a valid birthday that is not in the future.';
            } elseif (!password_meets_policy($type, $password)) {
                $error = password_policy_message($type);
            } elseif ($password !== $confirm) {
                $error = 'The passwords do not match.';
            } else {
                $duplicate = $pdo->prepare(
                    "SELECT employee_id, email FROM {$config['table']}
                     WHERE employee_id=? OR email=? LIMIT 1"
                );
                $duplicate->execute([$employeeId, $email]);
                $existing = $duplicate->fetch();
                if ($existing) {
                    $error = strcasecmp($existing['employee_id'], $employeeId) === 0
                        ? 'That Employee ID is already registered.'
                        : 'That email address is already registered.';
                } else {
                    $setting = $pdo->prepare('SELECT setting_value FROM settings WHERE setting_key=?');
                    $setting->execute([$config['setting_key']]);
                    $autoApprove = $setting->fetchColumn();
                    if (!in_array($autoApprove, ['0', '1', 0, 1], true)) {
                        $error = $config['label'] . ' registration is not configured. Please contact the administrator.';
                    } else {
                        $status = (string)$autoApprove === '1' ? 'active' : 'pending';
                        try {
                            if ($type === 'staff') {
                                $create = $pdo->prepare(
                                    "INSERT INTO staff
                                     (employee_id, full_name, office_department, position, email, phone,
                                      password_hash, status, registered_at, approved_at, birthday, must_change_password)
                                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW(),
                                             CASE WHEN ?='active' THEN NOW() ELSE NULL END, ?, 0)"
                                );
                                $create->execute([
                                    $employeeId,
                                    $fullName,
                                    $department,
                                    $position,
                                    $email,
                                    $phone !== '' ? $phone : null,
                                    password_hash($password, PASSWORD_DEFAULT),
                                    $status,
                                    $status,
                                    $birthday !== '' ? $birthday : null,
                                ]);
                            } else {
                                $create = $pdo->prepare(
                                    "INSERT INTO instructors
                                     (employee_id, full_name, department, email, password_hash, status, registered_at,
                                      approved_at, birthday, must_change_password)
                                     VALUES (?, ?, ?, ?, ?, ?, NOW(), CASE WHEN ?='active' THEN NOW() ELSE NULL END, ?, 0)"
                                );
                                $create->execute([
                                    $employeeId,
                                    $fullName,
                                    $department,
                                    $email,
                                    password_hash($password, PASSWORD_DEFAULT),
                                    $status,
                                    $status,
                                    $birthday,
                                ]);
                            }
                            flash($status === 'active'
                                ? $config['label'] . ' account created. You can sign in now.'
                                : 'Registration submitted. Your account is waiting for admin approval.');
                            redirect('index.php?login_type=' . $type);
                        } catch (PDOException $exception) {
                            if ($exception->getCode() === '23000') {
                                $duplicate->execute([$employeeId, $email]);
                                $existing = $duplicate->fetch();
                                if ($existing) {
                                    $error = strcasecmp($existing['employee_id'], $employeeId) === 0
                                        ? 'That Employee ID is already registered.'
                                        : 'That email address is already registered.';
                                } else {
                                    $error = $config['label'] . ' account could not be created. Please try again.';
                                }
                            } else {
                                error_log('EquipTrack ' . $type . ' registration failed: ' . $exception->getMessage());
                                $error = $config['label'] . ' account could not be created. Please try again.';
                            }
                        }
                    }
                }
            }
        }
    }

    return ['error' => $error, 'values' => $values];
}
