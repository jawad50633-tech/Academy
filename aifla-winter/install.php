<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/bootstrap.php';
$exists = (int)$pdo->query("SELECT COUNT(*) FROM admins")->fetchColumn() > 0;
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$exists) {
    csrf_check();
    $username = trim($_POST['username'] ?? '');
    $name = trim($_POST['full_name'] ?? 'Administrator');
    $password = (string)($_POST['password'] ?? '');
    if ($username === '' || strlen($password) < 10) {
        $error = 'Enter a username and a password of at least 10 characters.';
    } else {
        $q = $pdo->prepare("INSERT INTO admins(username,password_hash,full_name) VALUES(?,?,?)");
        $q->execute([$username, password_hash($password, PASSWORD_DEFAULT), $name ?: 'Administrator']);
        header('Location: login.php?installed=1'); exit;
    }
}
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Install AIFLA Portal</title><link rel="stylesheet" href="assets/style.css"></head><body class="auth-bg"><main class="auth-card"><div class="brand-mark">A</div><h1>Initial Administrator</h1><?php if($exists): ?><p>Administrator already exists. <a href="login.php">Go to login</a>.</p><?php else: ?><?php if($error): ?><div class="alert danger"><?=h($error)?></div><?php endif; ?><form method="post"><?=csrf_field()?><label>Full name</label><input name="full_name" required><label>Username</label><input name="username" required><label>Password (minimum 10 characters)</label><input type="password" name="password" minlength="10" required><button class="btn primary full">Create administrator</button></form><?php endif; ?></main></body></html>
