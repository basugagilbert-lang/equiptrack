<?php
function borrower_label($type) {
    $labels = [
        'student' => 'Student',
        'instructor' => 'Instructor',
        'staff' => 'Staff',
    ];
    return $labels[$type] ?? 'Borrower';
}

function get_borrower($type, $id) {
    global $pdo;
    $id = filter_var($id, FILTER_VALIDATE_INT);
    if ($id === false || $id < 1) return null;

    if ($type === 'student') {
        $query = $pdo->prepare(
            'SELECT id, name AS full_name, id_number AS identifier, contact AS email,
                    grade_section AS department, NULL AS position, NULL AS phone
             FROM borrowers WHERE id=? AND type=\'Student\''
        );
    } elseif ($type === 'instructor') {
        $query = $pdo->prepare(
            'SELECT id, full_name, employee_id AS identifier, email, department, NULL AS position, phone
             FROM instructors WHERE id=?'
        );
    } elseif ($type === 'staff') {
        $query = $pdo->prepare(
            'SELECT id, full_name, employee_id AS identifier, email,
                    office_department AS department, position, phone
             FROM staff WHERE id=?'
        );
    } else {
        return null;
    }
    $query->execute([(int)$id]);
    return $query->fetch() ?: null;
}

function get_rules($type) {
    global $pdo;
    if (!in_array($type, ['student', 'instructor', 'staff'], true)) {
        throw new InvalidArgumentException('Unknown borrower type.');
    }
    $query = $pdo->prepare(
        'SELECT borrower_type, max_items_per_request, max_borrow_days, auto_approve
         FROM borrower_rules WHERE borrower_type=?'
    );
    $query->execute([$type]);
    $rules = $query->fetch();
    if (!$rules) throw new RuntimeException('Borrowing rules have not been configured.');
    return $rules;
}
