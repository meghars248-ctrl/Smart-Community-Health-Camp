
<?php
require_once __DIR__ . '/../includes/lib.php';

need_role(['Doctor']);
need_csrf();

try {

    $patientId = (int)($_POST['patient_id'] ?? 0);
    $campId = (int)($_POST['camp_id'] ?? 0);
    $details = trim($_POST['details'] ?? '');
    $consent = $_POST['consent'] ?? '';

    if ($patientId <= 0 || $campId <= 0) {
        out(['error' => 'Invalid patient or camp.'], 422);
    }

    if ($details === '' || strlen($details) > 1000) {
        out(['error' => 'Enter valid prescription details.'], 422);
    }

    if ($consent !== '1') {
        out(['error' => 'Patient consent is required.'], 422);
    }

    // Verify patient is currently in consultation at this camp.
    $stmt = $pdo->prepare("
        SELECT p.patient_id, p.full_name, p.phone,
               c.camp_name
        FROM patients p
        INNER JOIN registrations r
            ON r.patient_id = p.patient_id
        INNER JOIN health_camps c
            ON c.camp_id = r.camp_id
        WHERE p.patient_id = ?
          AND r.camp_id = ?
          AND r.queue_status = 'In Consultation'
        LIMIT 1
    ");

    $stmt->execute([$patientId, $campId]);
    $patient = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$patient) {
        out([
            'error' => 'Patient is not currently in consultation at this camp.'
        ], 404);
    }

    // Normalize Indian phone number.
    $phone = preg_replace('/\D+/', '', $patient['phone']);

    if (strlen($phone) === 10) {
        $phone = '91' . $phone;
    }

    if (
        strlen($phone) < 10 ||
        strlen($phone) > 15
    ) {
        out(['error' => 'Patient phone number is invalid.'], 422);
    }

    // Save prescription.
    $stmt = $pdo->prepare("
        INSERT INTO prescriptions
            (patient_id, camp_id, doctor_id, details)
        VALUES (?, ?, ?, ?)
    ");

    $stmt->execute([
        $patientId,
        $campId,
        $_SESSION['user_id'],
        $details
    ]);

    // Prepare WhatsApp message.
    $message = "Hello " . $patient['full_name'] . ",\n\n"
        . "Your prescription from "
        . $patient['camp_name'] . ":\n\n"
        . $details
        . "\n\nPlease follow your doctor's instructions.";

    $whatsappURL = 'https://wa.me/'
        . $phone
        . '?text=' . rawurlencode($message);

    out([
        'ok' => true,
        'phone' => $phone,
        'url' => $whatsappURL
    ]);

} catch (Throwable $ex) {

    error_log($ex->getMessage());

    out([
        'error' => 'Unable to save prescription. Please try again.'
    ], 500);
}
