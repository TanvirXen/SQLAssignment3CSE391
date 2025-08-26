<?php
/*
 * User appointment form (MariaDB/MySQL)
 *
 * - Lists mechanics with per-date availability (“X free”)
 * - Disables mechanics that are full on the chosen date
 * - Default date = tomorrow; changing date reloads the page to refresh availability
 *
 * Requires:
 *   - db.php  (PDO MySQL connection)
 *   - save_appointment.php  (handles insert with server-side checks)
 */

require_once 'db.php';

// -----------------------------------------------------------------------------
// Helpers
// -----------------------------------------------------------------------------
function safe_get(string $key, $default = null) {
    return isset($_GET[$key]) ? trim($_GET[$key]) : $default;
}

function is_valid_ymd(?string $d): bool {
    if (!$d) return false;
    $dt = DateTime::createFromFormat('Y-m-d', $d);
    return $dt && $dt->format('Y-m-d') === $d;
}

// -----------------------------------------------------------------------------
// Selected date (default: tomorrow). We use ?d=YYYY-MM-DD to refresh availability.
// -----------------------------------------------------------------------------
$defaultDate   = (new DateTime('tomorrow'))->format('Y-m-d');
$selectedDate  = safe_get('d', $defaultDate);
if (!is_valid_ymd($selectedDate)) {
    $selectedDate = $defaultDate;
}

// -----------------------------------------------------------------------------
// Fetch mechanics with availability for the selected date
// -----------------------------------------------------------------------------
$sql = "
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
";
$stmt = $pdo->prepare($sql);
$stmt->execute([$selectedDate]);
$mechanics = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Messages from redirect (?success=... or ?error=...)
$successMsg = isset($_GET['success']) ? $_GET['success'] : null;
$errorMsg   = isset($_GET['error'])   ? $_GET['error']   : null;

// Small helper to rebuild current URL without changing other query params
function url_with_date(string $date): string {
    $params = $_GET;
    $params['d'] = $date;
    // Keep success/error if present so user still sees them after date change
    $q = http_build_query($params);
    return 'index.php' . ($q ? ('?' . $q) : '');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Car Workshop Appointment System</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            background: #f2f2f2;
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
            box-shadow: 0 2px 4px rgba(0,0,0,.1);
        }
        h1 {
            text-align: center;
            margin-bottom: 6px;
        }
        .sub {
            text-align: center;
            color: #666;
            margin: 0 0 18px;
            font-size: 14px;
        }
        label {
            display: block;
            margin-bottom: 6px;
            font-weight: bold;
        }
        input[type="text"],
        input[type="date"],
        select,
        textarea {
            width: 100%;
            padding: 8px;
            margin-bottom: 12px;
            border: 1px solid #ccc;
            border-radius: 4px;
            box-sizing: border-box;
            font: inherit;
        }
        textarea { resize: vertical; }
        .row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px;
        }
        .row .col { display: flex; flex-direction: column; }
        .message {
            margin: 10px 0 16px;
            padding: 10px;
            border-radius: 4px;
            border: 1px solid transparent;
            font-size: 14px;
        }
        .success {
            background-color: #d4edda;
            color: #155724;
            border-color: #c3e6cb;
        }
        .error {
            background-color: #f8d7da;
            color: #721c24;
            border-color: #f5c6cb;
        }
        .help {
            font-size: 12px;
            color: #666;
            margin-top: -6px;
            margin-bottom: 12px;
        }
        .muted {
            color: #888;
            font-size: 13px;
        }
        .full {
            color: #b00;
            font-weight: bold;
        }
        button,
        input[type="submit"] {
            background-color: #4CAF50;
            color: white;
            padding: 10px 14px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font: inherit;
        }
        input[type="submit"]:hover { background-color: #45a049; }
        .topbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 12px;
        }
        .datepick {
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .datepick label { margin: 0; font-weight: 600; }
    </style>
</head>
<body>
<div class="container">
    <h1>Book an Appointment</h1>
    <p class="sub">Choose a date first — we’ll show which mechanics are available and how many slots remain.</p>

    <?php if ($successMsg): ?>
        <div class="message success"><?= htmlspecialchars($successMsg); ?></div>
    <?php elseif ($errorMsg): ?>
        <div class="message error"><?= htmlspecialchars($errorMsg); ?></div>
    <?php endif; ?>

    <!-- Date selector that refreshes availability on change -->
    <div class="topbar">
        <div class="datepick">
            <label for="date_refresh">Appointment date:</label>
            <input
                type="date"
                id="date_refresh"
                value="<?= htmlspecialchars($selectedDate); ?>"
                min="<?= htmlspecialchars((new DateTime())->format('Y-m-d')); ?>"
                onchange="window.location.href = '<?= htmlspecialchars(url_with_date('DATE_PLACEHOLDER')); ?>'.replace('DATE_PLACEHOLDER', this.value)"
            >
        </div>
        <div class="muted">
            Showing availability for <strong><?= htmlspecialchars($selectedDate); ?></strong>
        </div>
    </div>

    <form method="post" action="save_appointment.php" novalidate>
        <!-- Keep the same selected date for form submit -->
        <input type="hidden" name="appointment_date" value="<?= htmlspecialchars($selectedDate); ?>">

        <label for="name">Name</label>
        <input type="text" id="name" name="name"
               required maxlength="100" autocomplete="name"
               placeholder="e.g., Tanvir Ahmed">

        <label for="address">Address</label>
        <textarea id="address" name="address" rows="3"
                  required maxlength="255"
                  placeholder="Street, area, city"></textarea>

        <div class="row">
            <div class="col">
                <label for="phone">Phone</label>
                <input type="text" id="phone" name="phone"
                       required maxlength="30" inputmode="tel"
                       pattern="[0-9+\-() ]{6,30}"
                       placeholder="e.g., 017XXXXXXXX">
                <div class="help">Digits only (you can include +, -, spaces, parentheses).</div>
            </div>
            <div class="col">
                <label for="license_no">Car License Number</label>
                <input type="text" id="license_no" name="license_no"
                       required maxlength="50" placeholder="e.g., DHAKA-XX-1234">
            </div>
        </div>

        <div class="row">
            <div class="col">
                <label for="engine_no">Car Engine Number</label>
                <input type="text" id="engine_no" name="engine_no"
                       required maxlength="50" placeholder="e.g., ENG-ABC-9876">
            </div>
            <div class="col">
                <label for="mechanic">Select Mechanic</label>
                <select id="mechanic" name="mechanic_id" required>
                    <option value="" disabled selected>Select a mechanic</option>
                    <?php foreach ($mechanics as $mech): ?>
                        <?php
                        $id   = (int)$mech['id'];
                        $name = $mech['name'];
                        $free = (int)$mech['free_slots'];
                        $label = $name . ' — ' . ($free > 0 ? ($free . ' free') : 'FULL');
                        ?>
                        <option
                            value="<?= $id; ?>"
                            <?= $free <= 0 ? 'disabled' : ''; ?>
                        >
                            <?= htmlspecialchars($label); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <div class="help">If a mechanic shows <span class="full">FULL</span>, choose another or a different date.</div>
            </div>
        </div>

        <input type="submit" value="Book Appointment">
    </form>
</div>
</body>
</html>
