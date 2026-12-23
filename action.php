
<?php
require_once __DIR__ . '/../includes/lib.php';

need_csrf();

$action = $_POST['action'] ?? '';

try {

    // Change website language
    if ($action === 'lang') {
        $language = ($_POST['lang'] ?? '') === 'kn' ? 'kn' : 'en';

        $_SESSION['lang'] = $language;

        if (!empty($_SESSION['user_id'])) {
            $stmt = $pdo->prepare(
                'UPDATE users SET lang = ? WHERE user_id = ?'
            );
            $stmt->execute([$language, $_SESSION['user_id']]);
        }

        out(['ok' => true]);
    }

    // Update patient queue status
    if ($action === 'status') {
        need_role(['Admin', 'Doctor']);

        $status = $_POST['status'] ?? '';

        $previousStatus = [
            'In Consultation' => 'Waiting',
            'Completed' => 'In Consultation'
        ][$status] ?? null;

        if (!$previousStatus) {
            out(['error' => 'Invalid status'], 422);
        }

        $patientId = (int)($_POST['patient_id'] ?? 0);
        $campId = (int)($_POST['camp_id'] ?? 0);

        if ($patientId <= 0 || $campId <= 0) {
            out(['error' => 'Invalid patient or camp'], 422);
        }

        $stmt = $pdo->prepare(
            'UPDATE registrations
             SET queue_status = ?
             WHERE patient_id = ?
             AND camp_id = ?
             AND queue_status = ?'
        );

        $stmt->execute([
            $status,
            $patientId,
            $campId,
            $previousStatus
        ]);

        if ($stmt->rowCount() > 0) {
            out(['ok' => true]);
        }

        out(['error' => t('stale')], 409);
    }

    // Update medicine stock or alert threshold
    if ($action === 'stock' || $action === 'threshold') {

        need_role(['Admin']);

        $medicineId = (int)($_POST['medicine_id'] ?? 0);

        $number = filter_var(
            $_POST['value'] ?? null,
            FILTER_VALIDATE_INT
        );

        if (
            $medicineId <= 0 ||
            $number === false ||
            abs($number) > 1000000
        ) {
            out(['error' => t('bad_number')], 422);
        }

        // Update low-stock threshold
        if ($action === 'threshold') {

            if ($number < 0) {
                out(['error' => t('bad_number')], 422);
            }

            $stmt = $pdo->prepare(
                'UPDATE medicines
                 SET low_stock_threshold = ?
                 WHERE medicine_id = ?'
            );

            $stmt->execute([$number, $medicineId]);

            if ($stmt->rowCount() === 0) {
                $check = $pdo->prepare(
                    'SELECT medicine_id FROM medicines WHERE medicine_id = ?'
                );
                $check->execute([$medicineId]);

                if (!$check->fetch()) {
                    out(['error' => 'Medicine not found'], 404);
                }
            }

            out(['ok' => true]);
        }

        // Update medicine quantity
        $reason = trim($_POST['reason'] ?? '');

        if ($number === 0 || $reason === '') {
            out(['error' => t('bad_number')], 422);
        }

        $pdo->beginTransaction();

        $stmt = $pdo->prepare(
            'SELECT quantity
             FROM medicines
             WHERE medicine_id = ?
             FOR UPDATE'
        );

        $stmt->execute([$medicineId]);

        $oldQuantity = $stmt->fetchColumn();

        if ($oldQuantity === false) {
            $pdo->rollBack();
            out(['error' => 'Medicine not found'], 404);
        }

        $oldQuantity = (int)$oldQuantity;
        $newQuantity = $oldQuantity + $number;

        if ($newQuantity < 0) {
            $pdo->rollBack();
            out(['error' => t('bad_number')], 422);
        }

        $stmt = $pdo->prepare(
            'UPDATE medicines
             SET quantity = ?
             WHERE medicine_id = ?'
        );

        $stmt->execute([$newQuantity, $medicineId]);

        $stmt = $pdo->prepare(
            'INSERT INTO stock_audit
             (medicine_id, user_id, change_qty,
              old_qty, new_qty, reason)
             VALUES (?, ?, ?, ?, ?, ?)'
        );

        $stmt->execute([
            $medicineId,
            $_SESSION['user_id'],
            $number,
            $oldQuantity,
            $newQuantity,
           substr($reason, 0, 200)
        ]);

        $pdo->commit();

        out(['ok' => true]);
    }

    out(['error' => 'Unknown action'], 400);

} catch (Throwable $ex) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log($ex->getMessage());

    out([
        'error' => 'Unable to complete the operation.'
    ], 500);
}
