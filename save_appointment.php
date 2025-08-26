<?php

require_once 'db.php';


function redirect_with_message(string $type, string $message): void {
    $param = http_build_query([$type => $message]);
    header('Location: index.php?' . $param);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect_with_message('error', 'Invalid request method');
}

$name             = trim($_POST['name'] ?? '');
$address          = trim($_POST['address'] ?? '');
$phone            = trim($_POST['phone'] ?? '');
$license_no       = trim($_POST['license_no'] ?? '');
$engine_no        = trim($_POST['engine_no'] ?? '');
$appointment_date = $_POST['appointment_date'] ?? '';
$mechanic_id      = isset($_POST['mechanic_id']) ? (int)$_POST['mechanic_id'] : 0;

if ($name === '' || $address === '' || $phone === '' || $license_no === '' || $engine_no === '' || $appointment_date === '' || !$mechanic_id) {
    redirect_with_message('error', 'All fields are required');
}

try {
    $dt = new DateTime($appointment_date);
    $appointment_date = $dt->format('Y-m-d');
} catch (Exception $e) {
    redirect_with_message('error', 'Invalid appointment date');
}

$today = (new DateTime('today'))->format('Y-m-d');
if ($appointment_date < $today) {
    redirect_with_message('error', 'Appointment date cannot be in the past');
}

try {

    $pdo->beginTransaction();


    $stmt = $pdo->prepare('SELECT id FROM clients WHERE phone = :phone LIMIT 1');
    $stmt->execute([':phone' => $phone]);
    $client = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($client) {
        $client_id = (int)$client['id'];

        $upd = $pdo->prepare('
            UPDATE clients
               SET name = :name, address = :address,
                   car_license = :car_license, car_engine = :car_engine
             WHERE id = :id
        ');
        $upd->execute([
            ':name'        => $name,
            ':address'     => $address,
            ':car_license' => $license_no,
            ':car_engine'  => $engine_no,
            ':id'          => $client_id,
        ]);
    } else {
        $ins = $pdo->prepare('
            INSERT INTO clients (name, address, phone, car_license, car_engine)
            VALUES (:name, :address, :phone, :car_license, :car_engine)
        ');
        try {
            $ins->execute([
                ':name'        => $name,
                ':address'     => $address,
                ':phone'       => $phone,
                ':car_license' => $license_no,
                ':car_engine'  => $engine_no,
            ]);
            $client_id = (int)$pdo->lastInsertId();
        } catch (PDOException $e) {

            if (strpos($e->getMessage(), 'Duplicate') !== false || $e->getCode() === '23000') {
                $stmt = $pdo->prepare('SELECT id FROM clients WHERE phone = :phone LIMIT 1');
                $stmt->execute([':phone' => $phone]);
                $client = $stmt->fetch(PDO::FETCH_ASSOC);
                if (!$client) {
                    throw $e; // unexpected
                }
                $client_id = (int)$client['id'];

                $upd = $pdo->prepare('
                    UPDATE clients
                       SET name = :name, address = :address,
                           car_license = :car_license, car_engine = :car_engine
                     WHERE id = :id
                ');
                $upd->execute([
                    ':name'        => $name,
                    ':address'     => $address,
                    ':car_license' => $license_no,
                    ':car_engine'  => $engine_no,
                    ':id'          => $client_id,
                ]);
            } else {
                throw $e;
            }
        }
    }

    $dup = $pdo->prepare('
        SELECT id FROM appointments
         WHERE client_id = :cid AND appointment_date = :d
         LIMIT 1
    ');
    $dup->execute([':cid' => $client_id, ':d' => $appointment_date]);
    if ($dup->fetch(PDO::FETCH_ASSOC)) {
        $pdo->rollBack();
        redirect_with_message('error', 'You already have an appointment on this date');
    }
    $capStmt = $pdo->prepare('SELECT daily_capacity FROM mechanics WHERE id = :id');
    $capStmt->execute([':id' => $mechanic_id]);
    $capacity = $capStmt->fetchColumn();
    if ($capacity === false) {
        $pdo->rollBack();
        redirect_with_message('error', 'Selected mechanic not found');
    }
    $capacity = (int)$capacity;
    $cntStmt = $pdo->prepare('
        SELECT COUNT(*) FROM appointments
         WHERE mechanic_id = :mid AND appointment_date = :d
    ');
    $cntStmt->execute([':mid' => $mechanic_id, ':d' => $appointment_date]);
    $current = (int)$cntStmt->fetchColumn();

    if ($current >= $capacity) {
        $pdo->rollBack();
        redirect_with_message('error', 'Selected mechanic is fully booked on this date');
    }

    $insAppt = $pdo->prepare('
        INSERT INTO appointments (client_id, mechanic_id, appointment_date)
        VALUES (:cid, :mid, :d)
    ');
    $insAppt->execute([
        ':cid' => $client_id,
        ':mid' => $mechanic_id,
        ':d'   => $appointment_date,
    ]);

    $pdo->commit();
    redirect_with_message('success', 'Appointment booked successfully');

} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    $msg = $e->getMessage();

    if (stripos($msg, 'uniq_client_per_day') !== false) {
        redirect_with_message('error', 'You already have an appointment on this date');
    }

    if (stripos($msg, 'full') !== false) {
        redirect_with_message('error', 'Selected mechanic is fully booked on this date');
    }
    redirect_with_message('error', 'Failed to book appointment');
}
