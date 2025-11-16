<?php


// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = $_POST['name'] ?? '';
    $date = $_POST['date'] ?? '';
    $status = $_POST['status'] ?? '';

    if ($name !== '' && $date !== '' && $status !== '') {
        // Auto-increment ID
        $lastId = end($_SESSION['events'])['id'] ?? 0;
        $newId = $lastId + 1;

        $_SESSION['events'][] = [
            'id' => $newId,
            'name' => $name,
            'date' => $date,
            'status' => $status
        ];
    }
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Event Manager</title>
</head>
<body>
    <h1>Event Manager</h1>

    <h2>Add New Event</h2>
    <form method="POST" action="">
        <label for="name">Event Name:</label><br>
        <input type="text" name="name" required><br><br>

        <label for="date">Event Date:</label><br>
        <input type="date" name="date" required><br><br>

        <label for="status">Status:</label><br>
        <select name="status" required>
            <option value="active">Active</option>
            <option value="completed">Completed</option>
        </select><br><br>

        <button type="submit">Add Event</button>
    </form>

    <h2>Current Events</h2>
    <ul>
        <?php foreach ($_SESSION['events'] as $event): ?>
            <li>
                <strong><?= htmlspecialchars($event['name']) ?></strong> -
                <?= htmlspecialchars($event['date']) ?> -
                <?= htmlspecialchars($event['status']) ?>
            </li>
        <?php endforeach; ?>
    </ul>
</body>
</html>
