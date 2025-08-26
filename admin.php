<?php
/*
 * admin.php (MariaDB/MySQL)
 *
 * - Lists all appointments with client & mechanic info
 * - Filters: date range (from/to) and mechanic
 * - Flash messages (?success=..., ?error=...)
 * - Uses clients.car_license, clients.car_engine (schema-aligned)
 */

require_once 'db.php';

// -----------------------------------------------------------------------------
// Helper: get query param safely
// -----------------------------------------------------------------------------
function qget(string $key, $default = null) {
    return isset($_GET[$key]) ? trim($_GET[$key]) : $default;
}

// Flash messages (from redirects after edit/update, etc.)
$successMsg = qget('success');
$errorMsg   = qget('error');

// Filters
$date_from   = qget('from'); // YYYY-MM-DD or empty
$date_to     = qget('to');   // YYYY-MM-DD or empty
$mechanic_id = qget('mechanic_id');

// Validate dates (basic)
$valid_from = null;
$valid_to   = null;
try {
    if ($date_from) {
        $tmp = new DateTime($date_from);
        $valid_from = $tmp->format('Y-m-d');
    }
} catch (Exception $e) { $valid_from = null; }
try {
    if ($date_to) {
        $tmp = new DateTime($date_to);
        $valid_to = $tmp->format('Y-m-d');
    }
} catch (Exception $e) { $valid_to = null; }

// Fetch mechanics for filter dropdown
$mechStmt = $pdo->query('SELECT id, name FROM mechanics ORDER BY name');
$mechanics = $mechStmt->fetchAll(PDO::FETCH_ASSOC);

// Build WHERE dynamically
$where = [];
$params = [];

if ($valid_from) {
    $where[] = 'a.appointment_date >= :from';
    $params[':from'] = $valid_from;
}
if ($valid_to) {
    $where[] = 'a.appointment_date <= :to';
    $params[':to'] = $valid_to;
}
if ($mechanic_id !== null && $mechanic_id !== '' && ctype_digit($mechanic_id)) {
    $where[] = 'a.mechanic_id = :mid';
    $params[':mid'] = (int)$mechanic_id;
}

$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

// Main query
$sql = "
    SELECT
        a.id,
        c.name        AS client_name,
        c.phone       AS client_phone,
        c.car_license AS car_license,
        c.car_engine  AS car_engine,
        a.appointment_date,
        m.name        AS mechanic_name
    FROM appointments a
    JOIN clients    c ON a.client_id   = c.id
    JOIN mechanics  m ON a.mechanic_id = m.id
    $whereSql
    ORDER BY a.appointment_date, a.id
";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$appointments = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Small helper to keep filter values in the form
function sel($a, $b) { return ((string)$a === (string)$b) ? 'selected' : ''; }

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Appointment Administration</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            background: #f9f9f9;
            margin: 0;
            padding: 0;
        }
        .container {
            width: 95%;
            max-width: 1100px;
            margin: 32px auto;
            background: #fff;
            padding: 20px 24px;
            border-radius: 8px;
            box-shadow: 0 2px 4px rgba(0,0,0,.08);
        }
        h1 { text-align: center; margin: 0 0 18px; }
        .flash {
            margin: 10px 0 16px;
            padding: 10px 12px;
            border-radius: 4px;
            border: 1px solid transparent;
            font-size: 14px;
        }
        .success { background: #d4edda; color: #155724; border-color: #c3e6cb; }
        .error   { background: #f8d7da; color: #721c24; border-color: #f5c6cb; }
        .filters {
            display: grid;
            grid-template-columns: repeat(5, 1fr);
            gap: 10px;
            margin: 6px 0 16px;
        }
        .filters label {
            display: block;
            font-weight: 600;
            margin-bottom: 6px;
            font-size: 13px;
        }
        .filters input, .filters select, .filters button {
            width: 100%;
            padding: 8px;
            box-sizing: border-box;
            font: inherit;
            border: 1px solid #ccc;
            border-radius: 4px;
        }
        .filters .actions {
            display: flex;
            gap: 8px;
            align-items: end;
        }
        .filters .actions button {
            background: #007BFF;
            color: #fff;
            border: none;
            cursor: pointer;
            padding: 9px 10px;
            border-radius: 4px;
        }
        .filters .actions a {
            text-decoration: none;
            background: #6c757d;
            color: #fff;
            padding: 9px 10px;
            border-radius: 4px;
            display: inline-block;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 14px;
        }
        th, td {
            padding: 8px 10px;
            border: 1px solid #e5e5e5;
            text-align: left;
        }
        th { background: #f2f2f2; }
        tr:nth-child(even) { background: #fafafa; }
        a.edit-link {
            color: #007BFF;
            text-decoration: none;
        }
        a.edit-link:hover { text-decoration: underline; }
        .count {
            font-size: 13px;
            color: #555;
            margin: 6px 0 12px;
        }
        .toolbar {
            display: flex;
            justify-content: space-between;
            align-items: end;
            gap: 12px;
        }
        .toolbar .left { font-size: 14px; color: #666; }
    </style>
</head>
<body>
<div class="container">
    <h1>Appointment List</h1>

    <?php if ($successMsg): ?>
        <div class="flash success"><?= htmlspecialchars($successMsg) ?></div>
    <?php endif; ?>
    <?php if ($errorMsg): ?>
        <div class="flash error"><?= htmlspecialchars($errorMsg) ?></div>
    <?php endif; ?>

    <div class="toolbar">
        <div class="left">Use filters to narrow by date range or mechanic.</div>
    </div>

    <form method="get" class="filters">
        <div>
            <label for="from">From (date)</label>
            <input type="date" id="from" name="from" value="<?= htmlspecialchars($valid_from ?? '') ?>">
        </div>
        <div>
            <label for="to">To (date)</label>
            <input type="date" id="to" name="to" value="<?= htmlspecialchars($valid_to ?? '') ?>">
        </div>
        <div>
            <label for="mechanic_id">Mechanic</label>
            <select id="mechanic_id" name="mechanic_id">
                <option value="">All mechanics</option>
                <?php foreach ($mechanics as $m): ?>
                    <option value="<?= (int)$m['id'] ?>" <?= sel($mechanic_id, $m['id']) ?>>
                        <?= htmlspecialchars($m['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="actions">
            <button type="submit">Apply</button>
            <a href="admin.php">Reset</a>
        </div>
    </form>

    <?php if (empty($appointments)): ?>
        <p>No appointments found.</p>
    <?php else: ?>
        <div class="count"><?= count($appointments) ?> result(s)</div>
        <table>
            <thead>
            <tr>
                <th>#</th>
                <th>Client Name</th>
                <th>Phone</th>
                <th>Car License</th>
                <th>Car Engine</th>
                <th>Appointment Date</th>
                <th>Mechanic</th>
                <th>Action</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($appointments as $i => $appt): ?>
                <tr>
                    <td><?= $i + 1 ?></td>
                    <td><?= htmlspecialchars($appt['client_name']) ?></td>
                    <td><?= htmlspecialchars($appt['client_phone']) ?></td>
                    <td><?= htmlspecialchars($appt['car_license']) ?></td>
                    <td><?= htmlspecialchars($appt['car_engine']) ?></td>
                    <td><?= htmlspecialchars($appt['appointment_date']) ?></td>
                    <td><?= htmlspecialchars($appt['mechanic_name']) ?></td>
                    <td><a class="edit-link" href="edit_appointment.php?id=<?= (int)$appt['id'] ?>">Edit</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>
</body>
</html>
