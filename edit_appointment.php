<?php
/*
 * edit_appointment.php (MariaDB/MySQL)
 *
 * - Admin can change appointment date and mechanic
 * - Client details are read-only
 * - Shows per-date availability (“X free”) and disables FULL mechanics
 * - Prevents duplicate same-day bookings for the same client
 * - Capacity enforced (excludes current appointment row when counting)
 */

require_once 'db.php';

// -----------------------------------------------------------------------------
// Redirect back to admin with a message
// -----------------------------------------------------------------------------
function admin_redirect(string $type = 'success', string $message = ''): void {
    $q = $message ? http_build_query([$type => $message]) : '';
    header('Location: admin.php' . ($q ? ('?' . $q) : ''));
    exit;
}

// -----------------------------------------------------------------------------
// Get appointment id
// -----------------------------------------------------------------------------
$appointment_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if (!$appointment_id) {
    admin_redirect('error', 'Invalid appointment ID');
}

// -----------------------------------------------------------------------------
// Fetch the appointment with client details
// -----------------------------------------------------------------------------
$fetch = $pdo->prepare('
    SELECT a.id,
           a.client_id,
           a.mechanic_id,
           a.appointment_date,
           c.name        AS client_name,
           c.address     AS client_address,
           c.phone       AS client_phone,
           c.car_license AS car_license,
           c.car_engine  AS car_engine
      FROM appointments a
      JOIN clients c ON a.client_id = c.id
     WHERE a.id = :id
     LIMIT 1
');
$fetch->execute([':id' => $appointment_id]);
$appointment = $fetch->fetch(PDO::FETCH_ASSOC);
if (!$appointment) {
    admin_redirect('error', 'Appointment not found');
}

// -----------------------------------------------------------------------------
// Determine the "currently selected" date in the form
//  - On GET: use existing appointment date
//  - On POST error redisplay: use posted date to refresh availability
// -----------------------------------------------------------------------------
$selectedDate = $appointment['appointment_date'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedDate = $_POST['appointment_date'] ?? '';
    // Use posted date if valid
    try {
        $dt = new DateTime($postedDate);
        $selectedDate = $dt->format('Y-m-d');
    } catch (Exception $e) {
        // keep original date
    }
}

// -----------------------------------------------------------------------------
// Fetch mechanics with availability for the selectedDate
// -----------------------------------------------------------------------------
$availStmt = $pdo->prepare("
    SELECT
      m.id,
      m.name,
      m.daily_capacity - COALESCE(COUNT(a.id), 0) AS free_slots
    FROM mechanics m
    LEFT JOIN appointments a
      ON a.mechanic_id = m.id
     AND a.appointment_date = ?
    GROUP BY m.id, m.name, m.daily_capacity
    ORDER BY m.name
");
$availStmt->execute([$selectedDate]);
$mechanics = $availStmt->fetchAll(PDO::FETCH_ASSOC);

// -----------------------------------------------------------------------------
// Handle update
// -----------------------------------------------------------------------------
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $new_date       = $_POST['appointment_date'] ?? '';
    $new_mechanic_id = isset($_POST['mechanic_id']) ? (int)$_POST['mechanic_id'] : 0;

    // Validate date
    try {
        $dateObj = new DateTime($new_date);
        $new_date = $dateObj->format('Y-m-d');
    } catch (Exception $e) {
        $error = 'Invalid date format';
    }

    if (!$new_mechanic_id) {
        $error = 'Please select a mechanic';
    }

    // Optional: disallow past dates
    if (!isset($error)) {
        $today = (new DateTime('today'))->format('Y-m-d');
        if ($new_date < $today) {
            $error = 'Appointment date cannot be in the past';
        }
    }

    if (!isset($error)) {
        try {
            $pdo->beginTransaction();

            $client_id = (int)$appointment['client_id'];

            // 1) Prevent duplicate same-day booking for this client (exclude current row)
            $dupStmt = $pdo->prepare('
                SELECT id FROM appointments
                 WHERE client_id = :cid
                   AND appointment_date = :d
                   AND id <> :aid
                 LIMIT 1
            ');
            $dupStmt->execute([
                ':cid' => $client_id,
                ':d'   => $new_date,
                ':aid' => $appointment_id
            ]);
            if ($dupStmt->fetch(PDO::FETCH_ASSOC)) {
                $pdo->rollBack();
                $error = 'Client already has an appointment on the selected date';
            } else {
                // 2) Capacity check (exclude this appointment row)
                $capStmt = $pdo->prepare('SELECT daily_capacity FROM mechanics WHERE id = :id');
                $capStmt->execute([':id' => $new_mechanic_id]);
                $capacity = $capStmt->fetchColumn();
                if ($capacity === false) {
                    $pdo->rollBack();
                    $error = 'Selected mechanic not found';
                } else {
                    $capacity = (int)$capacity;

                    $countStmt = $pdo->prepare('
                        SELECT COUNT(*) FROM appointments
                         WHERE mechanic_id = :mid
                           AND appointment_date = :d
                           AND id <> :aid
                    ');
                    $countStmt->execute([
                        ':mid' => $new_mechanic_id,
                        ':d'   => $new_date,
                        ':aid' => $appointment_id
                    ]);
                    $current_count = (int)$countStmt->fetchColumn();

                    if ($current_count >= $capacity) {
                        $pdo->rollBack();
                        $error = 'Selected mechanic is fully booked on that date';
                    } else {
                        // 3) Perform update
                        $upd = $pdo->prepare('
                            UPDATE appointments
                               SET appointment_date = :d,
                                   mechanic_id      = :mid
                             WHERE id = :aid
                        ');
                        $upd->execute([
                            ':d'   => $new_date,
                            ':mid' => $new_mechanic_id,
                            ':aid' => $appointment_id
                        ]);

                        $pdo->commit();
                        admin_redirect('success', 'Appointment updated successfully');
                    }
                }
            }
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            // Map likely trigger/unique messages to friendlier ones
            $msg = $e->getMessage();
            if (stripos($msg, 'uniq_client_per_day') !== false) {
                $error = 'Client already has an appointment on the selected date';
            } elseif (stripos($msg, 'full') !== false) {
                $error = 'Selected mechanic is fully booked on that date';
            } else {
                $error = 'Failed to update appointment';
            }
        }
    }
}

// Helper: build label and disabled state per mechanic based on $selectedDate
function mech_option_label(array $mech): string {
    $free = (int)$mech['free_slots'];
    return $mech['name'] . ' — ' . ($free > 0 ? ($free . ' free') : 'FULL');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Appointment</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            background: #f9f9f9;
            margin: 0;
            padding: 0;
        }
        .container {
            width: 600px;
            max-width: 92vw;
            margin: 40px auto;
            background: #fff;
            padding: 20px 30px;
            border-radius: 8px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        h1 { text-align: center; margin-bottom: 20px; }
        label { display: block; margin-bottom: 6px; font-weight: bold; }
        input[type="text"],
        input[type="date"],
        select {
            width: 100%;
            padding: 8px;
            margin-bottom: 12px;
            border: 1px solid #ccc;
            border-radius: 4px;
            box-sizing: border-box;
            font: inherit;
        }
        input[readonly] { background-color: #e9ecef; }
        .message { margin: 10px 0; padding: 10px; border-radius: 4px; }
        .error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        .muted { color: #666; font-size: 13px; margin: -6px 0 12px; }
    </style>
    <script>
        // When the date changes, submit a GET reload to refresh availability list
        function onDateChange(el) {
            const url = new URL(window.location.href);
            // Preserve id param for this page
            url.searchParams.set('id', '<?= (int)$appointment_id ?>');
            // We don't pass the date via query; the PHP uses POST date only when submitting.
            // For availability preview before submit, we can force a soft GET by appending a hint:
            url.searchParams.set('_date_preview', el.value);
            window.location.href = url.toString();
        }
    </script>
</head>
<body>
<div class="container">
    <h1>Edit Appointment</h1>

    <?php if ($error): ?>
        <div class="message error"><?= htmlspecialchars($error); ?></div>
    <?php endif; ?>

    <div class="muted">
        Showing availability for <strong><?= htmlspecialchars($selectedDate); ?></strong>.
        Change the date below to refresh the mechanic list.
    </div>

    <form method="post">
        <label for="client_name">Client Name</label>
        <input type="text" id="client_name" value="<?= htmlspecialchars($appointment['client_name']); ?>" readonly>

        <label for="client_address">Address</label>
        <input type="text" id="client_address" value="<?= htmlspecialchars($appointment['client_address']); ?>" readonly>

        <label for="client_phone">Phone</label>
        <input type="text" id="client_phone" value="<?= htmlspecialchars($appointment['client_phone']); ?>" readonly>

        <label for="license_no">Car License Number</label>
        <input type="text" id="license_no" value="<?= htmlspecialchars($appointment['car_license']); ?>" readonly>

        <label for="engine_no">Car Engine Number</label>
        <input type="text" id="engine_no" value="<?= htmlspecialchars($appointment['car_engine']); ?>" readonly>

        <label for="appointment_date">Appointment Date</label>
        <input
            type="date"
            id="appointment_date"
            name="appointment_date"
            value="<?= htmlspecialchars($selectedDate); ?>"
            min="<?= htmlspecialchars((new DateTime('today'))->format('Y-m-d')); ?>"
            onchange="onDateChange(this)"
            required
        >

        <label for="mechanic">Select Mechanic</label>
        <select id="mechanic" name="mechanic_id" required>
            <?php
            $currentMechId  = (int)$appointment['mechanic_id'];
            foreach ($mechanics as $mech):
                $id   = (int)$mech['id'];
                $free = (int)$mech['free_slots'];
                $label = mech_option_label($mech);

                // Disable if FULL — but allow selecting the current mechanic:
                // If the admin keeps the same mech/date, the server-side check excludes this row anyway.
                $disabled = ($free <= 0 && $id !== $currentMechId) ? 'disabled' : '';
                $selected = ($id === $currentMechId) ? 'selected' : '';
            ?>
                <option value="<?= $id; ?>" <?= $selected . ' ' . $disabled; ?>>
                    <?= htmlspecialchars($label); ?>
                </option>
            <?php endforeach; ?>
        </select>

        <input type="submit" value="Update Appointment">
    </form>
</div>
</body>
</html>
