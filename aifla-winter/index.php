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
    $discount = aifla_course_discount($pdo, $studentId);
    $admissionDiscount = aifla_admission_discount($pdo, $studentId);
    $coursePayable = max(0.0, 8000.0 - $discount);
    $admissionPayable = max(0.0, 1000.0 - $admissionDiscount);
    $coursePaid = (float)($totals['course'] ?? 0);
    $admissionPaid = (float)($totals['admission'] ?? 0);
    $admissionDue = max(0.0, $admissionPayable - $admissionPaid);
    $courseDue = max(0.0, $coursePayable - $coursePaid);
    $totals['course_discount'] = $discount;
    $totals['admission_discount'] = $admissionDiscount;
    $totals['admission_payable'] = $admissionPayable;
    $totals['course_payable'] = $coursePayable;
    $totals['total_payable'] = $admissionPayable + $coursePayable;
    $totals['admission_due'] = $admissionDue;
    $totals['course_due'] = $courseDue;
    $totals['balance'] = $admissionDue + $courseDue;
    return $totals;
}

$page = $_GET['page'] ?? 'dashboard';
$allowed = ['dashboard','students','admission','student','collect','receipts','receipt','reports','settings','edit_fee'];
if (!in_array($page, $allowed, true)) $page = 'dashboard';

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'save_student') {
            $id = (int)($_POST['id'] ?? 0);
            $name = trim($_POST['student_name'] ?? '');
            $father = trim($_POST['father_name'] ?? '');
            $phone = trim($_POST['phone'] ?? '');
            $adate = $_POST['admission_date'] ?? date('Y-m-d');

            if ($name === '' || $father === '' || $phone === '') {
                throw new RuntimeException('Student name, father name and contact number are required.');
            }

            $data = [
                $name, $father, $_POST['gender'] ?? null, ($_POST['dob'] ?? '') ?: null,
                $phone, trim($_POST['whatsapp'] ?? ''), trim($_POST['email'] ?? ''),
                trim($_POST['qualification'] ?? ''), trim($_POST['institute'] ?? ''),
                trim($_POST['address'] ?? ''), $adate
            ];

            if ($id) {
                $data[] = $id;
                $q = $pdo->prepare("UPDATE students SET student_name=?,father_name=?,gender=?,dob=?,phone=?,whatsapp=?,email=?,qualification=?,institute=?,address=?,admission_date=? WHERE id=?");
                $q->execute($data);
                log_activity($pdo, 'Student updated', "Student ID $id");
                redirect_page('student', ['id' => $id]);
            }

            $pdo->beginTransaction();
            $q = $pdo->prepare("INSERT INTO students(registration_no,student_name,father_name,gender,dob,phone,whatsapp,email,qualification,institute,address,admission_date) VALUES('PENDING',?,?,?,?,?,?,?,?,?,?,?)");
            $q->execute($data);
            $id = (int)$pdo->lastInsertId();
            $reg = 'AIFLA-WC-' . date('Y') . '-' . str_pad((string)$id, 4, '0', STR_PAD_LEFT);
            $pdo->prepare("UPDATE students SET registration_no=? WHERE id=?")->execute([$reg, $id]);
            $pdo->commit();
            log_activity($pdo, 'Student admitted', $reg);
            redirect_page('student', ['id' => $id]);
        }

        if ($action === 'save_course_discount') {
            $sid = (int)($_POST['student_id'] ?? 0);
            $discount = (float)($_POST['discount_amount'] ?? 0);
            $remarks = trim($_POST['discount_remarks'] ?? '');
            if ($sid <= 0) throw new RuntimeException('Invalid student.');
            if ($discount < 0 || $discount > 8000) {
                throw new RuntimeException('Course discount must be between Rs. 0 and Rs. 8,000.');
            }
            $q = $pdo->prepare('SELECT id FROM students WHERE id=?');
            $q->execute([$sid]);
            if (!$q->fetch()) throw new RuntimeException('Student not found.');

            if ($discount <= 0) {
                $pdo->prepare('DELETE FROM student_course_discounts WHERE student_id=?')->execute([$sid]);
            } else {
                $q = $pdo->prepare("INSERT INTO student_course_discounts(student_id,discount_amount,remarks,updated_by)
                    VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE discount_amount=VALUES(discount_amount),
                    remarks=VALUES(remarks),updated_by=VALUES(updated_by)");
                $q->execute([$sid, $discount, $remarks, $_SESSION['admin_name'] ?? 'Administrator']);
            }
            log_activity($pdo, 'Course discount updated', 'Student ID ' . $sid . ' / ' . money($discount));
            redirect_page('student', ['id' => $sid]);
        }

        if ($action === 'save_admission_discount') {
            $sid = (int)($_POST['student_id'] ?? 0);
            $discount = (float)($_POST['discount_amount'] ?? 0);
            $remarks = trim($_POST['discount_remarks'] ?? '');
            if ($sid <= 0) throw new RuntimeException('Invalid student.');
            if ($discount < 0 || $discount > 1000) {
                throw new RuntimeException('Admission discount must be between Rs. 0 and Rs. 1,000.');
            }
            $q = $pdo->prepare('SELECT id FROM students WHERE id=? AND active=1');
            $q->execute([$sid]);
            if (!$q->fetch()) throw new RuntimeException('Active student not found.');
            if ($discount <= 0) {
                $pdo->prepare('DELETE FROM student_admission_discounts WHERE student_id=?')->execute([$sid]);
            } else {
                $q = $pdo->prepare("INSERT INTO student_admission_discounts(student_id,discount_amount,remarks,updated_by)
                    VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE discount_amount=VALUES(discount_amount),
                    remarks=VALUES(remarks),updated_by=VALUES(updated_by)");
                $q->execute([$sid, $discount, $remarks, $_SESSION['admin_name'] ?? 'Administrator']);
            }
            log_activity($pdo, 'Admission discount updated', 'Student ID ' . $sid . ' / ' . money($discount));
            redirect_page('student', ['id' => $sid]);
        }

        // Soft-delete a student: preserve their fee transactions and receipts for audit/history.
        if ($action === 'delete_student') {
            $sid = (int)($_POST['student_id'] ?? 0);
            if ($sid <= 0) throw new RuntimeException('Invalid student.');
            $q = $pdo->prepare('UPDATE students SET active=0 WHERE id=? AND active=1');
            $q->execute([$sid]);
            if ($q->rowCount() !== 1) throw new RuntimeException('Student not found or already deleted.');
            log_activity($pdo, 'Student archived', 'Student ID ' . $sid . ' (fee history retained)');
            redirect_page('students');
        }

        if ($action === 'collect_fee') {
            $sid = (int)($_POST['student_id'] ?? 0);
            $category = $_POST['fee_category'] ?? '';
            $amount = (float)($_POST['amount'] ?? 0);

            if (!in_array($category, ['admission','course'], true) || $amount <= 0) {
                throw new RuntimeException('Select a fee category and enter a valid amount.');
            }

            $pdo->beginTransaction();
            $q = $pdo->prepare("SELECT id FROM students WHERE id=? FOR UPDATE");
            $q->execute([$sid]);
            if (!$q->fetch()) throw new RuntimeException('Student not found.');

            $tot = aifla_student_totals($pdo, $sid);
            $due = $category === 'admission' ? $tot['admission_due'] : $tot['course_due'];
            if ($amount > $due + 0.001) {
                throw new RuntimeException('Payment exceeds the outstanding amount for this category (' . money($due) . ').');
            }

            $receipt = 'AIFLA-WC-R' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
            $q = $pdo->prepare("INSERT INTO fee_transactions(receipt_no,student_id,fee_category,amount,payment_date,payment_method,transaction_reference,remarks,collected_by) VALUES(?,?,?,?,?,?,?,?,?)");
            $q->execute([
                $receipt, $sid, $category, $amount, $_POST['payment_date'] ?? date('Y-m-d'),
                $_POST['payment_method'] ?? 'Cash', trim($_POST['transaction_reference'] ?? ''),
                trim($_POST['remarks'] ?? ''), $_SESSION['admin_name'] ?? 'Administrator'
            ]);
            $tid = (int)$pdo->lastInsertId();
            $pdo->commit();
            log_activity($pdo, 'Fee collected', $receipt . ' ' . money($amount));
            redirect_page('receipt', ['id' => $tid]);
        }

        /*
         * Edit an existing valid payment.
         * The amount is checked against the remaining balance of the selected category,
         * excluding the transaction currently being edited.
         */
        if ($action === 'save_fee_edit') {
            $tid = (int)($_POST['transaction_id'] ?? 0);
            $category = $_POST['fee_category'] ?? '';
            $amount = (float)($_POST['amount'] ?? 0);
            $date = $_POST['payment_date'] ?? '';
            $method = $_POST['payment_method'] ?? 'Cash';
            $reference = trim($_POST['transaction_reference'] ?? '');
            $remarks = trim($_POST['remarks'] ?? '');

            if ($tid <= 0) throw new RuntimeException('Invalid transaction.');
            if (!in_array($category, ['admission','course'], true) || $amount <= 0) {
                throw new RuntimeException('Select a valid fee category and enter a valid amount.');
            }
            if (!in_array($method, ['Cash','Bank Transfer','Easypaisa','NayaPay','Other'], true)) {
                throw new RuntimeException('Invalid payment method.');
            }

            $dateObj = DateTime::createFromFormat('!Y-m-d', $date);
            if (!$dateObj || $dateObj->format('Y-m-d') !== $date) {
                throw new RuntimeException('Invalid payment date.');
            }

            $pdo->beginTransaction();

            $q = $pdo->prepare("SELECT * FROM fee_transactions WHERE id=? FOR UPDATE");
            $q->execute([$tid]);
            $transaction = $q->fetch();

            if (!$transaction || $transaction['status'] !== 'valid') {
                throw new RuntimeException('Transaction not found or already voided.');
            }

            $sid = (int)$transaction['student_id'];

            $q = $pdo->prepare("SELECT id FROM students WHERE id=? FOR UPDATE");
            $q->execute([$sid]);
            if (!$q->fetch()) throw new RuntimeException('Student not found.');

            $editTotals = aifla_student_totals($pdo, $sid);
            $categoryLimit = $category === 'admission' ? $editTotals['admission_payable'] : $editTotals['course_payable'];

            $q = $pdo->prepare("
                SELECT COALESCE(SUM(amount),0)
                FROM fee_transactions
                WHERE student_id=? AND fee_category=? AND status='valid' AND id<>?
            ");
            $q->execute([$sid, $category, $tid]);
            $alreadyPaid = (float)$q->fetchColumn();
            $available = $categoryLimit - $alreadyPaid;

            if ($amount > $available + 0.001) {
                throw new RuntimeException(
                    'Payment exceeds the remaining balance for this category (' . money(max(0, $available)) . ').'
                );
            }

            $q = $pdo->prepare("
                UPDATE fee_transactions
                SET fee_category=?, amount=?, payment_date=?, payment_method=?,
                    transaction_reference=?, remarks=?
                WHERE id=? AND status='valid'
            ");
            $q->execute([$category, $amount, $date, $method, $reference, $remarks, $tid]);

            $pdo->commit();
            log_activity($pdo, 'Fee transaction edited', "Transaction ID $tid / " . money($amount));
            redirect_page('receipt', ['id' => $tid]);
        }

        // Soft-delete: retain the financial record but exclude it from totals and reports.
        if ($action === 'void_transaction') {
            $tid = (int)($_POST['transaction_id'] ?? 0);
            if ($tid <= 0) throw new RuntimeException('Invalid transaction.');

            $q = $pdo->prepare("UPDATE fee_transactions SET status='void' WHERE id=? AND status='valid'");
            $q->execute([$tid]);

            if ($q->rowCount() !== 1) {
                throw new RuntimeException('Transaction not found or already voided.');
            }

            log_activity($pdo, 'Transaction voided', "Transaction ID $tid");
            redirect_page('receipts');
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $error = $e->getMessage();
    }
}

function page_header(string $title, string $active): void {
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?=h($title)?> | AIFLA Winter</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link rel="stylesheet" href="assets/style.css">
</head>
<body>
<aside class="sidebar">
    <div class="side-brand"><div class="brand-mark smallmark">A</div><div><b>AIFLA</b><small>WINTER PORTAL</small></div></div>
    <div class="nav-label">DASHBOARD</div>
    <a class="<?=$active==='dashboard'?'active':''?>" href="index.php"><i class="bi bi-grid"></i> Overview</a>
    <div class="nav-label">ADMISSIONS</div>
    <a class="<?=$active==='admission'?'active':''?>" href="index.php?page=admission"><i class="bi bi-person-plus"></i> Register Student</a>
    <a class="<?=$active==='students'?'active':''?>" href="index.php?page=students"><i class="bi bi-people"></i> Manage Students</a>
    <div class="nav-label">FEE MANAGEMENT</div>
    <a class="<?=$active==='collect'?'active':''?>" href="index.php?page=collect"><i class="bi bi-cash-stack"></i> Collect Fee</a>
    <a class="<?=$active==='receipts'?'active':''?>" href="index.php?page=receipts"><i class="bi bi-receipt"></i> Receipt Management</a>
    <div class="nav-label">REPORTS</div>
    <a class="<?=$active==='reports'?'active':''?>" href="index.php?page=reports"><i class="bi bi-bar-chart"></i> Financial Reports</a>
    <div class="nav-label">SYSTEM</div>
    <a class="<?=$active==='settings'?'active':''?>" href="index.php?page=settings"><i class="bi bi-gear"></i> Settings</a>
    <a href="logout.php"><i class="bi bi-box-arrow-right"></i> Logout</a>
</aside>
<main class="main">
<header class="topbar">
    <div><span class="eyebrow">AI FUTURE LEADERS ACADEMY</span><h2><?=h($title)?></h2></div>
    <div class="user-pill"><i class="bi bi-person-circle"></i> <?=h($_SESSION['admin_name']??'Administrator')?></div>
</header>
<section class="content">
<?php
}

function page_footer(): void {
?>
</section>
<footer class="footer">© <?=date('Y')?> AI FUTURE LEADERS ACADEMY · Winter Classes</footer>
</main>
</body>
</html>
<?php
}

function alert_messages(string $error, string $success = ''): void {
    if ($error) echo '<div class="alert danger">' . h($error) . '</div>';
    if ($success) echo '<div class="alert success">' . h($success) . '</div>';
}

function student_row(PDO $pdo, array $s): void {
    $t = aifla_student_totals($pdo, (int)$s['id']);
?>
<tr>
    <td><b><?=h($s['registration_no'])?></b></td>
    <td><?=h($s['student_name'])?><small class="table-sub"><?=h($s['father_name'])?></small></td>
    <td><?=h($s['phone'])?></td>
    <td><?=h($s['admission_date'])?></td>
    <td><?=money($t['paid'])?></td>
    <td><?=money($t['balance'])?></td>
    <td><span class="status <?=strtolower(str_replace(' ','-',status_label($t)))?>"><?=h(status_label($t))?></span></td>
    <td class="actions">
        <a class="btn tiny" href="index.php?page=student&id=<?=$s['id']?>">View</a>
        <a class="btn tiny primary" href="index.php?page=collect&student_id=<?=$s['id']?>">Collect</a>
        <form method="post" style="display:inline" onsubmit="return confirm('Archive this student? Their fee transactions and receipts will be preserved, but the student will be removed from active lists.');">
            <?=csrf_field()?>
            <input type="hidden" name="action" value="delete_student">
            <input type="hidden" name="student_id" value="<?=$s['id']?>">
            <button class="btn tiny danger" type="submit">Delete</button>
        </form>
    </td>
</tr>
<?php
}

/* PRINT RECEIPT */
if ($page === 'receipt') {
    $tid = (int)($_GET['id'] ?? 0);
    $q = $pdo->prepare("SELECT t.*,s.registration_no,s.student_name,s.father_name,s.phone FROM fee_transactions t JOIN students s ON s.id=t.student_id WHERE t.id=?");
    $q->execute([$tid]);
    $r = $q->fetch();

    if (!$r) {
        page_header('Receipt not found', 'receipts');
        echo '<div class="alert danger">Receipt not found.</div><a href="index.php?page=receipts">Back</a>';
        page_footer();
        exit;
    }

    $t = aifla_student_totals($pdo, (int)$r['student_id']);
    $cat = $r['fee_category'];
    $categoryTotal = $cat === 'admission' ? $t['admission_payable'] : $t['course_payable'];
    $paidBefore = max(0, $categoryTotal - ($cat === 'admission' ? $t['admission_due'] : $t['course_due']) - (float)$r['amount']);
    $due = $t['balance'];
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?=h($r['receipt_no'])?></title>
<link rel="stylesheet" href="assets/style.css">
</head>
<body class="receipt-page">
<div class="receipt-toolbar">
    <a class="btn" href="index.php?page=student&id=<?=$r['student_id']?>">← Student Ledger</a>
    <button class="btn primary" onclick="window.print()"><i class="bi bi-printer"></i> Print Three Copies</button>
</div>
<div class="paper">
<div class="copies">
<?php foreach (['OFFICE COPY','TEACHER COPY','STUDENT COPY'] as $copy): ?>
<article class="receipt-copy">
    <header class="receipt-head">
        <strong>AI FUTURE LEADERS ACADEMY</strong>
        <span>WINTER CLASSES</span>
        <b>ADMISSION & FEE RECEIPT</b>
    </header>
    <div class="copy-label"><?=h($copy)?></div>
    <div class="receipt-meta">
        <span>Receipt No.</span><b><?=h($r['receipt_no'])?></b>
        <span>Date</span><b><?=h($r['payment_date'])?></b>
    </div>
    <div class="receipt-fields">
        <div><small>Registration No.</small><b><?=h($r['registration_no'])?></b></div>
        <div><small>Student Name</small><b><?=h($r['student_name'])?></b></div>
        <div><small>Father's Name</small><b><?=h($r['father_name'])?></b></div>
        <div><small>Contact</small><b><?=h($r['phone'])?></b></div>
        <div><small>Fee Category</small><b><?=h(ucfirst($cat))?> Fee</b></div>
        <div><small>Payment Method</small><b><?=h($r['payment_method'])?></b></div>
    </div>
    <div class="amount-panel">
        <small>CURRENT PAYMENT</small>
        <strong><?=money($r['amount'])?></strong>
        <span><?=h(amount_words((float)$r['amount']))?></span>
    </div>
    <div class="receipt-totals">
        <div><span>Total payable</span><b><?=money($t['total_payable'])?></b></div>
        <?php if ($t['admission_discount'] > 0): ?><div><span>Admission discount</span><b><?=money($t['admission_discount'])?></b></div><?php endif; ?>
        <?php if ($t['course_discount'] > 0): ?><div><span>Course discount</span><b><?=money($t['course_discount'])?></b></div><?php endif; ?>
        <div><span>Previously paid (category)</span><b><?=money($paidBefore)?></b></div>
        <div><span>Current payment</span><b><?=money($r['amount'])?></b></div>
        <div><span>Overall remaining</span><b><?=money($due)?></b></div>
    </div>
    <?php if ($r['transaction_reference']): ?>
        <p class="receipt-ref">Ref: <?=h($r['transaction_reference'])?></p>
    <?php endif; ?>
    <div class="receipt-sign">
        <div><span>________________</span><small>Authorized Signature</small></div>
        <div class="stamp">ACADEMY STAMP</div>
    </div>
    <div class="receipt-foot">Thank you · Keep this receipt for your records</div>
    <?php if ($r['status'] !== 'valid'): ?><p class="alert danger">VOID TRANSACTION — NOT VALID FOR PAYMENT</p><?php endif; ?>
</article>
<?php endforeach; ?>
</div>
</div>
</body>
</html>
<?php
    exit;
}

$titleMap = [
    'dashboard'=>'Dashboard Overview',
    'students'=>'Manage Students',
    'admission'=>'Register Student',
    'student'=>'Student Fee Ledger',
    'collect'=>'Fee Collection',
    'receipts'=>'Receipt Management',
    'reports'=>'Financial Reports',
    'settings'=>'Settings',
    'edit_fee'=>'Edit Fee Transaction'
];

page_header($titleMap[$page] ?? 'Dashboard', $page);
alert_messages($error);

/* DASHBOARD */
if ($page === 'dashboard') {
    $count = (int)$pdo->query("SELECT COUNT(*) FROM students WHERE active=1")->fetchColumn();
    $rev = (float)$pdo->query("SELECT COALESCE(SUM(amount),0) FROM fee_transactions WHERE status='valid'")->fetchColumn();
    $adm = (float)$pdo->query("SELECT COALESCE(SUM(amount),0) FROM fee_transactions WHERE status='valid' AND fee_category='admission'")->fetchColumn();
    $course = (float)$pdo->query("SELECT COALESCE(SUM(amount),0) FROM fee_transactions WHERE status='valid' AND fee_category='course'")->fetchColumn();
    $students = $pdo->query("SELECT * FROM students WHERE active=1 ORDER BY id DESC LIMIT 8")->fetchAll();

    $outstanding = 0;
    $fully = $partial = $unpaid = 0;
    foreach ($pdo->query("SELECT id FROM students WHERE active=1") as $x) {
        $t = aifla_student_totals($pdo, (int)$x['id']);
        $outstanding += $t['balance'];
        $st = status_label($t);
        if ($st === 'Fully Paid') $fully++;
        elseif ($st === 'Partially Paid') $partial++;
        else $unpaid++;
    }
?>
<div class="welcome-row">
    <div>
        <p class="eyebrow">WINTER CLASSES · TWO-MONTH PROGRAM</p>
        <h1>Welcome back, <?=h($_SESSION['admin_name']??'Admin')?>.</h1>
        <p class="muted">Admissions, collections and student balances at a glance.</p>
    </div>
    <a class="btn primary" href="index.php?page=admission"><i class="bi bi-plus-lg"></i> Register Student</a>
</div>
<div class="stats-grid">
    <div class="stat-card"><span>Total Students</span><strong><?=$count?></strong><i class="bi bi-people"></i></div>
    <div class="stat-card"><span>Total Revenue</span><strong><?=money($rev)?></strong><i class="bi bi-wallet2"></i></div>
    <div class="stat-card"><span>Admission Collection</span><strong><?=money($adm)?></strong><i class="bi bi-person-check"></i></div>
    <div class="stat-card"><span>Course Collection</span><strong><?=money($course)?></strong><i class="bi bi-mortarboard"></i></div>
    <div class="stat-card"><span>Outstanding Balance</span><strong><?=money($outstanding)?></strong><i class="bi bi-hourglass-split"></i></div>
    <div class="stat-card"><span>Fully Paid</span><strong><?=$fully?></strong><i class="bi bi-check-circle"></i></div>
    <div class="stat-card"><span>Partially Paid</span><strong><?=$partial?></strong><i class="bi bi-clock-history"></i></div>
    <div class="stat-card"><span>Unpaid</span><strong><?=$unpaid?></strong><i class="bi bi-exclamation-circle"></i></div>
</div>
<div class="panel">
    <div class="panel-head"><h3>Recent Admissions</h3><a href="index.php?page=students">View all students →</a></div>
    <div class="table-wrap">
    <table>
        <thead><tr><th>Registration / Student</th><th>Contact</th><th>Admission Date</th><th>Total Paid</th><th>Balance</th><th>Status</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach ($students as $s) student_row($pdo, $s); ?>
        <?php if (!$students) echo '<tr><td colspan="8" class="empty">No students registered yet.</td></tr>'; ?>
        </tbody>
    </table>
    </div>
</div>
<?php
}

/* ADMISSION AND STUDENT LEDGER */
if ($page === 'admission' || $page === 'student') {
    $edit = null;
    $sid = (int)($_GET['id'] ?? 0);

    if ($page === 'student' && $sid) {
        $q = $pdo->prepare("SELECT * FROM students WHERE id=?");
        $q->execute([$sid]);
        $edit = $q->fetch();
    }

    if ($page === 'admission' || isset($_GET['edit'])) {
        if (isset($_GET['edit']) && $sid) {
            $q = $pdo->prepare("SELECT * FROM students WHERE id=?");
            $q->execute([$sid]);
            $edit = $q->fetch();
        }
?>
<div class="panel form-panel">
    <div class="panel-head"><h3><?=$edit?'Edit Student':'New Student Admission'?></h3><span class="tag">Total fee: Rs. 9,000</span></div>
    <form method="post" class="form-grid">
        <?=csrf_field()?>
        <input type="hidden" name="action" value="save_student">
        <input type="hidden" name="id" value="<?=h($edit['id']??'')?>">
        <?php
        $fields = [
            ['student_name','Student Full Name','text',true],
            ['father_name',"Father's Name",'text',true],
            ['gender','Gender','select',false],
            ['dob','Date of Birth','date',false],
            ['phone','Contact Number','text',true],
            ['whatsapp','WhatsApp Number','text',false],
            ['email','Email Address','email',false],
            ['qualification','Educational Qualification','text',false],
            ['institute','School / College / Institute','text',false],
            ['admission_date','Admission Date','date',true]
        ];
        foreach ($fields as [$key,$label,$type,$req]):
        ?>
        <div class="field">
            <label><?=h($label)?></label>
            <?php if ($type === 'select'): ?>
                <select name="<?=$key?>">
                    <option value="">Select</option>
                    <?php foreach (['Male','Female','Other'] as $v): ?>
                        <option <?=($edit[$key]??'')===$v?'selected':''?>><?=$v?></option>
                    <?php endforeach; ?>
                </select>
            <?php else: ?>
                <input type="<?=$type?>" name="<?=$key?>" value="<?=h($edit[$key]??($key==='admission_date'?date('Y-m-d'):''))?>" <?=$req?'required':''?>>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
        <div class="field span2"><label>Complete Address</label><textarea name="address" rows="3"><?=h($edit['address']??'')?></textarea></div>
        <div class="field span2">
            <button class="btn primary"><?=$edit?'Save Changes':'Complete Admission'?></button>
            <a class="btn" href="index.php?page=students">Cancel</a>
        </div>
    </form>
</div>
<?php
    } elseif ($edit) {
        $t = aifla_student_totals($pdo, $sid);
        $q = $pdo->prepare("SELECT * FROM fee_transactions WHERE student_id=? ORDER BY payment_date DESC,id DESC");
        $q->execute([$sid]);
        $tx = $q->fetchAll();
?>
<div class="student-head panel">
    <div>
        <p class="eyebrow"><?=h($edit['registration_no'])?></p>
        <h1><?=h($edit['student_name'])?></h1>
        <p class="muted"><?=h($edit['father_name'])?> · <?=h($edit['phone'])?></p>
    </div>
    <div>
        <a class="btn" href="index.php?page=admission&id=<?=$sid?>&edit=1">Edit Student</a>
        <a class="btn primary" href="index.php?page=collect&student_id=<?=$sid?>">Collect Fee</a>
    </div>
</div>
<div class="stats-grid three">
    <div class="stat-card"><span>Total Payable</span><strong><?=money($t['total_payable'])?></strong></div>
    <div class="stat-card"><span>Total Paid</span><strong><?=money($t['paid'])?></strong></div>
    <div class="stat-card"><span>Remaining</span><strong><?=money($t['balance'])?></strong></div>
</div>
<div class="panel">
    <div class="panel-head"><h3>Fee Breakdown</h3><span class="status"><?=h(status_label($t))?></span></div>
    <div class="fee-breakdown">
        <div><span>Admission Fee</span><b><?=money($t['admission_payable'])?></b><?php if ($t['admission_discount'] > 0): ?><small>Original Rs. 1,000 · Discount <?=money($t['admission_discount'])?></small><?php endif; ?><small>Paid <?=money($t['admission'])?> · Due <?=money($t['admission_due'])?></small></div>
        <div><span>Course Fee (2 Months)</span><b><?=money($t['course_payable'])?></b><?php if ($t['course_discount'] > 0): ?><small>Original Rs. 8,000 · Discount <?=money($t['course_discount'])?></small><?php endif; ?><small>Paid <?=money($t['course'])?> · Due <?=money($t['course_due'])?></small></div>
    </div>
</div>
<div class="panel form-panel">
    <div class="panel-head"><h3>Admission Fee Discount</h3><span class="tag">Fixed amount</span></div>
    <p class="muted small">This discount applies only to the one-time Rs. 1,000 admission fee. Enter Rs. 1,000 to make admission free.</p>
    <form method="post" class="form-grid">
        <?=csrf_field()?>
        <input type="hidden" name="action" value="save_admission_discount">
        <input type="hidden" name="student_id" value="<?=$sid?>">
        <div class="field"><label>Discount Amount (Rs.)</label><input type="number" name="discount_amount" min="0" max="1000" step="1" value="<?=h($t['admission_discount'])?>" required><small>0 = no discount · 1,000 = free admission.</small></div>
        <div class="field"><label>Remarks (optional)</label><input name="discount_remarks" maxlength="255" placeholder="e.g. Full admission waiver"></div>
        <div class="field span2"><button class="btn primary" type="submit">Save Admission Discount</button></div>
    </form>
</div>
<div class="panel form-panel">
    <div class="panel-head"><h3>Course Fee Discount</h3><span class="tag">Fixed amount</span></div>
    <p class="muted small">This discount applies only to the Rs. 8,000 course fee. Admission discount is managed separately above.</p>
    <form method="post" class="form-grid">
        <?=csrf_field()?>
        <input type="hidden" name="action" value="save_course_discount">
        <input type="hidden" name="student_id" value="<?=$sid?>">
        <div class="field"><label>Discount Amount (Rs.)</label><input type="number" name="discount_amount" min="0" max="8000" step="1" value="<?=h($t['course_discount'])?>" required><small>Enter 0 to remove the discount. Maximum Rs. 8,000.</small></div>
        <div class="field"><label>Remarks (optional)</label><input name="discount_remarks" maxlength="255" placeholder="e.g. Scholarship / special concession"></div>
        <div class="field span2"><button class="btn primary" type="submit">Save Course Discount</button></div>
    </form>
</div>
<div class="panel">
    <div class="panel-head"><h3>Payment Ledger</h3></div>
    <div class="table-wrap">
    <table>
        <thead><tr><th>Receipt</th><th>Date</th><th>Category</th><th>Amount</th><th>Method</th><th>Status</th><th>Action</th></tr></thead>
        <tbody>
        <?php foreach ($tx as $x): ?>
        <tr>
            <td><?=h($x['receipt_no'])?></td>
            <td><?=h($x['payment_date'])?></td>
            <td><?=h(ucfirst($x['fee_category']))?></td>
            <td><?=money($x['amount'])?></td>
            <td><?=h($x['payment_method'])?></td>
            <td><span class="status"><?=h($x['status'])?></span></td>
            <td class="actions">
                <a class="btn tiny" href="index.php?page=receipt&id=<?=$x['id']?>">View</a>
                <?php if ($x['status'] === 'valid'): ?>
                    <a class="btn tiny primary" href="index.php?page=edit_fee&id=<?=$x['id']?>">Edit</a>
                    <form method="post" style="display:inline" onsubmit="return confirm('Delete this payment? It will be voided and excluded from the student balance and reports.');">
                        <?=csrf_field()?>
                        <input type="hidden" name="action" value="void_transaction">
                        <input type="hidden" name="transaction_id" value="<?=$x['id']?>">
                        <button class="btn tiny danger" type="submit">Delete</button>
                    </form>
                <?php endif; ?>
            </td>
        </tr>
        <?php endforeach; ?>
        <?php if (!$tx) echo '<tr><td colspan="7" class="empty">No payments recorded.</td></tr>'; ?>
        </tbody>
    </table>
    </div>
</div>
<?php
    } else {
        echo '<div class="alert danger">Student not found.</div>';
    }
}


/* MANAGE STUDENTS */
if ($page === 'students') {

    // Search and filter inputs
    $search = trim($_GET['q'] ?? '');
    $statusFilter = $_GET['status'] ?? 'all';

    $allowedStatuses = [
        'all',
        'fully_paid',
        'partially_paid',
        'unpaid'
    ];

    if (!in_array($statusFilter, $allowedStatuses, true)) {
        $statusFilter = 'all';
    }

    // Build student query
    $sql = "SELECT * FROM students WHERE active=1";
    $args = [];

    // Search by name, father name, registration or phone
    if ($search !== '') {
        $sql .= " AND (
            student_name LIKE ?
            OR father_name LIKE ?
            OR registration_no LIKE ?
            OR phone LIKE ?
        )";

        $like = "%$search%";
        $args = [$like, $like, $like, $like];
    }

    $sql .= " ORDER BY id DESC";

    $q = $pdo->prepare($sql);
    $q->execute($args);
    $allRows = $q->fetchAll();

    // Apply dynamic payment status filtering
    // Uses existing discount-aware student totals.
    $filteredRows = [];

    foreach ($allRows as $student) {

        $totals = aifla_student_totals(
            $pdo,
            (int)$student['id']
        );

        $studentStatus = status_label($totals);

        $matchesStatus = false;

        switch ($statusFilter) {

            case 'fully_paid':
                $matchesStatus = ($studentStatus === 'Fully Paid');
                break;

            case 'partially_paid':
                $matchesStatus = ($studentStatus === 'Partially Paid');
                break;

            case 'unpaid':
                $matchesStatus = ($studentStatus === 'Unpaid');
                break;

            default:
                $matchesStatus = true;
                break;
        }

        if ($matchesStatus) {
            $filteredRows[] = $student;
        }
    }

    // Pagination after filtering
    $totalRows = count($filteredRows);

    $perPage = 20;

    $totalPages = max(
        1,
        (int)ceil($totalRows / $perPage)
    );

    $currentPage = max(
        1,
        min((int)($_GET['p'] ?? 1), $totalPages)
    );

    $offset = ($currentPage - 1) * $perPage;

    $rows = array_slice(
        $filteredRows,
        $offset,
        $perPage
    );

    // Calculate summary counts for the current search results
    $fullyPaidCount = 0;
    $partiallyPaidCount = 0;
    $unpaidCount = 0;

    foreach ($allRows as $student) {

        $totals = aifla_student_totals(
            $pdo,
            (int)$student['id']
        );

        $studentStatus = status_label($totals);

        if ($studentStatus === 'Fully Paid') {
            $fullyPaidCount++;
        } elseif ($studentStatus === 'Partially Paid') {
            $partiallyPaidCount++;
        } else {
            $unpaidCount++;
        }
    }
?>

<div class="panel">

    <div class="panel-head">
        <div>
            <h3>Registered Students</h3>
            <p class="muted small">
                Manage admissions and track student fee payments.
            </p>
        </div>

        <a class="btn primary" href="index.php?page=admission">
            <i class="bi bi-plus-lg"></i>
            Register Student
        </a>
    </div>

    <!-- Payment Status Summary -->
    <div class="stats-grid three">

        <div class="stat-card">
            <span>Fully Paid</span>
            <strong><?=$fullyPaidCount?></strong>
            <i class="bi bi-check-circle"></i>
        </div>

        <div class="stat-card">
            <span>Partially Paid</span>
            <strong><?=$partiallyPaidCount?></strong>
            <i class="bi bi-clock-history"></i>
        </div>

        <div class="stat-card">
            <span>Unpaid</span>
            <strong><?=$unpaidCount?></strong>
            <i class="bi bi-exclamation-circle"></i>
        </div>

    </div>

    <!-- Search and Filter -->
    <form method="GET" class="searchbar">

        <input
            type="hidden"
            name="page"
            value="students"
        >

        <input
            type="text"
            name="q"
            value="<?=h($search)?>"
            placeholder="Search name, father, registration or phone"
        >

        <select name="status">

            <option value="all"
                <?=$statusFilter === 'all' ? 'selected' : ''?>>
                All Students
            </option>

            <option value="fully_paid"
                <?=$statusFilter === 'fully_paid' ? 'selected' : ''?>>
                Fully Paid
            </option>

            <option value="partially_paid"
                <?=$statusFilter === 'partially_paid' ? 'selected' : ''?>>
                Partially Paid
            </option>

            <option value="unpaid"
                <?=$statusFilter === 'unpaid' ? 'selected' : ''?>>
                Unpaid
            </option>

        </select>

        <button class="btn primary" type="submit">
            <i class="bi bi-funnel"></i>
            Apply Filter
        </button>

        <a href="index.php?page=students" class="btn">
            <i class="bi bi-arrow-counterclockwise"></i>
            Reset
        </a>

    </form>

    <!-- Results Information -->
    <div class="panel-head">

        <span class="muted small">
            Showing <?=count($rows)?> of <?=$totalRows?> students
        </span>

        <span class="tag">
            Page <?=$currentPage?> of <?=$totalPages?>
        </span>

    </div>

    <!-- Students Table -->
    <div class="table-wrap">

        <table>

            <thead>
                <tr>
                    <th>Registration</th>
                    <th>Student</th>
                    <th>Contact</th>
                    <th>Admission</th>
                    <th>Total Paid</th>
                    <th>Balance</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>

            <tbody>

                <?php foreach ($rows as $s): ?>

                    <?php student_row($pdo, $s); ?>

                <?php endforeach; ?>

                <?php if (!$rows): ?>

                    <tr>
                        <td colspan="8" class="empty">
                            <i class="bi bi-search"></i>
                            <br>
                            No students found matching your search or filter.
                        </td>
                    </tr>

                <?php endif; ?>

            </tbody>

        </table>

    </div>

    <!-- Pagination -->
    <?php if ($totalPages > 1): ?>

        <div class="pagination">

            <?php if ($currentPage > 1): ?>

                <a class="btn tiny"
                   href="index.php?page=students&q=<?=urlencode($search)?>&status=<?=urlencode($statusFilter)?>&p=<?=$currentPage - 1?>">
                    <i class="bi bi-chevron-left"></i>
                    Previous
                </a>

            <?php endif; ?>

            <?php for ($pg = 1; $pg <= $totalPages; $pg++): ?>

                <a
                    class="btn tiny <?=$pg === $currentPage ? 'primary' : ''?>"
                    href="index.php?page=students&q=<?=urlencode($search)?>&status=<?=urlencode($statusFilter)?>&p=<?=$pg?>"
                >
                    <?=$pg?>
                </a>

            <?php endfor; ?>

            <?php if ($currentPage < $totalPages): ?>

                <a class="btn tiny"
                   href="index.php?page=students&q=<?=urlencode($search)?>&status=<?=urlencode($statusFilter)?>&p=<?=$currentPage + 1?>">
                    Next
                    <i class="bi bi-chevron-right"></i>
                </a>

            <?php endif; ?>

        </div>

    <?php endif; ?>

</div>

<?php
}
<?php
}

/* COLLECT FEE */
if ($page === 'collect') {
    $sid = (int)($_GET['student_id'] ?? 0);
    $students = $pdo->query("SELECT id,registration_no,student_name FROM students WHERE active=1 ORDER BY student_name")->fetchAll();
    $selected = null;

    if ($sid) {
        $q = $pdo->prepare("SELECT * FROM students WHERE id=?");
        $q->execute([$sid]);
        $selected = $q->fetch();
    }
?>
<div class="panel form-panel">
    <div class="panel-head"><h3>Collect Student Fee</h3><span class="tag">Admission Rs. 1,000 · Course Rs. 8,000</span></div>
    <form method="post" class="form-grid">
        <?=csrf_field()?>
        <input type="hidden" name="action" value="collect_fee">
        <div class="field span2">
            <label>Select Student</label>
            <select name="student_id" required onchange="if(this.value)location.href='index.php?page=collect&student_id='+this.value">
                <option value="">Choose a student</option>
                <?php foreach ($students as $s): ?>
                    <option value="<?=$s['id']?>" <?=$sid===$s['id']?'selected':''?>><?=h($s['registration_no'].' — '.$s['student_name'])?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php if ($selected): $t = aifla_student_totals($pdo, $sid); ?>
            <div class="fee-summary span2">
                <div><small>Student</small><b><?=h($selected['student_name'])?></b></div>
                <div><small>Total Paid</small><b><?=money($t['paid'])?></b></div>
                <div><small>Remaining</small><b><?=money($t['balance'])?></b></div>
            </div>
            <div class="field">
                <label>Fee Category</label>
                <select name="fee_category" id="fee-category" required onchange="setDue()">
                    <option value="admission" data-due="<?=$t['admission_due']?>">Admission Fee — Due <?=money($t['admission_due'])?></option>
                    <option value="course" data-due="<?=$t['course_due']?>">Course Fee — Due <?=money($t['course_due'])?></option>
                </select>
            </div>
            <div class="field"><label>Outstanding in selected category</label><input id="due-display" value="<?=money($t['admission_due'])?>" readonly></div>
            <div class="field"><label>Payment Amount (Rs.)</label><input type="number" name="amount" min="0.01" max="9000" step="0.01" required></div>
            <div class="field"><label>Payment Date</label><input type="date" name="payment_date" value="<?=date('Y-m-d')?>" required></div>
            <div class="field">
                <label>Payment Method</label>
                <select name="payment_method">
                    <?php foreach (['Cash','Bank Transfer','Easypaisa','NayaPay','Other'] as $m): ?><option><?=$m?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="field"><label>Transaction Reference</label><input name="transaction_reference"></div>
            <div class="field span2"><label>Remarks</label><textarea name="remarks" rows="2"></textarea></div>
            <div class="field span2"><button class="btn primary">Save Payment & Generate Receipt</button></div>
        <?php else: ?>
            <p class="muted span2">Select a student to view their balance and record a payment.</p>
        <?php endif; ?>
    </form>
</div>
<script>
function setDue() {
    const s = document.getElementById('fee-category');
    if (!s) return;
    const o = s.options[s.selectedIndex];
    document.getElementById('due-display').value =
        'Rs. ' + Number(o.dataset.due).toLocaleString('en-PK', {minimumFractionDigits:2});
}
</script>
<?php
}

/* EDIT FEE PAGE */
if ($page === 'edit_fee') {
    $tid = (int)($_GET['id'] ?? 0);
    $q = $pdo->prepare("
        SELECT t.*,s.student_name,s.registration_no
        FROM fee_transactions t
        JOIN students s ON s.id=t.student_id
        WHERE t.id=? AND t.status='valid'
    ");
    $q->execute([$tid]);
    $transaction = $q->fetch();

    if (!$transaction) {
        echo '<div class="alert danger">Transaction not found or already voided.</div>';
    } else {
?>
<div class="panel form-panel">
    <div class="panel-head"><h3>Edit Fee Payment</h3><span class="tag"><?=h($transaction['receipt_no'])?></span></div>
    <p class="muted">
        Student: <b><?=h($transaction['student_name'])?></b><br>
        Registration: <?=h($transaction['registration_no'])?>
    </p>
    <form method="post" class="form-grid">
        <?=csrf_field()?>
        <input type="hidden" name="action" value="save_fee_edit">
        <input type="hidden" name="transaction_id" value="<?=$tid?>">

        <div class="field">
            <label>Fee Category</label>
            <select name="fee_category" required>
                <option value="admission" <?=$transaction['fee_category']==='admission'?'selected':''?>>Admission Fee</option>
                <option value="course" <?=$transaction['fee_category']==='course'?'selected':''?>>Course Fee</option>
            </select>
        </div>
        <div class="field">
            <label>Payment Amount (Rs.)</label>
            <input type="number" name="amount" min="0.01" step="0.01" value="<?=h($transaction['amount'])?>" required>
        </div>
        <div class="field">
            <label>Payment Date</label>
            <input type="date" name="payment_date" value="<?=h($transaction['payment_date'])?>" required>
        </div>
        <div class="field">
            <label>Payment Method</label>
            <select name="payment_method">
                <?php foreach (['Cash','Bank Transfer','Easypaisa','NayaPay','Other'] as $m): ?>
                    <option value="<?=$m?>" <?=$transaction['payment_method']===$m?'selected':''?>><?=$m?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field span2">
            <label>Transaction Reference</label>
            <input name="transaction_reference" value="<?=h($transaction['transaction_reference'])?>">
        </div>
        <div class="field span2">
            <label>Remarks</label>
            <textarea name="remarks" rows="3"><?=h($transaction['remarks'])?></textarea>
        </div>
        <div class="field span2">
            <button class="btn primary" type="submit">Save Changes</button>
            <a class="btn" href="index.php?page=student&id=<?=$transaction['student_id']?>">Cancel</a>
        </div>
    </form>
</div>
<?php
    }
}

/* RECEIPT MANAGEMENT */
if ($page === 'receipts') {
    $qstr = trim($_GET['q'] ?? '');
    $sql = "SELECT t.*,s.student_name,s.registration_no FROM fee_transactions t JOIN students s ON s.id=t.student_id WHERE 1=1";
    $args = [];

    if ($qstr !== '') {
        $like = "%$qstr%";
        $sql .= " AND (t.receipt_no LIKE ? OR s.student_name LIKE ? OR s.registration_no LIKE ?)";
        $args = [$like,$like,$like];
    }

    $sql .= " ORDER BY t.id DESC LIMIT 500";
    $q = $pdo->prepare($sql);
    $q->execute($args);
    $rows = $q->fetchAll();
?>
<div class="panel">
    <div class="panel-head"><h3>Receipt History</h3></div>
    <form class="searchbar">
        <input type="hidden" name="page" value="receipts">
        <input name="q" value="<?=h($qstr)?>" placeholder="Search receipt, student or registration">
        <button class="btn">Search</button>
    </form>
    <div class="table-wrap">
    <table>
        <thead><tr><th>Receipt No.</th><th>Student</th><th>Category</th><th>Amount</th><th>Date</th><th>Method</th><th>Status</th><th>Action</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $x): ?>
        <tr>
            <td><b><?=h($x['receipt_no'])?></b></td>
            <td><?=h($x['student_name'])?><small class="table-sub"><?=h($x['registration_no'])?></small></td>
            <td><?=h(ucfirst($x['fee_category']))?></td>
            <td><?=money($x['amount'])?></td>
            <td><?=h($x['payment_date'])?></td>
            <td><?=h($x['payment_method'])?></td>
            <td><span class="status"><?=h($x['status'])?></span></td>
            <td class="actions">
                <a class="btn tiny" href="index.php?page=receipt&id=<?=$x['id']?>">View</a>
                <?php if ($x['status'] === 'valid'): ?>
                    <a class="btn tiny primary" href="index.php?page=edit_fee&id=<?=$x['id']?>">Edit</a>
                    <form method="post" style="display:inline" onsubmit="return confirm('Delete this payment? It will be voided and excluded from totals and reports.');">
                        <?=csrf_field()?>
                        <input type="hidden" name="action" value="void_transaction">
                        <input type="hidden" name="transaction_id" value="<?=$x['id']?>">
                        <button class="btn tiny danger" type="submit">Delete</button>
                    </form>
                <?php endif; ?>
            </td>
        </tr>
        <?php endforeach; ?>
        <?php if (!$rows) echo '<tr><td colspan="8" class="empty">No receipts found.</td></tr>'; ?>
        </tbody>
    </table>
    </div>
</div>
<?php
}

/* FINANCIAL REPORTS */
if ($page === 'reports') {
    $from = $_GET['from'] ?? date('Y-m-01');
    $to = $_GET['to'] ?? date('Y-m-d');
    $q = $pdo->prepare("SELECT fee_category,COUNT(*) transactions,COALESCE(SUM(amount),0) total FROM fee_transactions WHERE status='valid' AND payment_date BETWEEN ? AND ? GROUP BY fee_category");
    $q->execute([$from, $to]);
    $rows = $q->fetchAll();
    $sum = 0;
?>
<div class="panel">
    <div class="panel-head"><h3>Financial Reports</h3><button class="btn" onclick="window.print()">Print Report</button></div>
    <form class="searchbar">
        <input type="hidden" name="page" value="reports">
        <label>From <input type="date" name="from" value="<?=h($from)?>"></label>
        <label>To <input type="date" name="to" value="<?=h($to)?>"></label>
        <button class="btn primary">Apply</button>
    </form>
    <div class="table-wrap">
    <table>
        <thead><tr><th>Fee Category</th><th>Transactions</th><th>Collected</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $x): $sum += (float)$x['total']; ?>
            <tr><td><?=h(ucfirst($x['fee_category']))?> Fee</td><td><?=$x['transactions']?></td><td><?=money($x['total'])?></td></tr>
        <?php endforeach; ?>
            <tr><th colspan="2">Total Collection</th><th><?=money($sum)?></th></tr>
        </tbody>
    </table>
    </div>
    <p class="muted small">Report period: <?=h($from)?> to <?=h($to)?>. Voided transactions are excluded.</p>
    <a class="btn" href="export.php?from=<?=urlencode($from)?>&to=<?=urlencode($to)?>">Export CSV</a>
</div>
<?php
}

/* SETTINGS */
if ($page === 'settings') {
?>
<div class="panel">
    <h3>Winter Classes Fee Configuration</h3>
    <div class="fee-breakdown">
        <div><span>Course Duration</span><b>2 Months</b></div>
        <div><span>One-Time Admission Fee</span><b>Rs. 1,000</b></div>
        <div><span>Total Course Fee</span><b>Rs. 8,000</b></div>
        <div><span>Total Payable (before discounts)</span><b>Rs. 9,000</b></div>
    </div>
    <p class="muted small">Separate fixed-amount discounts can be assigned to each student for the Rs. 1,000 admission fee and Rs. 8,000 course fee. Admission can be made free with a Rs. 1,000 admission discount.</p>
    <h3>Security</h3>
    <p>Use a strong administrator password. Keep database credentials private and maintain regular database backups.</p>
</div>
<?php
}

page_footer();
