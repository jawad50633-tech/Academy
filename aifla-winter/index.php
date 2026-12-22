<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_login();

// Per-student fixed discounts apply to the course fee only (base course fee: Rs. 8,000).
$pdo->exec("CREATE TABLE IF NOT EXISTS student_course_discounts (
    student_id INT NOT NULL PRIMARY KEY,
    discount_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
    remarks VARCHAR(255) NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    updated_by VARCHAR(120) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Separate per-student fixed discount for the one-time admission fee (Rs. 1,000).
$pdo->exec("CREATE TABLE IF NOT EXISTS student_admission_discounts (
    student_id INT NOT NULL PRIMARY KEY,
    discount_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
    remarks VARCHAR(255) NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    updated_by VARCHAR(120) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

function aifla_admission_discount(PDO $pdo, int $studentId): float {
    $q = $pdo->prepare('SELECT discount_amount FROM student_admission_discounts WHERE student_id=?');
    $q->execute([$studentId]);
    return min(1000.0, max(0.0, (float)($q->fetchColumn() ?: 0)));
}

function aifla_course_discount(PDO $pdo, int $studentId): float {
    $q = $pdo->prepare('SELECT discount_amount FROM student_course_discounts WHERE student_id=?');
    $q->execute([$studentId]);
    return min(8000.0, max(0.0, (float)($q->fetchColumn() ?: 0)));
}

function aifla_student_totals(PDO $pdo, int $studentId): array {
    $totals = student_totals($pdo, $studentId);
