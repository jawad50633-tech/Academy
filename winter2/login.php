<?php
require_once __DIR__ . '/includes/bootstrap.php';
if(logged_in()){header('Location: index.php');exit;}
$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
 csrf_check(); $u=trim($_POST['username']??'');$p=(string)($_POST['password']??'');
 $q=$pdo->prepare("SELECT * FROM admins WHERE username=? LIMIT 1");$q->execute([$u]);$a=$q->fetch();
 if($a && password_verify($p,$a['password_hash'])){session_regenerate_id(true);$_SESSION['admin_id']=$a['id'];$_SESSION['admin_name']=$a['full_name'];header('Location: index.php');exit;}
 $error='Incorrect username or password.';
}
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Login | AIFLA Winter</title><link rel="stylesheet" href="assets/style.css"></head><body class="auth-bg"><main class="auth-card"><div class="brand-mark">A</div><p class="eyebrow">WINTER CLASSES batch 2 PORTAL</p><h1>Administrator Login</h1><?php if(isset($_GET['installed'])):?><div class="alert success">Administrator created. Please sign in.</div><?php endif;?><?php if($error):?><div class="alert danger"><?=h($error)?></div><?php endif;?><form method="post"><?=csrf_field()?><label>Username</label><input name="username" autocomplete="username" required><label>Password</label><input type="password" name="password" autocomplete="current-password" required><button class="btn primary full">Sign in</button></form><p class="muted small">AI FUTURE LEADERS ACADEMY</p></main></body></html>
