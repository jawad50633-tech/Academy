<?php
require_once __DIR__ . '/includes/bootstrap.php';require_login();
$from=$_GET['from']??date('Y-m-01');$to=$_GET['to']??date('Y-m-d');
header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="aifla-winter-fees-'.$from.'-'.$to.'.csv"');
$out=fopen('php://output','w');fputcsv($out,['Receipt Number','Registration Number','Student Name','Category','Amount','Payment Date','Method','Collected By','Status']);
$q=$pdo->prepare("SELECT t.*,s.registration_no,s.student_name FROM fee_transactions t JOIN students s ON s.id=t.student_id WHERE t.payment_date BETWEEN ? AND ? ORDER BY t.payment_date,t.id");$q->execute([$from,$to]);
while($r=$q->fetch())fputcsv($out,[$r['receipt_no'],$r['registration_no'],$r['student_name'],$r['fee_category'],$r['amount'],$r['payment_date'],$r['payment_method'],$r['collected_by'],$r['status']]);fclose($out);exit;
