<?php
require_once __DIR__ . '/../config.php';
$dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
$pdo = new PDO($dsn, DB_USER, DB_PASS, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
]);
function h($v): string { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function money($v): string { return 'Rs. ' . number_format((float)$v, 2); }
function csrf_token(): string { if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32)); return $_SESSION['csrf']; }
function csrf_field(): string { return '<input type="hidden" name="csrf" value="'.h(csrf_token()).'">'; }
function csrf_check(): void { if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) { http_response_code(419); exit('Invalid request token. Please go back and retry.'); } }
function logged_in(): bool { return !empty($_SESSION['admin_id']); }
function require_login(): void { if (!logged_in()) { header('Location: login.php'); exit; } }
function log_activity(PDO $pdo, string $action, string $details=''): void {
    $q=$pdo->prepare("INSERT INTO activity_logs(admin_id,action,details,ip_address) VALUES(?,?,?,?)");
    $q->execute([$_SESSION['admin_id'] ?? null,$action,$details,$_SERVER['REMOTE_ADDR'] ?? '']);
}
function student_totals(PDO $pdo, int $studentId): array {
    $q=$pdo->prepare("SELECT fee_category,COALESCE(SUM(amount),0) total FROM fee_transactions WHERE student_id=? AND status='valid' GROUP BY fee_category");
    $q->execute([$studentId]); $r=['admission'=>0.0,'course'=>0.0];
    foreach($q as $x) $r[$x['fee_category']]=(float)$x['total'];
    $r['admission_due']=max(0,1000-$r['admission']);
    $r['course_due']=max(0,8000-$r['course']);
    $r['paid']=$r['admission']+$r['course'];
    $r['balance']=$r['admission_due']+$r['course_due'];
    return $r;
}
function status_label(array $t): string { return $t['balance'] <= 0.001 ? 'Fully Paid' : ($t['paid'] > 0 ? 'Partially Paid' : 'Unpaid'); }
function redirect_page(string $page, array $params=[]): never { header('Location: index.php?'.http_build_query(['page'=>$page]+$params)); exit; }
function amount_words(float $number): string {
    $n=(int)round($number);
    if($n===0) return 'Zero rupees only';
    $ones=['','One','Two','Three','Four','Five','Six','Seven','Eight','Nine','Ten','Eleven','Twelve','Thirteen','Fourteen','Fifteen','Sixteen','Seventeen','Eighteen','Nineteen'];
    $tens=['','','Twenty','Thirty','Forty','Fifty','Sixty','Seventy','Eighty','Ninety'];
    $parts=[];
    $chunk=function($x) use (&$chunk,$ones,$tens): string {
        $s='';
        if($x>=100){$s.=$ones[intdiv($x,100)].' Hundred ';$x%=100;}
        if($x>=20){$s.=$tens[intdiv($x,10)].' ';$x%=10;}
        if($x>0)$s.=$ones[$x].' ';
        return trim($s);
    };
    foreach([[10000000,'Crore'],[100000,'Lakh'],[1000,'Thousand'],[1,'']] as [$unit,$label]){
        if($n >= $unit){$v=intdiv($n,$unit);$n%=$unit;$parts[]=$chunk($v).($label?' '.$label:'');}
    }
    return trim(implode(' ', $parts)).' rupees only';
}
