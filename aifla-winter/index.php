
/* MANAGE STUDENTS */
if ($page === 'students') {
    $search = trim((string)($_GET['q'] ?? ''));
    $statusFilter = (string)($_GET['status'] ?? 'all');

    $allowedStatuses = ['all', 'fully_paid', 'partially_paid', 'unpaid'];
    if (!in_array($statusFilter, $allowedStatuses, true)) {
        $statusFilter = 'all';
    }

    $sql = "SELECT * FROM students WHERE active=1";
    $args = [];

    if ($search !== '') {
        $sql .= " AND (student_name LIKE ? OR father_name LIKE ? OR registration_no LIKE ? OR phone LIKE ?)";
        $like = "%$search%";
        $args = [$like, $like, $like, $like];
    }

    $sql .= " ORDER BY id DESC";

    $q = $pdo->prepare($sql);
    $q->execute($args);
    $matchingStudents = $q->fetchAll();

    $filteredRows = [];

    $statusCounts = [
        'fully_paid' => 0,
        'partially_paid' => 0,
        'unpaid' => 0
    ];

    foreach ($matchingStudents as $student) {
        $totals = aifla_student_totals($pdo, (int)$student['id']);
        $label = status_label($totals);

        if ($label === 'Fully Paid') {
            $key = 'fully_paid';
        } elseif ($label === 'Partially Paid') {
            $key = 'partially_paid';
        } else {
            $key = 'unpaid';
        }

        $statusCounts[$key]++;

        if ($statusFilter === 'all' || $statusFilter === $key) {
            $filteredRows[] = $student;
        }
    }

    $totalMatching = count($matchingStudents);
    $totalRows = count($filteredRows);

    $perPage = 20;
    $totalPages = max(1, (int)ceil($totalRows / $perPage));

    $currentPage = min(
        max(1, (int)($_GET['p'] ?? 1)),
        $totalPages
    );

    $offset = ($currentPage - 1) * $perPage;
    $rows = array_slice($filteredRows, $offset, $perPage);

    $statusLabels = [
        'all' => 'All Students',
        'fully_paid' => 'Fully Paid',
        'partially_paid' => 'Partially Paid',
        'unpaid' => 'Unpaid'
    ];
?>

<div class="panel">

    <div class="panel-head">
        <h3>Registered Students</h3>
        <a class="btn primary" href="index.php?page=admission">
            + Register Student
        </a>
    </div>

    <div class="stats-grid three">

        <div class="stat-card">
            <span>Fully Paid</span>
            <strong><?=number_format($statusCounts['fully_paid'])?></strong>
        </div>

        <div class="stat-card">
            <span>Partially Paid</span>
            <strong><?=number_format($statusCounts['partially_paid'])?></strong>
        </div>

        <div class="stat-card">
            <span>Unpaid</span>
            <strong><?=number_format($statusCounts['unpaid'])?></strong>
        </div>

    </div>

    <form class="searchbar" method="get" action="index.php">

        <input type="hidden" name="page" value="students">

        <input
            type="text"
            name="q"
            value="<?=h($search)?>"
            placeholder="Search name, father, registration or phone"
        >

        <select name="status" aria-label="Filter by payment status">

            <?php foreach ($statusLabels as $value => $label): ?>

                <option
                    value="<?=h($value)?>"
                    <?=$statusFilter === $value ? 'selected' : ''?>
                >
                    <?=h($label)?>
                </option>

            <?php endforeach; ?>

        </select>

        <button class="btn primary" type="submit">
            <i class="bi bi-funnel"></i> Apply Filter
        </button>

        <a class="btn" href="index.php?page=students">
            Reset
        </a>

    </form>

    <p class="muted small">
        Showing <?=count($rows)?> of <?=number_format($totalRows)?> students
        <?php if ($search !== ''): ?>
            matching "<?=h($search)?>"
        <?php endif; ?>
        · Status: <?=h($statusLabels[$statusFilter])?>
        · <?=number_format($totalMatching)?> students in search results
    </p>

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
                            No students found for this search/filter.
                        </td>
                    </tr>

                <?php endif; ?>

            </tbody>

        </table>

    </div>

    <?php if ($totalPages > 1): ?>

        <div class="pagination">

            <?php for ($pg = 1; $pg <= $totalPages; $pg++): ?>

                <a
                    class="btn tiny <?=$pg === $currentPage ? 'primary' : ''?>"
                    href="index.php?page=students&amp;q=<?=urlencode($search)?>&amp;status=<?=urlencode($statusFilter)?>&amp;p=<?=$pg?>"
                >
                    <?=$pg?>
                </a>

            <?php endfor; ?>

        </div>

    <?php endif; ?>

</div>

<?php
}
