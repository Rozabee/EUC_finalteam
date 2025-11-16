<?php
session_start();

// Initialize events array if it doesn't exist
if (!isset($_SESSION['events'])) {
    $_SESSION['events'] = [];
}

/*
// Initialize data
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

*/

if (!isset($_SESSION['seats'])) {
    $_SESSION['seats'] = [];
    for ($row = 1; $row <= 10; $row++) {
        for ($seat = 1; $seat <= 14; $seat++) {
            if ($seat == 7 || $seat == 8) continue;
            
            $_SESSION['seats'][] = [
                'id' => ($row - 1) * 14 + $seat,
                'row' => $row,
                'seat' => $seat,
                'status' => 'available',
            ];
        }
    }
}

if (!isset($_SESSION['bookings'])) {
    $_SESSION['bookings'] = [];
}

if (!isset($_SESSION['maintenance_history'])) {
    $_SESSION['maintenance_history'] = [];
}

// Clean up old records (past 30 days)
$thirtyDaysAgo = strtotime('-30 days');
$_SESSION['bookings'] = array_filter($_SESSION['bookings'], function($booking) use ($thirtyDaysAgo) {
    return strtotime($booking['booked_at']) >= $thirtyDaysAgo;
});

$_SESSION['maintenance_history'] = array_filter($_SESSION['maintenance_history'], function($record) use ($thirtyDaysAgo) {
    return strtotime($record['recorded_at']) >= $thirtyDaysAgo;
});

// Auto-update event status based on date
foreach ($_SESSION['events'] as &$event) {
    $eventDate = strtotime($event['date']);
    $today = strtotime('today');
    
    // Only auto-update if the event is still active and the date has passed
    if ($event['status'] === 'active' && $eventDate < $today) {
        $event['status'] = 'completed';
    }
    // Don't change status if it's already completed or if date hasn't passed
}

$isAdmin = isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true;

if (isset($_GET['logout'])) {
    unset($_SESSION['admin_logged_in']);
    header('Location: ' . $_SERVER['PHP_SELF'] . '?page=admin');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['admin_login'])) {
    $username = $_POST['username'];
    $password = $_POST['password'];
    
    if ($username === 'admin' && $password === 'admin123') {
        $_SESSION['admin_logged_in'] = true;
        header('Location: ' . $_SERVER['PHP_SELF'] . '?page=admin');
        exit;
    } else {
        $loginError = "Invalid username or password";
    }
}

// Handle actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'book_seat':
                $seatId = intval($_POST['seat_id']);
                $eventId = intval($_POST['event_id']);
                $studentName = trim($_POST['student_name']);
                
                if (!empty($studentName)) {
                    $seatStatus = null;
                    foreach ($_SESSION['seats'] as $seat) {
                        if ($seat['id'] === $seatId) {
                            $seatStatus = $seat['status'];
                            break;
                        }
                    }
                    
                    $alreadyBooked = false;
                    foreach ($_SESSION['bookings'] as $booking) {
                        if ($booking['seat_id'] === $seatId && $booking['event_id'] === $eventId) {
                            $alreadyBooked = true;
                            break;
                        }
                    }
                    
                    if ($seatStatus === 'available' && !$alreadyBooked) {
                        $_SESSION['bookings'][] = [
                            'id' => count($_SESSION['bookings']) + 1,
                            'seat_id' => $seatId,
                            'event_id' => $eventId,
                            'student_name' => htmlspecialchars($studentName),
                            'booked_at' => date('Y-m-d H:i:s')
                        ];
                    }
                }
                header('Location: ' . $_SERVER['PHP_SELF'] . '?page=user&event=' . $eventId);
                exit;
                
            case 'toggle_maintenance':
                if ($isAdmin) {
                    $seatId = intval($_POST['seat_id']);
                    $eventId = intval($_POST['event_id']);
                    
                    foreach ($_SESSION['seats'] as &$seat) {
                        if ($seat['id'] === $seatId) {
                            $newStatus = $seat['status'] === 'maintenance' ? 'available' : 'maintenance';
                            $seat['status'] = $newStatus;
                            
                            // Record maintenance action
                            if ($newStatus === 'maintenance') {
                                $_SESSION['maintenance_history'][] = [
                                    'id' => count($_SESSION['maintenance_history']) + 1,
                                    'seat_id' => $seatId,
                                    'event_id' => $eventId,
                                    'status' => 'maintenance',
                                    'recorded_at' => date('Y-m-d H:i:s')
                                ];
                            }
                            break;
                        }
                    }
                }
                header('Location: ' . $_SERVER['PHP_SELF'] . '?page=admin&event=' . $_POST['event_id']);
                exit;
                
            case 'add_event':
    if ($isAdmin) {
        $eventName = trim($_POST['event_name']);
        $eventDate = $_POST['event_date'];
        
        if (!empty($eventName) && !empty($eventDate)) {
            // Get the highest existing ID
            $maxId = 0;
            foreach ($_SESSION['events'] as $event) {
                if ($event['id'] > $maxId) {
                    $maxId = $event['id'];
                }
            }
            
            $newEventId = $maxId + 1;
            
            $_SESSION['events'][] = [
                'id' => $newEventId,
                'name' => htmlspecialchars($eventName),
                'date' => $eventDate,
                'status' => 'active'
            ];
            
            // Redirect to the newly created event
            header('Location: ' . $_SERVER['PHP_SELF'] . '?page=admin&event=' . $newEventId);
            exit;
        }
    }
    header('Location: ' . $_SERVER['PHP_SELF'] . '?page=admin');
    exit;
                
            case 'edit_event':
    if ($isAdmin) {
        $eventId = intval($_POST['event_id']);
        $eventName = trim($_POST['event_name']);
        $eventDate = $_POST['event_date'];
        
        if (!empty($eventName) && !empty($eventDate)) {
            foreach ($_SESSION['events'] as &$event) {
                if ($event['id'] === $eventId) {
                    $event['name'] = htmlspecialchars($eventName);
                    $event['date'] = $eventDate;
                    break;
                }
            }
            
            // Redirect back to the same event
            header('Location: ' . $_SERVER['PHP_SELF'] . '?page=admin&event=' . $eventId);
            exit;
        }
    }
    header('Location: ' . $_SERVER['PHP_SELF'] . '?page=admin');
    exit;
                
            case 'end_event':
                if ($isAdmin) {
                    $eventId = intval($_POST['event_id']);
                    foreach ($_SESSION['events'] as &$event) {
                        if ($event['id'] === $eventId) {
                            $event['status'] = 'completed';
                            break;
                        }
                    }
                }
                header('Location: ' . $_SERVER['PHP_SELF'] . '?page=admin');
                exit;
                
            case 'remove_booking':
                if ($isAdmin) {
                    $bookingId = intval($_POST['booking_id']);
                    $_SESSION['bookings'] = array_filter($_SESSION['bookings'], function($b) use ($bookingId) {
                        return $b['id'] !== $bookingId;
                    });
                }
                header('Location: ' . $_SERVER['PHP_SELF'] . '?page=admin&event=' . $_POST['event_id']);
                exit;
        }
    }
}

function getSeatBooking($seatId, $eventId) {
    foreach ($_SESSION['bookings'] as $booking) {
        if ($booking['seat_id'] === $seatId && $booking['event_id'] === $eventId) {
            return $booking;
        }
    }
    return null;
}

function getSeatStatus($seatId) {
    foreach ($_SESSION['seats'] as $seat) {
        if ($seat['id'] === $seatId) {
            return $seat['status'];
        }
    }
    return 'available';
}

function getSeatLabel($seatId) {
    foreach ($_SESSION['seats'] as $seat) {
        if ($seat['id'] === $seatId) {
            $seatNum = $seat['seat'] > 8 ? $seat['seat'] - 2 : $seat['seat'];
            return chr(64 + $seat['row']) . $seatNum;
        }
    }
    return '';
}

function getMaintenanceRecord($seatId, $eventId) {
    foreach ($_SESSION['maintenance_history'] as $record) {
        if ($record['seat_id'] === $seatId && $record['event_id'] === $eventId) {
            return $record;
        }
    }
    return null;
}

function getCompletedEvents() {
    $completed = array_filter($_SESSION['events'], function($event) {
        return $event['status'] == 'completed';
    });
    usort($completed, function($a, $b) {
        return strtotime($b['date']) - strtotime($a['date']);
    });
    return $completed;
}

$page = $_GET['page'] ?? 'user';
$viewHistory = isset($_GET['history']) && $isAdmin;
$viewEventDetail = isset($_GET['view_event']) && $isAdmin ? intval($_GET['view_event']) : null;

// Get active events only for user dashboard
function getActiveEvents() {
    return array_filter($_SESSION['events'], function($event) {
        return $event['status'] == 'active';
    });
}

$selectedEvent = isset($_GET['event']) ? intval($_GET['event']) : null;

// For user dashboard, only show active events
if (!$isAdmin) {
    $activeEvents = getActiveEvents();
    if (empty($activeEvents)) {
        $selectedEvent = null;
    } else {
        // Check if selected event exists and is active
        $eventExists = false;
        foreach ($activeEvents as $event) {
            if ($event['id'] === $selectedEvent) {
                $eventExists = true;
                break;
            }
        }
        
        // If no event selected or selected event doesn't exist, use first active event
        if ($selectedEvent === null || !$eventExists) {
            $selectedEvent = reset($activeEvents)['id'];
        }
    }
} else {
    // Admin can see all events
    if ($selectedEvent === null && !empty($_SESSION['events'])) {
        $selectedEvent = $_SESSION['events'][0]['id'];
    } else if ($selectedEvent !== null) {
        // Verify the selected event exists
        $eventExists = false;
        foreach ($_SESSION['events'] as $event) {
            if ($event['id'] === $selectedEvent) {
                $eventExists = true;
                break;
            }
        }
        
        // If selected event doesn't exist, use first event
        if (!$eventExists && !empty($_SESSION['events'])) {
            $selectedEvent = $_SESSION['events'][0]['id'];
        }
    }
}

// Admin Login Page
if ($page === 'admin' && !$isAdmin) {
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Admin Login - Theater Seat System</title>
        <script src="https://cdn.tailwindcss.com"></script>
    </head>
    <body class="bg-gradient-to-br from-red-50 to-red-100 min-h-screen flex items-center justify-center p-4">
        <div class="bg-white rounded-lg shadow-2xl p-8 w-full max-w-md border-t-4 border-red-900">
            <div class="text-center mb-8">
                <h1 class="text-4xl font-bold text-red-900 mb-2">🎭</h1>
                <h2 class="text-2xl font-bold text-red-900">Admin Login</h2>
                <p class="text-gray-600 mt-2">Theater Seat Management System</p>
            </div>
            
            <?php if (isset($loginError)): ?>
                <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4">
                    <?= $loginError ?>
                </div>
            <?php endif; ?>
            
            <form method="POST">
                <div class="mb-4">
                    <label class="block text-gray-700 text-sm font-bold mb-2">Username</label>
                    <input type="text" name="username" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-red-900 focus:border-transparent">
                </div>
                <div class="mb-6">
                    <label class="block text-gray-700 text-sm font-bold mb-2">Password</label>
                    <input type="password" name="password" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-red-900 focus:border-transparent">
                </div>
                <button type="submit" name="admin_login" class="w-full bg-red-900 text-white py-3 rounded-lg hover:bg-red-800 font-bold">Login</button>
            </form>
            
            <div class="mt-6">
                <a href="?page=user" class="block text-center text-red-900 hover:text-red-700">← Back to User View</a>
            </div>
            
            <div class="mt-6 pt-6 border-t border-gray-200">
                <p class="text-xs text-gray-500">Demo: admin / admin123</p>
            </div>
        </div>
    </body>
    </html>
    <?php
    exit;
}

//$selectedEvent = isset($_GET['event']) ? intval($_GET['event']) : ($_SESSION['events'][0]['id'] ?? 1);
$viewHistory = isset($_GET['history']) && $isAdmin;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $isAdmin ? 'Admin' : 'User' ?> Dashboard - Theater Seat System</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        .seat {
            transition: all 0.3s ease;
        }
        .seat:hover:not(.maintenance):not(.disabled) {
            transform: scale(1.1);
        }
    </style>
</head>
<body class="bg-red-50 min-h-screen flex flex-col">
    <?php 
    // Check if user has no active events
    if (!$isAdmin && $selectedEvent === null):
    ?>
        <!-- No Active Events Message -->
        <header class="bg-gradient-to-r from-red-900 to-red-800 text-white shadow-lg">
            <div class="container mx-auto px-4 py-6">
                <div class="flex flex-col md:flex-row justify-between items-center gap-4">
                    <div class="flex items-center gap-3">
                        <div class="text-4xl">🎭</div>
                        <div>
                            <h1 class="text-2xl md:text-3xl font-bold">School Theater Room</h1>
                            <p class="text-red-100 text-sm">Seat Management System</p>
                        </div>
                    </div>
                    <div class="flex gap-2">
                        <a href="?page=admin" class="px-4 py-2 bg-white text-red-900 rounded-lg hover:bg-red-100 font-medium transition">Admin Login</a>
                    </div>
                </div>
            </div>
        </header>

        <main class="flex-1 container mx-auto px-4 py-8 flex items-center justify-center">
            <div class="bg-white rounded-lg shadow-lg p-12 text-center max-w-md border-t-4 border-red-900">
                <div class="text-6xl mb-4">📅</div>
                <h2 class="text-2xl font-bold text-red-900 mb-3">No Active Events</h2>
                <p class="text-gray-600 mb-6">There are currently no upcoming theater events available for booking. Please check back later or contact the administrator.</p>
                <a href="?page=admin" class="inline-block px-6 py-3 bg-red-900 text-white rounded-lg hover:bg-red-800 font-medium transition">Admin Login</a>
            </div>
        </main>

        <footer class="bg-red-900 text-white mt-12">
            <div class="container mx-auto px-4 py-6">
                <div class="text-center">
                    <p class="text-red-100 text-sm">&copy; <?= date('Y') ?> School Theater Room Management System. All rights reserved.</p>
                </div>
            </div>
        </footer>
    </body>
    </html>
    <?php
    exit;
    endif;
    ?>
    <!-- Header -->
    <header class="bg-gradient-to-r from-red-900 to-red-800 text-white shadow-lg">
        <div class="container mx-auto px-4 py-6">
            <div class="flex flex-col md:flex-row justify-between items-center gap-4">
                <div class="flex items-center gap-3">
                    <div class="text-4xl">🎭</div>
                    <div>
                        <h1 class="text-2xl md:text-3xl font-bold">School Theater Room</h1>
                        <p class="text-red-100 text-sm">Seat Management System</p>
                    </div>
                </div>
                <div class="flex gap-2">
                    <?php if ($isAdmin): ?>
                        <a href="?page=admin" class="px-4 py-2 bg-white text-red-900 rounded-lg hover:bg-red-100 font-medium transition">Dashboard</a>
                        <a href="?page=admin&history=1" class="px-4 py-2 bg-white text-red-900 rounded-lg hover:bg-red-100 font-medium transition">History</a>
                        <a href="?page=user" class="px-4 py-2 bg-red-700 text-white rounded-lg hover:bg-red-600 font-medium transition">User View</a>
                        <a href="?logout=1" class="px-4 py-2 bg-red-950 text-white rounded-lg hover:bg-black font-medium transition">Logout</a>
                    <?php else: ?>
                        <a href="?page=admin" class="px-4 py-2 bg-white text-red-900 rounded-lg hover:bg-red-100 font-medium transition">Admin Login</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </header>

    <!-- Main Content -->
    <main class="flex-1 container mx-auto px-4 py-8">
        <?php if ($viewEventDetail): ?>
            <!-- Event Detail View -->
            <?php 
            $viewedEvent = null;
            foreach ($_SESSION['events'] as $event) {
                if ($event['id'] === $viewEventDetail) {
                    $viewedEvent = $event;
                    break;
                }
            }
            
            if ($viewedEvent):
                $eventBookings = array_filter($_SESSION['bookings'], function($b) use ($viewEventDetail) {
                    return $b['event_id'] === $viewEventDetail;
                });
            ?>
                <div class="mb-6">
                    <a href="?page=admin&history=1" class="inline-flex items-center text-red-900 hover:text-red-700 font-medium">
                        ← Back to History
                    </a>
                </div>

                <div class="bg-white rounded-lg shadow-md p-6 mb-6 border-l-4 border-red-900">
                    <h2 class="text-2xl font-bold text-red-900 mb-2"><?= htmlspecialchars($viewedEvent['name']) ?></h2>
                    <p class="text-gray-600">Event Date: <?= date('F d, Y', strtotime($viewedEvent['date'])) ?></p>
                    <p class="text-sm text-gray-500 mt-1">Total Bookings: <?= count($eventBookings) ?> seats</p>
                </div>

                <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                    <!-- Seating Chart View -->
                    <div class="lg:col-span-2">
                        <div class="bg-white rounded-lg shadow-md p-6">
                            <!-- Stage -->
                            <div class="bg-gradient-to-r from-red-900 to-red-800 text-white text-center py-4 rounded-lg mb-6 shadow-md">
                                <h2 class="text-xl font-bold">🎪 STAGE</h2>
                            </div>

                            <!-- Seating Chart -->
                            <div class="overflow-x-auto">
                                <div class="min-w-max">
                                    <?php for ($row = 1; $row <= 10; $row++): ?>
                                        <div class="flex items-center justify-center mb-2">
                                            <span class="text-sm font-medium text-red-900 w-8"><?= chr(64 + $row) ?></span>
                                            <div class="flex gap-2">
                                                <?php for ($seat = 1; $seat <= 14; $seat++): 
                                                    if ($seat == 7 || $seat == 8) {
                                                        if ($seat == 7) {
                                                            echo '<div class="w-16"></div>';
                                                        }
                                                        continue;
                                                    }
                                                    
                                                    $seatId = ($row - 1) * 14 + $seat;
                                                    $booking = getSeatBooking($seatId, $viewEventDetail);
                                                    $maintenance = getMaintenanceRecord($seatId, $viewEventDetail);
                                                    
                                                    $bgColor = 'bg-gray-300';
                                                    $title = 'Not occupied';
                                                    $displayText = $seat > 8 ? $seat - 2 : $seat;
                                                    $dataAttr = '';
                                                    
                                                    if ($maintenance) {
                                                        $bgColor = 'bg-red-500 cursor-pointer hover:bg-red-600';
                                                        $title = 'Under Maintenance - Click to view';
                                                        $dataAttr = "onclick=\"viewSeatDetail('{$seatId}', '" . getSeatLabel($seatId) . "', 'maintenance', null, null, '" . $maintenance['recorded_at'] . "')\"";
                                                    } elseif ($booking) {
                                                        $bgColor = 'bg-blue-500 cursor-pointer hover:bg-blue-600';
                                                        $title = $booking['student_name'] . ' - Click to view';
                                                        $displayText = substr($booking['student_name'], 0, 3);
                                                        $dataAttr = "onclick=\"viewSeatDetail('{$seatId}', '" . getSeatLabel($seatId) . "', 'occupied', '" . addslashes($booking['student_name']) . "', '" . $booking['booked_at'] . "', null)\"";
                                                    }
                                                ?>
                                                    <div 
                                                        class="w-10 h-10 <?= $bgColor ?> text-white rounded-md text-xs font-bold shadow-md flex items-center justify-center"
                                                        title="<?= $title ?>"
                                                        <?= $dataAttr ?>>
                                                        <?= $displayText ?>
                                                    </div>
                                                <?php endfor; ?>
                                            </div>
                                        </div>
                                    <?php endfor; ?>
                                </div>
                            </div>

                            <!-- Legend -->
                            <div class="mt-6 flex flex-wrap gap-4 justify-center text-sm">
                                <div class="flex items-center gap-2">
                                    <div class="w-6 h-6 bg-gray-300 rounded"></div>
                                    <span class="text-gray-700">Not Occupied</span>
                                </div>
                                <div class="flex items-center gap-2">
                                    <div class="w-6 h-6 bg-blue-500 rounded"></div>
                                    <span class="text-gray-700">Occupied</span>
                                </div>
                                <div class="flex items-center gap-2">
                                    <div class="w-6 h-6 bg-red-500 rounded"></div>
                                    <span class="text-gray-700">Under Maintenance</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Booking Details -->
                    <div>
                        <div class="bg-white rounded-lg shadow-md p-6 border-t-4 border-red-900">
                            <h3 class="text-lg font-bold text-red-900 mb-4">Event Records</h3>
                            
                            <!-- Booking Records -->
                            <div class="mb-6">
                                <h4 class="font-medium text-gray-700 mb-3">Bookings (<?= count($eventBookings) ?>)</h4>
                                <div class="space-y-3 max-h-64 overflow-y-auto">
                                    <?php if (empty($eventBookings)): ?>
                                        <p class="text-gray-500 text-sm">No bookings for this event.</p>
                                    <?php else: 
                                        usort($eventBookings, function($a, $b) {
                                            return strcmp($a['student_name'], $b['student_name']);
                                        });
                                        
                                        foreach ($eventBookings as $booking):
                                    ?>
                                        <div class="bg-red-50 p-3 rounded-lg border border-red-200">
                                            <p class="font-medium text-gray-800"><?= htmlspecialchars($booking['student_name']) ?></p>
                                            <p class="text-sm text-red-900 font-medium">Seat: <?= getSeatLabel($booking['seat_id']) ?></p>
                                            <p class="text-xs text-gray-500"><?= date('M d, h:i A', strtotime($booking['booked_at'])) ?></p>
                                        </div>
                                    <?php endforeach; endif; ?>
                                </div>
                            </div>

                            <!-- Maintenance Records -->
                            <?php 
                            $eventMaintenance = array_filter($_SESSION['maintenance_history'], function($m) use ($viewEventDetail) {
                                return $m['event_id'] === $viewEventDetail;
                            });
                            ?>
                            <div class="border-t pt-4">
                                <h4 class="font-medium text-gray-700 mb-3">Maintenance (<?= count($eventMaintenance) ?>)</h4>
                                <div class="space-y-3 max-h-64 overflow-y-auto">
                                    <?php if (empty($eventMaintenance)): ?>
                                        <p class="text-gray-500 text-sm">No maintenance records.</p>
                                    <?php else: 
                                        foreach ($eventMaintenance as $maint):
                                    ?>
                                        <div class="bg-red-50 p-3 rounded-lg border border-red-300">
                                            <p class="font-medium text-red-700">Seat: <?= getSeatLabel($maint['seat_id']) ?></p>
                                            <p class="text-xs text-gray-500"><?= date('M d, h:i A', strtotime($maint['recorded_at'])) ?></p>
                                        </div>
                                    <?php endforeach; endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            <?php else: ?>
                <div class="bg-white rounded-lg shadow-md p-8 text-center">
                    <p class="text-gray-500">Event not found.</p>
                    <a href="?page=admin&history=1" class="text-red-900 hover:text-red-700 font-medium mt-4 inline-block">← Back to History</a>
                </div>
            <?php endif; ?>

        <?php elseif ($viewHistory): ?>
            <!-- History List View -->
            <div class="bg-white rounded-lg shadow-md p-6 mb-6 border-l-4 border-red-900">
                <h2 class="text-2xl font-bold text-red-900 mb-2">Event History</h2>
                <p class="text-gray-600 mb-4">Records from the past 30 days</p>
            </div>

            <div class="space-y-4">
                <?php 
                $completedEvents = getCompletedEvents();
                if (empty($completedEvents)): 
                ?>
                    <div class="bg-white rounded-lg shadow-md p-8 text-center">
                        <p class="text-gray-500">No completed events in the past 30 days.</p>
                    </div>
                <?php else: 
                    foreach ($completedEvents as $event):
                        $eventBookings = array_filter($_SESSION['bookings'], function($b) use ($event) {
                            return $b['event_id'] === $event['id'];
                        });
                        $eventMaintenance = array_filter($_SESSION['maintenance_history'], function($m) use ($event) {
                            return $m['event_id'] === $event['id'];
                        });
                ?>
                    <a href="?page=admin&view_event=<?= $event['id'] ?>" class="block bg-white rounded-lg shadow-md hover:shadow-lg transition-shadow overflow-hidden border-l-4 border-red-900">
                        <div class="p-6">
                            <div class="flex justify-between items-start">
                                <div class="flex-1">
                                    <h3 class="text-xl font-bold text-red-900 mb-2"><?= htmlspecialchars($event['name']) ?></h3>
                                    <div class="space-y-1">
                                        <p class="text-gray-600">
                                            <span class="font-medium">Date:</span> <?= date('F d, Y', strtotime($event['date'])) ?>
                                        </p>
                                        <p class="text-gray-600">
                                            <span class="font-medium">Time:</span> <?= date('l, g:i A', strtotime($event['date'])) ?>
                                        </p>
                                        <p class="text-gray-600">
                                            <span class="font-medium">Total Bookings:</span> <?= count($eventBookings) ?> seats
                                        </p>
                                        <p class="text-gray-600">
                                            <span class="font-medium">Maintenance:</span> <?= count($eventMaintenance) ?> seats
                                        </p>
                                    </div>
                                </div>
                                <div class="ml-4">
                                    <svg class="w-6 h-6 text-red-900" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                                    </svg>
                                </div>
                            </div>
                        </div>
                    </a>
                <?php endforeach; endif; ?>
            </div>

        <?php else: ?>
            <!-- Regular Dashboard View -->
            <div class="bg-white rounded-lg shadow-md p-6 mb-6 border-l-4 border-red-900">
                <h2 class="text-2xl font-bold text-red-900 mb-2">
                    <?= $isAdmin ? 'Admin' : 'Student' ?> Dashboard
                </h2>
                <p class="text-gray-600">
                    <?= $isAdmin ? 'Manage events and seat maintenance' : 'Select your seat for the upcoming event' ?>
                </p>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <!-- Main Seating Area -->
                <div class="lg:col-span-2">
                    <div class="bg-white rounded-lg shadow-md p-6">
                        <!-- Event Selection -->
                        <div class="mb-6">
                            <label class="block text-sm font-medium text-red-900 mb-2">Select Event:</label>
                            <select onchange="window.location.href='?page=<?= $page ?>&event='+this.value" class="w-full px-4 py-2 border-2 border-red-900 rounded-lg focus:ring-2 focus:ring-red-900 focus:border-transparent">
                                <?php 
                                $eventsToShow = $isAdmin ? $_SESSION['events'] : getActiveEvents();
                                foreach ($eventsToShow as $event): 
                                ?>
                                    <option value="<?= $event['id'] ?>" <?= $selectedEvent === $event['id'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($event['name']) ?> - <?= $event['date'] ?> <?= $event['status'] === 'completed' ? '(Ended)' : '' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Stage -->
                        <div class="bg-gradient-to-r from-red-900 to-red-800 text-white text-center py-4 rounded-lg mb-6 shadow-md">
                            <h2 class="text-xl font-bold">🎪 STAGE</h2>
                        </div>

                        <!-- Seating Chart -->
                        <div class="overflow-x-auto">
                            <div class="min-w-max">
                                <?php for ($row = 1; $row <= 10; $row++): ?>
                                    <div class="flex items-center justify-center mb-2">
                                        <span class="text-sm font-medium text-red-900 w-8"><?= chr(64 + $row) ?></span>
                                        <div class="flex gap-2">
                                            <?php for ($seat = 1; $seat <= 14; $seat++): 
                                                if ($seat == 7 || $seat == 8) {
                                                    if ($seat == 7) {
                                                        echo '<div class="w-16"></div>';
                                                    }
                                                    continue;
                                                }
                                                
                                                $seatId = ($row - 1) * 14 + $seat;
                                                $status = getSeatStatus($seatId);
                                                $booking = getSeatBooking($seatId, $selectedEvent);
                                                
                                                $bgColor = 'bg-green-500 hover:bg-green-600 cursor-pointer';
                                                $title = 'Available - Click to book';
                                                $displayText = $seat > 8 ? $seat - 2 : $seat;
                                                
                                                if ($status === 'maintenance') {
                                                    $bgColor = 'bg-red-500 cursor-not-allowed maintenance disabled';
                                                    $title = 'Under Maintenance';
                                                } elseif ($booking) {
                                                    $bgColor = 'bg-blue-500 ' . ($isAdmin ? 'hover:bg-blue-600 cursor-pointer':'');
                                                    $title = 'Occupied by ' . $booking['student_name'];
                                                    if ($isAdmin) {
                                                        $displayText = substr($booking['student_name'], 0, 3);
                                                    }
                                                }
                                            ?>
                                                <button 
                                                    onclick="openSeatModal(<?= $seatId ?>, '<?= getSeatLabel($seatId) ?>', '<?= $status ?>', <?= $booking ? "'" . addslashes($booking['student_name']) . "', " . $booking['id'] : "null, null" ?>)"
                                                    class="seat w-10 h-10 <?= $bgColor ?> text-white rounded-md text-xs font-bold shadow-md flex items-center justify-center"
                                                    title="<?= $title ?>"
                                                    <?= (!$isAdmin && $booking) || $status === 'maintenance' ? '' : '' ?>>
                                                    <?= $displayText ?>
                                                </button>
                                            <?php endfor; ?>
                                        </div>
                                    </div>
                                <?php endfor; ?>
                            </div>
                        </div>

                        <!-- Legend -->
                        <div class="mt-6 flex flex-wrap gap-4 justify-center text-sm">
                            <div class="flex items-center gap-2">
                                <div class="w-6 h-6 bg-green-500 rounded"></div>
                                <span class="text-gray-700">Available</span>
                            </div>
                            <div class="flex items-center gap-2">
                                <div class="w-6 h-6 bg-blue-500 rounded"></div>
                                <span class="text-gray-700">Occupied</span>
                            </div>
                            <div class="flex items-center gap-2">
                                <div class="w-6 h-6 bg-red-500 rounded"></div>
                                <span class="text-gray-700">Maintenance</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Sidebar -->
                <div class="space-y-6">
                    <?php if ($isAdmin): ?>
                        <!-- Admin: Add/Edit Event -->
                        <div class="bg-white rounded-lg shadow-md p-6 border-t-4 border-red-900">
                            <h3 class="text-lg font-bold text-red-900 mb-4">Manage Events</h3>
                            <form method="POST" class="mb-4">
                                <input type="hidden" name="action" value="add_event">
                                <div class="mb-3">
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Event Name</label>
                                    <input type="text" name="event_name" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-red-900" placeholder="Enter new event name">
                                </div>
                                <div class="mb-3">
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Event Date</label>
                                    <input type="date" name="event_date" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-red-900">
                                </div>
                                <button type="submit" class="w-full bg-red-900 text-white py-2 rounded-lg hover:bg-red-800 font-medium">Add New Event</button>
                            </form>
                            
                            <div class="border-t pt-4">
                                <h4 class="font-medium text-gray-700 mb-3">Edit Current Event</h4>
                                <?php 
                                $currentEvent = null;
                                foreach ($_SESSION['events'] as $event) {
                                    if ($event['id'] === $selectedEvent) {
                                        $currentEvent = $event;
                                        break;
                                    }
                                }
                                
                                if ($currentEvent):
                                ?>
                                    <form method="POST" class="mb-3">
                                        <input type="hidden" name="action" value="edit_event">
                                        <input type="hidden" name="event_id" value="<?= $currentEvent['id'] ?>">
                                        <div class="mb-3">
                                            <label class="block text-sm font-medium text-gray-700 mb-2">Event Name</label>
                                            <input type="text" name="event_name" value="<?= htmlspecialchars($currentEvent['name']) ?>" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-red-900">
                                        </div>
                                        <div class="mb-3">
                                            <label class="block text-sm font-medium text-gray-700 mb-2">Event Date</label>
                                            <input type="date" name="event_date" value="<?= $currentEvent['date'] ?>" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-red-900">
                                        </div>
                                        <button type="submit" class="w-full bg-green-600 text-white py-2 rounded-lg hover:bg-green-700 font-medium">Update Event</button>
                                    </form>
                                    
                                    <?php if ($currentEvent['status'] === 'active'): ?>
                                        <form method="POST" onsubmit="return confirm('Are you sure you want to end this event? It will be moved to history and no longer available for booking.');">
                                            <input type="hidden" name="action" value="end_event">
                                            <input type="hidden" name="event_id" value="<?= $currentEvent['id'] ?>">
                                            <button type="submit" class="w-full bg-orange-600 text-white py-2 rounded-lg hover:bg-orange-700 font-medium">
                                                <span class="flex items-center justify-center gap-2">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                                                    </svg>
                                                    End Event
                                                </span>
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <div class="bg-gray-100 border border-gray-300 rounded-lg p-3 text-center">
                                            <p class="text-sm text-gray-600 font-medium">✓ This event has ended</p>
                                        </div>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endif; ?>

                    <!-- Bookings List -->
                    <div class="bg-white rounded-lg shadow-md p-6 border-t-4 border-red-900">
                        <h3 class="text-lg font-bold text-red-900 mb-4">
                            <?= $isAdmin ? 'Event Records' : 'Seating Activity' ?>
                        </h3>
                        <div class="space-y-3 max-h-96 overflow-y-auto">
                            <?php 
                            $eventBookings = array_filter($_SESSION['bookings'], function($b) use ($selectedEvent) {
                                return $b['event_id'] === $selectedEvent;
                            });
                            
                            if (empty($eventBookings)): ?>
                                <p class="text-gray-500 text-sm">No bookings yet for this event.</p>
                            <?php else: 
                                usort($eventBookings, function($a, $b) {
                                    return strtotime($b['booked_at']) - strtotime($a['booked_at']);
                                });
                                
                                foreach ($eventBookings as $booking):
                            ?>
                                <div class="bg-red-50 p-3 rounded-lg border border-red-200">
                                    <div class="flex justify-between items-start">
                                        <div class="flex-1">
                                            <p class="font-medium text-gray-800"><?= htmlspecialchars($booking['student_name']) ?></p>
                                            <p class="text-sm text-red-900 font-medium">Seat: <?= getSeatLabel($booking['seat_id']) ?></p>
                                            <p class="text-xs text-gray-500"><?= date('M d, Y h:i A', strtotime($booking['booked_at'])) ?></p>
                                        </div>
                                        <?php if ($isAdmin): ?>
                                            <form method="POST" class="inline">
                                                <input type="hidden" name="action" value="remove_booking">
                                                <input type="hidden" name="booking_id" value="<?= $booking['id'] ?>">
                                                <input type="hidden" name="event_id" value="<?= $selectedEvent ?>">
                                                <button type="submit" class="text-red-600 hover:text-red-800 text-xs font-medium">Remove</button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </main>

    <!-- Footer -->
    <footer class="bg-red-900 text-white mt-12">
        <div class="container mx-auto px-4 py-6">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-4">
                <div>
                    <h3 class="text-lg font-bold mb-2">🎭 Theater Room</h3>
                    <p class="text-red-100 text-sm">School Seat Management System</p>
                    <p class="text-red-100 text-sm mt-2">Capacity: 120 Seats</p>
                </div>
                <div>
                    <h3 class="text-lg font-bold mb-2">Quick Links</h3>
                    <ul class="space-y-1 text-red-100 text-sm">
                        <li><a href="?page=user" class="hover:text-white">Student Booking</a></li>
                        <li><a href="?page=admin" class="hover:text-white">Admin Portal</a></li>
                        <?php if ($isAdmin): ?>
                            <li><a href="?page=admin&history=1" class="hover:text-white">Event History</a></li>
                        <?php endif; ?>
                    </ul>
                </div>
                <div>
                    <h3 class="text-lg font-bold mb-2">Information</h3>
                    <p class="text-red-100 text-sm">Records are kept for 30 days</p>
                    <p class="text-red-100 text-sm mt-2">For assistance, contact the school office</p>
                </div>
            </div>
            <div class="border-t border-red-800 pt-4 text-center">
                <p class="text-red-100 text-sm">&copy; <?= date('Y') ?> School Theater Room Management System. All rights reserved.</p>
            </div>
        </div>
    </footer>

    <!-- Seat Modal -->
    <div id="seatModal" class="hidden fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center p-4 z-50">
        <div class="bg-white rounded-lg shadow-xl max-w-md w-full p-6 border-t-4 border-red-900">
            <h3 class="text-xl font-bold text-red-900 mb-4" id="modalTitle">Seat A1</h3>
            <div id="modalContent"></div>
        </div>
    </div>

    <!-- View-Only Detail Modal -->
    <div id="viewDetailModal" class="hidden fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center p-4 z-50">
        <div class="bg-white rounded-lg shadow-xl max-w-md w-full p-6 border-t-4 border-red-900">
            <h3 class="text-xl font-bold text-red-900 mb-4" id="viewDetailTitle">Seat Information</h3>
            <div id="viewDetailContent"></div>
            <button onclick="closeViewDetailModal()" class="w-full bg-gray-300 text-gray-700 py-2 rounded-lg hover:bg-gray-400 font-medium mt-4">Close</button>
        </div>
    </div>

    <script>
        const isAdmin = <?= $isAdmin ? 'true' : 'false' ?>;
        const selectedEvent = <?= $selectedEvent ?>;
        
        function viewSeatDetail(seatId, seatLabel, status, studentName, bookedAt, maintenanceAt) {
            const modal = document.getElementById('viewDetailModal');
            const title = document.getElementById('viewDetailTitle');
            const content = document.getElementById('viewDetailContent');
            
            title.textContent = 'Seat ' + seatLabel;
            
            let html = '';
            
            if (status === 'maintenance') {
                html = `
                    <div class="space-y-3">
                        <div class="bg-red-50 p-4 rounded-lg border border-red-200">
                            <p class="text-red-900 font-bold text-lg mb-2">⚠️ Under Maintenance</p>
                            <div class="space-y-2">
                                <div>
                                    <p class="text-xs text-gray-500 uppercase">Marked as maintenance on:</p>
                                    <p class="font-medium text-gray-800">${new Date(maintenanceAt).toLocaleDateString('en-US', { 
                                        weekday: 'long', 
                                        year: 'numeric', 
                                        month: 'long', 
                                        day: 'numeric' 
                                    })}</p>
                                </div>
                                <div>
                                    <p class="text-xs text-gray-500 uppercase">Time:</p>
                                    <p class="font-medium text-gray-800">${new Date(maintenanceAt).toLocaleTimeString('en-US', {
                                        hour: 'numeric',
                                        minute: '2-digit',
                                        hour12: true
                                    })}</p>
                                </div>
                            </div>
                        </div>
                    </div>
                `;
            } else if (status === 'occupied') {
                html = `
                    <div class="space-y-3">
                        <div class="bg-blue-50 p-4 rounded-lg border border-blue-200">
                            <p class="text-xs text-gray-500 uppercase mb-1">Student Name</p>
                            <p class="text-2xl font-bold text-blue-900 mb-4">${studentName}</p>
                            
                            <div class="space-y-2">
                                <div>
                                    <p class="text-xs text-gray-500 uppercase">Booked on:</p>
                                    <p class="font-medium text-gray-800">${new Date(bookedAt).toLocaleDateString('en-US', { 
                                        weekday: 'long', 
                                        year: 'numeric', 
                                        month: 'long', 
                                        day: 'numeric' 
                                    })}</p>
                                </div>
                                <div>
                                    <p class="text-xs text-gray-500 uppercase">Time:</p>
                                    <p class="font-medium text-gray-800">${new Date(bookedAt).toLocaleTimeString('en-US', {
                                        hour: 'numeric',
                                        minute: '2-digit',
                                        hour12: true
                                    })}</p>
                                </div>
                            </div>
                        </div>
                    </div>
                `;
            }
            
            content.innerHTML = html;
            modal.classList.remove('hidden');
        }
        
        function closeViewDetailModal() {
            document.getElementById('viewDetailModal').classList.add('hidden');
        }
        
        document.getElementById('viewDetailModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeViewDetailModal();
            }
        });
        
        function openSeatModal(seatId, seatLabel, status, studentName, bookingId) {
            const modal = document.getElementById('seatModal');
            const title = document.getElementById('modalTitle');
            const content = document.getElementById('modalContent');
            
            title.textContent = 'Seat ' + seatLabel;
            
            let html = '';
            
            if (status === 'maintenance') {
                if (isAdmin) {
                    html = `
                        <p class="text-gray-600 mb-4">This seat is currently under maintenance.</p>
                        <form method="POST">
                            <input type="hidden" name="action" value="toggle_maintenance">
                            <input type="hidden" name="seat_id" value="${seatId}">
                            <input type="hidden" name="event_id" value="${selectedEvent}">
                            <button type="submit" class="w-full bg-green-600 text-white py-2 rounded-lg hover:bg-green-700 mb-2 font-medium">Mark as Available</button>
                        </form>
                        <button onclick="closeSeatModal()" class="w-full bg-gray-300 text-gray-700 py-2 rounded-lg hover:bg-gray-400 font-medium">Close</button>
                    `;
                } else {
                    html = `
                        <p class="text-red-600 mb-4">This seat is under maintenance and cannot be booked.</p>
                        <button onclick="closeSeatModal()" class="w-full bg-gray-300 text-gray-700 py-2 rounded-lg hover:bg-gray-400 font-medium">Close</button>
                    `;
                }
            } else if (studentName) {
                if (isAdmin) {
                    html = `
                        <p class="text-gray-600 mb-2">Occupied by:</p>
                        <p class="text-lg font-bold text-red-900 mb-4">${studentName}</p>
                        <form method="POST">
                            <input type="hidden" name="action" value="remove_booking">
                            <input type="hidden" name="booking_id" value="${bookingId}">
                            <input type="hidden" name="event_id" value="${selectedEvent}">
                            <button type="submit" class="w-full bg-red-600 text-white py-2 rounded-lg hover:bg-red-700 mb-2 font-medium">Remove Booking</button>
                        </form>
                        <form method="POST">
                            <input type="hidden" name="action" value="toggle_maintenance">
                            <input type="hidden" name="seat_id" value="${seatId}">
                            <input type="hidden" name="event_id" value="${selectedEvent}">
                            <button type="submit" class="w-full bg-orange-600 text-white py-2 rounded-lg hover:bg-orange-700 mb-2 font-medium">Mark as Maintenance</button>
                        </form>
                        <button onclick="closeSeatModal()" class="w-full bg-gray-300 text-gray-700 py-2 rounded-lg hover:bg-gray-400 font-medium">Close</button>
                    `;
                } else {
                    html = `
                        <p class="text-blue-600 mb-4">This seat is already occupied by ${studentName}.</p>
                        <button onclick="closeSeatModal()" class="w-full bg-gray-300 text-gray-700 py-2 rounded-lg hover:bg-gray-400 font-medium">Close</button>
                    `;
                }
            } else {
                if (isAdmin) {
                    html = `
                        <p class="text-gray-600 mb-4">This seat is available.</p>
                        <form method="POST">
                            <input type="hidden" name="action" value="toggle_maintenance">
                            <input type="hidden" name="seat_id" value="${seatId}">
                            <input type="hidden" name="event_id" value="${selectedEvent}">
                            <button type="submit" class="w-full bg-orange-600 text-white py-2 rounded-lg hover:bg-orange-700 mb-2 font-medium">Mark as Maintenance</button>
                        </form>
                        <button onclick="closeSeatModal()" class="w-full bg-gray-300 text-gray-700 py-2 rounded-lg hover:bg-gray-400 font-medium">Close</button>
                    `;
                } else {
                    html = `
                        <form method="POST">
                            <input type="hidden" name="action" value="book_seat">
                            <input type="hidden" name="seat_id" value="${seatId}">
                            <input type="hidden" name="event_id" value="${selectedEvent}">
                            <div class="mb-4">
                                <label class="block text-sm font-medium text-red-900 mb-2">Your Name</label>
                                <input type="text" name="student_name" required placeholder="Enter your full name" class="w-full px-4 py-2 border-2 border-gray-300 rounded-lg focus:ring-2 focus:ring-red-900 focus:border-transparent">
                            </div>
                            <button type="submit" class="w-full bg-red-900 text-white py-2 rounded-lg hover:bg-red-800 mb-2 font-medium">Book This Seat</button>
                        </form>
                        <button onclick="closeSeatModal()" class="w-full bg-gray-300 text-gray-700 py-2 rounded-lg hover:bg-gray-400 font-medium">Cancel</button>
                    `;
                }
            }
            
            content.innerHTML = html;
            modal.classList.remove('hidden');
        }
        
        function closeSeatModal() {
            document.getElementById('seatModal').classList.add('hidden');
        }
        
        document.getElementById('seatModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeSeatModal();
            }
        });
    </script>
</body>
</html>