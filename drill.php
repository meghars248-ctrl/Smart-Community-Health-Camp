<?php
require __DIR__.'/../includes/lib.php';
$m = $_GET['metric'] ?? '';
need_role($m === 'stock' ? ['Admin'] : ['Admin','Doctor','Volunteer']);
$camp = (int)($_GET['camp'] ?? 0); // 0 = all camps
$args = [];
if ($m === 'camps' || $m === 'registrations') {
  $sql = "SELECT c.camp_id, c.camp_name, COUNT(r.camp_id) total,
    COALESCE(SUM(r.queue_status='Waiting'),0) waiting,
    COALESCE(SUM(r.queue_status='In Consultation'),0) consulting,
    COALESCE(SUM(r.queue_status='Completed'),0) completed
    FROM health_camps c LEFT JOIN registrations r ON r.camp_id=c.camp_id
    GROUP BY c.camp_id, c.camp_name ORDER BY c.camp_name";
} elseif ($m === 'waiting') {
  $sql = "SELECT r.camp_id, r.patient_id, r.token_number, p.full_name, c.camp_name, r.queue_status
    FROM registrations r JOIN patients p ON p.patient_id=r.patient_id JOIN health_camps c ON c.camp_id=r.camp_id
    WHERE r.queue_status IN ('Waiting','In Consultation')";
  if ($camp) { $sql .= ' AND r.camp_id=?'; $args[] = $camp; }
  $sql .= ' ORDER BY c.camp_name, r.token_number';
} elseif ($m === 'stock') {
  $sql = 'SELECT medicine_id, medicine_name, quantity, low_stock_threshold FROM medicines
    ORDER BY (quantity<=low_stock_threshold) DESC, medicine_name';
} else out(['error'=>'Unknown view'], 400);
$q = $pdo->prepare($sql); $q->execute($args);
out(['rows'=>$q->fetchAll(PDO::FETCH_ASSOC)]);
