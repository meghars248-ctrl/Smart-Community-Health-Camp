
<?php

/**
 * Register a patient and generate a camp-specific token.
 *
 * Returns:
 * [
 *     patient_id,
 *     token_number
 * ]
 */

function register_patient(
    PDO $pdo,
    int $campId,
    array $patient,
    string $type
): array {

    // Validate registration type.
    if (!in_array($type, ['Online', 'On-Spot'], true)) {
        throw new RuntimeException('Invalid registration type.');
    }

    // Validate camp ID.
    if ($campId <= 0) {
        throw new RuntimeException('Invalid camp.');
    }

    // Validate patient information.
    $name = trim((string)($patient['name'] ?? ''));
    $phone = preg_replace(
        '/\D+/',
        '',
        (string)($patient['phone'] ?? '')
    );

    $age = filter_var(
        $patient['age'] ?? null,
        FILTER_VALIDATE_INT
    );

    $gender = trim((string)($patient['gender'] ?? ''));

    if ($name === '' || strlen($name) > 150) {
        throw new RuntimeException('Invalid patient name.');
    }

    if ($age === false || $age < 1 || $age > 120) {
        throw new RuntimeException('Invalid patient age.');
    }

    if (!in_array($gender, ['Male', 'Female', 'Other'], true)) {
        throw new RuntimeException('Invalid gender.');
    }

    if (!preg_match('/^[0-9]{10,15}$/', $phone)) {
        throw new RuntimeException('Invalid phone number.');
    }

    $run = function ($sql, $args) use ($pdo) {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($args);
        return $stmt;
    };

    // Retry temporary database locking errors.
    for ($attempt = 1; $attempt <= 3; $attempt++) {

        try {

            $pdo->beginTransaction();

            // Lock camp row to serialize token generation.
            $camp = $run(
                "SELECT camp_id
                 FROM health_camps
                 WHERE camp_id = ?
                 FOR UPDATE",
                [$campId]
            )->fetch();

            if (!$camp) {
                throw new RuntimeException('Health camp not found.');
            }

            // Find existing patient using name and phone.
            $patientId = $run(
                "SELECT patient_id
                 FROM patients
                 WHERE phone = ?
                 AND LOWER(TRIM(full_name)) =
                     LOWER(TRIM(?))
                 LIMIT 1",
                [$phone, $name]
            )->fetchColumn();

            // Create patient if not already registered.
            if (!$patientId) {

                $run(
                    "INSERT INTO patients
                     (full_name, age, gender, phone)
                     VALUES (?, ?, ?, ?)",
                    [$name, $age, $gender, $phone]
                );

                $patientId = (int)$pdo->lastInsertId();
            } else {
                $patientId = (int)$patientId;
            }

            // Check duplicate registration in the same camp.
            $existing = $run(
                "SELECT registration_id
                 FROM registrations
                 WHERE patient_id = ?
                 AND camp_id = ?
                 LIMIT 1",
                [$patientId, $campId]
            )->fetchColumn();

            if ($existing) {
                throw new RuntimeException(
                    'Patient is already registered for this camp.'
                );
            }

            // Generate next token separately for this camp.
            $token = (int)$run(
                "SELECT COALESCE(MAX(token_number), 0) + 1
                 FROM registrations
                 WHERE camp_id = ?",
                [$campId]
            )->fetchColumn();

            // Save patient registration.
            $run(
                "INSERT INTO registrations
                 (
                    patient_id,
                    camp_id,
                    token_number,
                    registration_type,
                    queue_status
                 )
                 VALUES (?, ?, ?, ?, 'Waiting')",
                [
                    $patientId,
                    $campId,
                    $token,
                    $type
                ]
            );

            $pdo->commit();

            return [
                $patientId,
                $token
            ];

        } catch (Throwable $ex) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            // Retry deadlocks and temporary locking errors.
            if (
                $ex instanceof PDOException &&
                $attempt < 3 &&
                in_array(
                    (int)($ex->errorInfo[1] ?? 0),
                    [1062, 1213, 1205],
                    true
                )
            ) {
                usleep(150000);
                continue;
            }

            throw $ex;
        }
    }

    throw new RuntimeException(
        'Registration failed. Please try again.'
    );
}
