<?php
require_once __DIR__ . '/../includes/lib.php';

$metric = $_GET['metric'] ?? '';
$campId = (int)($_GET['camp'] ?? 0);

if (!in_array($metric, ['camps', 'registrations', 'waiting', 'stock'], true)) {
    out(['error' => 'Unknown metric'], 400);
}

if ($metric === 'stock') {
    need_role(['Admin']);
} else {
    need_role(['Admin', 'Doctor', 'Volunteer']);
}

try {
    if ($metric === 'camps' || $metric === 'registrations') {

        $sql = "
            SELECT
                c.camp_id,
                c.camp_name,
                COUNT(r.patient_id) AS total,
                COALESCE(SUM(r.queue_status = 'Waiting'), 0) AS waiting,
                COALESCE(SUM(r.queue_status = 'In Consultation'), 0) AS consulting,
                COALESCE(SUM(r.queue_status = 'Completed'), 0) AS completed
            FROM health_camps c
            LEFT JOIN registrations r ON r.camp_id = c.camp_id
            GROUP BY c.camp_id, c.camp_name
            ORDER BY c.camp_name
        ";

        $stmt = $pdo->query($sql);

    } elseif ($metric === 'waiting') {

        $sql = "
            SELECT
                r.camp_id,
                r.patient_id,
                r.token_number,
                p.full_name,
                c.camp_name,
                r.queue_status
            FROM registrations r
            INNER JOIN patients p ON p.patient_id = r.patient_id
            INNER JOIN health_camps c ON c.camp_id = r.camp_id
            WHERE r.queue_status IN ('Waiting', 'In Consultation')
        ";

        $params = [];

        if ($campId > 0) {
            $sql .= " AND r.camp_id = ?";
            $params[] = $campId;
        }

        $sql .= " ORDER BY c.camp_name, r.token_number";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

    } else {

        $sql = "
            SELECT
                medicine_id,
                medicine_name,
                quantity,
                low_stock_threshold
            FROM medicines
            ORDER BY
                (quantity <= low_stock_threshold) DESC,
                medicine_name
        ";

        $stmt = $pdo->query($sql);
    }

    out([
        'success' => true,
        'rows' => $stmt->fetchAll(PDO::FETCH_ASSOC)
    ]);

} catch (PDOException $ex) {

    error_log($ex->getMessage());

    out([
        'error' => 'Unable to load dashboard information.'
    ], 500);
}