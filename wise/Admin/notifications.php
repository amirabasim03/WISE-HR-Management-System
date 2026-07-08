<?php
// notifications.php - WISE System Notifications Page
require_once 'frame.php';



// Check if user is logged in and get role
// ===== FIX: Detect role correctly even if session key is missing =====
$user_role = $_SESSION['user_role'] ?? '';

// AJAX request to mark one notification as read
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_mark_read'])) {
    header('Content-Type: application/json; charset=utf-8');

    $employee_id = (int)$_SESSION['employee_id'];
    $notification_id = isset($_POST['notification_id']) ? (int)$_POST['notification_id'] : 0;

    if ($notification_id <= 0) {
        echo json_encode(['ok' => false, 'error' => 'Invalid notification id']);
        exit;
    }

    $sql = "UPDATE NOTIFICATION 
            SET is_read = 1 
            WHERE notification_id = ? AND employee_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ii", $notification_id, $employee_id);
    $stmt->execute();

    echo json_encode([
        'ok' => true,
        'affected' => $stmt->affected_rows
    ]);
    exit;
}


// If role is not stored in session, load it from DB using employee_id
if (!$user_role && isset($_SESSION['employee_id'])) {
    $emp_id = (int)$_SESSION['employee_id'];
    $st = $conn->prepare("SELECT role FROM EMPLOYEE WHERE employee_id = ?");
    $st->bind_param("i", $emp_id);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    $st->close();

    $user_role = $row['role'] ?? '';
    $_SESSION['user_role'] = $user_role; // save for next requests
}

$is_admin = ($user_role === 'admin');

// ====================== FUNCTIONS FOR NOTIFICATIONS ======================

// Function to get all notifications with sender information
function getAllNotifications($conn, $employee_id = null, $limit = 50, $offset = 0) {
    $sql = "SELECT n.*, 
            e.first_name, e.last_name, e.email,
            (SELECT COUNT(*) FROM NOTIFICATION WHERE is_read = 0) as unread_count
            FROM NOTIFICATION n 
            LEFT JOIN EMPLOYEE e ON n.employee_id = e.employee_id 
            WHERE 1=1";
    
    $params = [];
    $types = "";
    
    if ($employee_id) {
        $sql .= " AND n.employee_id = ?";
        $params[] = $employee_id;
        $types .= "i";
    }
    
    $sql .= " ORDER BY n.created_date DESC LIMIT ? OFFSET ?";
    $params[] = $limit;
    $params[] = $offset;
    $types .= "ii";
    
    $stmt = $conn->prepare($sql);
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    return $stmt->get_result();
}

// Function to get single notification
function getNotificationById($conn, $notification_id) {
    $sql = "SELECT n.*, e.first_name, e.last_name, e.email, e.department_id,
            d.department_name
            FROM NOTIFICATION n 
            LEFT JOIN EMPLOYEE e ON n.employee_id = e.employee_id
            LEFT JOIN DEPARTMENT d ON e.department_id = d.department_id
            WHERE n.notification_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $notification_id);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc();
}

// Function to mark notification as read
function markAsRead($conn, $notification_id) {
    $sql = "UPDATE NOTIFICATION SET is_read = TRUE WHERE notification_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $notification_id);
    return $stmt->execute();
}

// Function to mark all notifications as read
function markAllAsRead($conn) {
    $sql = "UPDATE NOTIFICATION SET is_read = TRUE";
    return $conn->query($sql);
}

// Function to delete notification
function deleteNotification($conn, $notification_id) {
    $sql = "DELETE FROM NOTIFICATION WHERE notification_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $notification_id);
    return $stmt->execute();
}

// Function to send notification to specific employee
function sendNotification($conn, $employee_id, $title, $message, $type = 'info', $related_entity = null, $related_entity_id = null) {
    $sql = "INSERT INTO NOTIFICATION (employee_id, title, message, type, related_entity, related_entity_id) 
            VALUES (?, ?, ?, ?, ?, ?)";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("issssi", $employee_id, $title, $message, $type, $related_entity, $related_entity_id);
    return $stmt->execute();
}

// Function to send notification to all employees
function sendNotificationToAll($conn, $title, $message, $type = 'info') {
    $sql = "SELECT employee_id FROM EMPLOYEE";
    $result = $conn->query($sql);
    $success = true;
    
    while ($row = $result->fetch_assoc()) {
        if (!sendNotification($conn, $row['employee_id'], $title, $message, $type)) {
            $success = false;
        }
    }
    return $success;
}

// Function to send notification to specific department
function sendNotificationToDepartment($conn, $department_id, $title, $message, $type = 'info') {
    $sql = "SELECT employee_id FROM EMPLOYEE WHERE department_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $department_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $success = true;
    
    while ($row = $result->fetch_assoc()) {
        if (!sendNotification($conn, $row['employee_id'], $title, $message, $type)) {
            $success = false;
        }
    }
    return $success;
}

// Function to get employees for dropdown
function getEmployeesForDropdown($conn) {
    $sql = "SELECT e.employee_id, e.first_name, e.last_name, e.email, 
            d.department_name
            FROM EMPLOYEE e 
            LEFT JOIN DEPARTMENT d ON e.department_id = d.department_id
            ORDER BY e.first_name";
    return $conn->query($sql);
}

// Function to get departments for dropdown
function getDepartmentsForDropdown($conn) {
    $sql = "SELECT department_id, department_name FROM DEPARTMENT ORDER BY department_name";
    return $conn->query($sql);
}

// Function to get notification statistics
function getNotificationStats($conn) {
    $stats = [];
    
    // Total notifications
    $sql = "SELECT COUNT(*) as total FROM NOTIFICATION";
    $result = $conn->query($sql);
    $stats['total'] = $result->fetch_assoc()['total'];
    
    // Unread notifications
    $sql = "SELECT COUNT(*) as unread FROM NOTIFICATION WHERE is_read = 0";
    $result = $conn->query($sql);
    $stats['unread'] = $result->fetch_assoc()['unread'];
    
    // Notifications by type
    $sql = "SELECT type, COUNT(*) as count FROM NOTIFICATION GROUP BY type";
    $result = $conn->query($sql);
    $stats['by_type'] = [];
    while ($row = $result->fetch_assoc()) {
        $stats['by_type'][$row['type']] = $row['count'];
    }
    
    // Set default values for missing types
    $default_types = ['info', 'success', 'warning', 'error', 'reminder'];
    foreach ($default_types as $type) {
        if (!isset($stats['by_type'][$type])) {
            $stats['by_type'][$type] = 0;
        }
    }
    
    return $stats;
}

// ====================== HANDLE POST REQUESTS ======================

$message = '';
$message_type = '';

// Handle sending new notification (admin only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_notification']) && $is_admin) {
    $title = trim($_POST['title']);
    $message_text = trim($_POST['message']);
    $type = $_POST['type'];
    $target_type = $_POST['target_type'];
    
    $success = false;
    
    switch ($target_type) {
        case 'single':
            $employee_id = $_POST['employee_id'];
            if ($employee_id) {
                $success = sendNotification($conn, $employee_id, $title, $message_text, $type);
            }
            break;
            
        case 'department':
            $department_id = $_POST['department_id'];
            if ($department_id) {
                $success = sendNotificationToDepartment($conn, $department_id, $title, $message_text, $type);
            }
            break;
            
        case 'all':
            $success = sendNotificationToAll($conn, $title, $message_text, $type);
            break;
    }
    
    if ($success) {
        $message = '✅ Notification sent successfully!';
        $message_type = 'success';
    } else {
        $message = '❌ Failed to send notification. Please try again.';
        $message_type = 'error';
    }
}

// Handle marking notification as read
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mark_read'])) {
    $notification_id = $_POST['notification_id'];
    if (markAsRead($conn, $notification_id)) {
        $message = '✅ Notification marked as read.';
        $message_type = 'success';
    }
}

// Handle marking all as read
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mark_all_read'])) {
    if (markAllAsRead($conn)) {
        $message = '✅ All notifications marked as read.';
        $message_type = 'success';
    }
}

// Handle deleting notification
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_notification'])) {
    $notification_id = $_POST['notification_id'];
    if (deleteNotification($conn, $notification_id)) {
        $message = '✅ Notification deleted successfully.';
        $message_type = 'success';
    }
}

// ====================== GET NOTIFICATIONS ======================

$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 20;
$offset = ($page - 1) * $limit;

$filter = isset($_GET['filter']) ? $_GET['filter'] : 'all';
$type_filter = isset($_GET['type']) ? $_GET['type'] : '';

// Build filter query
$filter_sql = "";
if ($filter === 'unread') {
    $filter_sql = " AND is_read = 0";
} elseif ($filter === 'read') {
    $filter_sql = " AND is_read = 1";
}

if ($type_filter && in_array($type_filter, ['info', 'warning', 'success', 'error', 'reminder'])) {
    $filter_sql .= " AND type = '$type_filter'";
}

// Get notifications with filters
$sql = "SELECT n.*, 
        e.first_name, e.last_name, e.email,
        d.department_name
        FROM NOTIFICATION n 
        LEFT JOIN EMPLOYEE e ON n.employee_id = e.employee_id
        LEFT JOIN DEPARTMENT d ON e.department_id = d.department_id
        WHERE 1=1 $filter_sql
        ORDER BY n.created_date DESC LIMIT ? OFFSET ?";

$stmt = $conn->prepare($sql);
$stmt->bind_param("ii", $limit, $offset);
$stmt->execute();
$notifications = $stmt->get_result();

// Get total count for pagination
$count_sql = "SELECT COUNT(*) as total FROM NOTIFICATION WHERE 1=1 $filter_sql";
$count_result = $conn->query($count_sql);
$total_notifications = $count_result->fetch_assoc()['total'];
$total_pages = ceil($total_notifications / $limit);

// Get notification statistics
$stats = getNotificationStats($conn);

// Get employees and departments for forms
$employees = getEmployeesForDropdown($conn);
$departments = getDepartmentsForDropdown($conn);

// Check for selected notification to view
$selected_notification = null;
if (isset($_GET['view']) && is_numeric($_GET['view'])) {
    $selected_notification = getNotificationById($conn, $_GET['view']);
    if ($selected_notification) {
        // Mark as read when viewed
        markAsRead($conn, $_GET['view']);
    }
}
?>

<!-- ========== PAGE HEADER ========== -->
<div class="notifications-header">
    <div class="header-left">
        <h1>
            <i class="fas fa-bell" style="color: var(--accent);"></i> 
            Notifications Center
        </h1>
        <p class="header-subtitle">
            <span class="badge badge-warning"><?php echo $stats['unread']; ?> unread</span>
            <span class="badge badge-secondary"><?php echo $stats['total']; ?> total</span>
        </p>
    </div>
    <div class="header-actions">
        <?php if ($is_admin): ?>

        <button class="btn btn-primary" onclick="openSendNotificationModal()">
            <i class="fas fa-paper-plane"></i> Send Notification
        </button>
        <?php endif; ?>
        <form method="POST" style="display: inline;">
            <button type="submit" name="mark_all_read" class="btn btn-outline">
                <i class="fas fa-check-double"></i> Mark All Read
            </button>
        </form>
    </div>
</div>

<!-- ========== MESSAGE DISPLAY ========== -->
<?php if ($message): ?>
<div class="alert-modern alert-<?php echo $message_type; ?>">
    <i class="fas fa-<?php echo $message_type === 'success' ? 'check-circle' : 'exclamation-circle'; ?>"></i>
    <span><?php echo $message; ?></span>
    <button class="alert-close" onclick="this.parentElement.remove()">&times;</button>
</div>
<?php endif; ?>

<!-- ========== NOTIFICATIONS LAYOUT ========== -->
<div class="notifications-layout">
    <!-- Sidebar with filters and stats -->
    <div class="notifications-sidebar">
        <!-- Quick Stats -->
        <div class="sidebar-card">
            <h3><i class="fas fa-chart-pie"></i> Overview</h3>
            <div class="stats-mini">
                <div class="stat-mini-item">
                    <span class="stat-mini-label">Total</span>
                    <span class="stat-mini-value"><?php echo $stats['total']; ?></span>
                </div>
                <div class="stat-mini-item">
                    <span class="stat-mini-label">Unread</span>
                    <span class="stat-mini-value" style="color: var(--warning);"><?php echo $stats['unread']; ?></span>
                </div>
                <div class="stat-mini-item">
                    <span class="stat-mini-label">Read</span>
                    <span class="stat-mini-value" style="color: var(--success);"><?php echo $stats['total'] - $stats['unread']; ?></span>
                </div>
            </div>
        </div>
        
        <!-- Filter by Type -->
        <div class="sidebar-card">
            <h3><i class="fas fa-filter"></i> Filter by Type</h3>
            <div class="filter-buttons">
                <a href="?filter=<?php echo $filter; ?>" class="filter-btn <?php echo !$type_filter ? 'active' : ''; ?>">
                    All Types
                </a>
                <a href="?filter=<?php echo $filter; ?>&type=info" class="filter-btn type-info <?php echo $type_filter === 'info' ? 'active' : ''; ?>">
                    <i class="fas fa-info-circle"></i> Info
                    <span class="count"><?php echo $stats['by_type']['info']; ?></span>
                </a>
                <a href="?filter=<?php echo $filter; ?>&type=success" class="filter-btn type-success <?php echo $type_filter === 'success' ? 'active' : ''; ?>">
                    <i class="fas fa-check-circle"></i> Success
                    <span class="count"><?php echo $stats['by_type']['success']; ?></span>
                </a>
                <a href="?filter=<?php echo $filter; ?>&type=warning" class="filter-btn type-warning <?php echo $type_filter === 'warning' ? 'active' : ''; ?>">
                    <i class="fas fa-exclamation-triangle"></i> Warning
                    <span class="count"><?php echo $stats['by_type']['warning']; ?></span>
                </a>
                <a href="?filter=<?php echo $filter; ?>&type=error" class="filter-btn type-error <?php echo $type_filter === 'error' ? 'active' : ''; ?>">
                    <i class="fas fa-times-circle"></i> Error
                    <span class="count"><?php echo $stats['by_type']['error']; ?></span>
                </a>
                <a href="?filter=<?php echo $filter; ?>&type=reminder" class="filter-btn type-reminder <?php echo $type_filter === 'reminder' ? 'active' : ''; ?>">
                    <i class="fas fa-clock"></i> Reminder
                    <span class="count"><?php echo $stats['by_type']['reminder']; ?></span>
                </a>
            </div>
        </div>
        
        <!-- Filter by Status -->
        <div class="sidebar-card">
            <h3><i class="fas fa-bookmark"></i> Filter by Status</h3>
            <div class="filter-links">
                <a href="?filter=all" class="filter-link <?php echo $filter === 'all' ? 'active' : ''; ?>">
                    <i class="fas fa-list"></i> All Notifications
                    <span class="count"><?php echo $stats['total']; ?></span>
                </a>
                <a href="?filter=unread" class="filter-link <?php echo $filter === 'unread' ? 'active' : ''; ?>">
                    <i class="fas fa-envelope"></i> Unread
                    <span class="count"><?php echo $stats['unread']; ?></span>
                </a>
                <a href="?filter=read" class="filter-link <?php echo $filter === 'read' ? 'active' : ''; ?>">
                    <i class="fas fa-envelope-open"></i> Read
                    <span class="count"><?php echo $stats['total'] - $stats['unread']; ?></span>
                </a>
            </div>
        </div>
    </div>
    
    <!-- Main Content - Notifications List -->
    <div class="notifications-main">
        <!-- Selected Notification View (if any) -->
        <?php if ($selected_notification): ?>
        <div class="notification-detail-view">
            <div class="detail-header">
                <h2>Notification Details</h2>
                <a href="notifications.php?filter=<?php echo $filter; ?>&type=<?php echo $type_filter; ?>" class="btn btn-outline btn-sm">
                    <i class="fas fa-arrow-left"></i> Back to List
                </a>
            </div>
            <div class="detail-card">
                <div class="detail-type-badge type-<?php echo $selected_notification['type']; ?>">
                    <i class="fas fa-<?php 
                        echo $selected_notification['type'] == 'success' ? 'check-circle' : 
                            ($selected_notification['type'] == 'warning' ? 'exclamation-triangle' : 
                            ($selected_notification['type'] == 'error' ? 'times-circle' : 
                            ($selected_notification['type'] == 'reminder' ? 'clock' : 'info-circle'))); 
                    ?>"></i>
                    <?php echo ucfirst($selected_notification['type']); ?>
                </div>
                
                <h3 class="detail-title"><?php echo htmlspecialchars($selected_notification['title']); ?></h3>
                
                <div class="detail-meta">
                    <span><i class="fas fa-user"></i> To: <?php echo htmlspecialchars($selected_notification['first_name'] . ' ' . $selected_notification['last_name']); ?></span>
                    <span><i class="fas fa-building"></i> <?php echo htmlspecialchars($selected_notification['department_name'] ?? 'No Department'); ?></span>
                    <span><i class="fas fa-clock"></i> <?php echo date('F j, Y, g:i a', strtotime($selected_notification['created_date'])); ?></span>
                    <?php if ($selected_notification['related_entity']): ?>
                    <span><i class="fas fa-link"></i> Related: <?php echo ucfirst($selected_notification['related_entity']); ?> #<?php echo $selected_notification['related_entity_id']; ?></span>
                    <?php endif; ?>
                </div>
                
                <div class="detail-message">
                    <?php echo nl2br(htmlspecialchars($selected_notification['message'])); ?>
                </div>
                
                <div class="detail-actions">
                    <form method="POST" style="display: inline;">
                        <input type="hidden" name="notification_id" value="<?php echo $selected_notification['notification_id']; ?>">
                        <button type="submit" name="delete_notification" class="btn btn-danger" onclick="return confirm('Are you sure you want to delete this notification?')">
                            <i class="fas fa-trash"></i> Delete
                        </button>
                    </form>
                    <a href="notifications.php?filter=<?php echo $filter; ?>&type=<?php echo $type_filter; ?>" class="btn btn-outline">Back to List</a>
                </div>
            </div>
        </div>
        <?php endif; ?>
        
        <!-- Notifications List -->
        <div class="notifications-list" <?php echo $selected_notification ? 'style="display: none;"' : ''; ?>>
            <div class="list-header">
                <h3>
                    <i class="fas fa-list-ul"></i> 
                    Notifications 
                    <?php if ($filter !== 'all'): ?>
                    <span class="filter-indicator">(<?php echo ucfirst($filter); ?>)</span>
                    <?php endif; ?>
                    <?php if ($type_filter): ?>
                    <span class="filter-indicator">(Type: <?php echo ucfirst($type_filter); ?>)</span>
                    <?php endif; ?>
                </h3>
                <span class="list-count"><?php echo $total_notifications; ?> items</span>
            </div>
            
            <?php if ($notifications && $notifications->num_rows > 0): ?>
                <?php while($notif = $notifications->fetch_assoc()): ?>
                <div class="notification-item <?php echo !$notif['is_read'] ? 'unread' : ''; ?>" 
                     onclick="window.location.href='notifications.php?view=<?php echo $notif['notification_id']; ?>&filter=<?php echo $filter; ?>&type=<?php echo $type_filter; ?>'">
                    
                    <!-- Notification Icon -->
                    <div class="notif-icon type-<?php echo $notif['type']; ?>">
                        <i class="fas fa-<?php 
                            echo $notif['type'] == 'success' ? 'check-circle' : 
                                ($notif['type'] == 'warning' ? 'exclamation-triangle' : 
                                ($notif['type'] == 'error' ? 'times-circle' : 
                                ($notif['type'] == 'reminder' ? 'clock' : 'info-circle'))); 
                        ?>"></i>
                    </div>
                    
                    <!-- Notification Content -->
                    <div class="notif-content">
                        <div class="notif-header">
                            <h4 class="notif-title">
                                <?php echo htmlspecialchars($notif['title']); ?>
                                <?php if (!$notif['is_read']): ?>
                                <span class="unread-dot"></span>
                                <?php endif; ?>
                            </h4>
                            <span class="notif-time">
                                <?php 
                                $time = strtotime($notif['created_date']);
                                $now = time();
                                $diff = $now - $time;
                                
                                if ($diff < 60) {
                                    echo 'Just now';
                                } elseif ($diff < 3600) {
                                    echo floor($diff / 60) . ' min ago';
                                } elseif ($diff < 86400) {
                                    echo floor($diff / 3600) . ' hours ago';
                                } elseif ($diff < 604800) {
                                    echo floor($diff / 86400) . ' days ago';
                                } else {
                                    echo date('M d', $time);
                                }
                                ?>
                            </span>
                        </div>
                        
                        <p class="notif-message">
                            <?php 
                            $message = htmlspecialchars($notif['message']);
                            echo strlen($message) > 100 ? substr($message, 0, 100) . '...' : $message;
                            ?>
                        </p>
                        
                        <div class="notif-footer">
                            <span class="notif-recipient">
                                <i class="fas fa-user"></i> 
                                <?php echo htmlspecialchars($notif['first_name'] . ' ' . $notif['last_name']); ?>
                                <?php if ($notif['department_name']): ?>
                                <span class="dept-badge"><?php echo htmlspecialchars($notif['department_name']); ?></span>
                                <?php endif; ?>
                            </span>
                            
                            <div class="notif-actions" onclick="event.stopPropagation()">
                                <?php if (!$notif['is_read']): ?>
                                <form method="POST" style="display: inline;">
                                    <input type="hidden" name="notification_id" value="<?php echo $notif['notification_id']; ?>">
                                    <button type="submit" name="mark_read" class="action-btn" title="Mark as read">
                                        <i class="fas fa-check"></i>
                                    </button>
                                </form>
                                <?php endif; ?>
                                
                                <form method="POST" style="display: inline;" onsubmit="return confirm('Are you sure you want to delete this notification?')">
                                    <input type="hidden" name="notification_id" value="<?php echo $notif['notification_id']; ?>">
                                    <button type="submit" name="delete_notification" class="action-btn" title="Delete">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endwhile; ?>
                
                <!-- Pagination -->
                <?php if ($total_pages > 1): ?>
                <div class="pagination">
                    <?php if ($page > 1): ?>
                    <a href="?page=<?php echo ($page - 1); ?>&filter=<?php echo $filter; ?>&type=<?php echo $type_filter; ?>" class="page-btn">
                        <i class="fas fa-chevron-left"></i> Previous
                    </a>
                    <?php endif; ?>
                    
                    <?php 
                    $start = max(1, $page - 2);
                    $end = min($total_pages, $page + 2);
                    
                    if ($start > 1) {
                        echo '<a href="?page=1&filter=' . $filter . '&type=' . $type_filter . '" class="page-btn">1</a>';
                        if ($start > 2) {
                            echo '<span class="page-dots">...</span>';
                        }
                    }
                    
                    for ($i = $start; $i <= $end; $i++): 
                    ?>
                        <?php if ($i == $page): ?>
                        <span class="page-btn active"><?php echo $i; ?></span>
                        <?php else: ?>
                        <a href="?page=<?php echo $i; ?>&filter=<?php echo $filter; ?>&type=<?php echo $type_filter; ?>" class="page-btn"><?php echo $i; ?></a>
                        <?php endif; ?>
                    <?php endfor; ?>
                    
                    <?php if ($end < $total_pages): ?>
                        <?php if ($end < $total_pages - 1): ?>
                        <span class="page-dots">...</span>
                        <?php endif; ?>
                        <a href="?page=<?php echo $total_pages; ?>&filter=<?php echo $filter; ?>&type=<?php echo $type_filter; ?>" class="page-btn"><?php echo $total_pages; ?></a>
                    <?php endif; ?>
                    
                    <?php if ($page < $total_pages): ?>
                    <a href="?page=<?php echo ($page + 1); ?>&filter=<?php echo $filter; ?>&type=<?php echo $type_filter; ?>" class="page-btn">
                        Next <i class="fas fa-chevron-right"></i>
                    </a>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
                
            <?php else: ?>
                <!-- Empty State -->
                <div class="empty-state">
                    <div class="empty-icon">
                        <i class="fas fa-bell-slash"></i>
                    </div>
                    <h3>No notifications found</h3>
                    <p>There are no notifications matching your current filters.</p>
                    <?php if ($filter !== 'all' || $type_filter): ?>
                    <a href="notifications.php" class="btn btn-primary">Clear Filters</a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>





<!-- ========== SEND NOTIFICATION MODAL (ADMIN ONLY) ========== -->
<?php if ($is_admin): ?>
<div class="modal" id="sendNotificationModal">
    <div class="modal-card modal-lg">
        <div class="modal-header" style="background: var(--primary-gradient, linear-gradient(145deg, #00b4b3, #008080));">
            <h3><i class="fas fa-paper-plane"></i> Send New Notification</h3>
            <button class="close-modal" onclick="closeSendNotificationModal()">&times;</button>
        </div>
        <form method="POST" action="" id="notificationForm">
            <div class="modal-body">
                <!-- Target Selection Section -->
                <div class="form-section">
                    <h4>1. Select Recipients</h4>
                    <div class="target-options">
                        <div class="target-option">
                            <input type="radio" name="target_type" id="target_single" value="single" checked onchange="toggleTargetFields()">
                            <label for="target_single">
                                <i class="fas fa-user"></i>
                                <span>Single Employee</span>
                            </label>
                        </div>
                        <div class="target-option">
                            <input type="radio" name="target_type" id="target_department" value="department" onchange="toggleTargetFields()">
                            <label for="target_department">
                                <i class="fas fa-building"></i>
                                <span>Department</span>
                            </label>
                        </div>
                        <div class="target-option">
                            <input type="radio" name="target_type" id="target_all" value="all" onchange="toggleTargetFields()">
                            <label for="target_all">
                                <i class="fas fa-users"></i>
                                <span>All Employees</span>
                            </label>
                        </div>
                    </div>
                    
                    <!-- Single Employee Selection Field -->
                    <div class="target-field" id="field_single">
                        <label class="field-label">Select Employee</label>
                        <select name="employee_id" class="form-control">
                            <option value="">-- Choose Employee --</option>
                            <?php 
                            // Reset employees pointer
                            $employees = getEmployeesForDropdown($conn);
                            if ($employees): while($emp = $employees->fetch_assoc()): 
                            ?>
                            <option value="<?php echo $emp['employee_id']; ?>">
                                <?php echo htmlspecialchars($emp['first_name'] . ' ' . $emp['last_name']); ?>
                                <?php if ($emp['department_name']): ?> - <?php echo htmlspecialchars($emp['department_name']); ?><?php endif; ?>
                            </option>
                            <?php endwhile; endif; ?>
                        </select>
                    </div>
                    
                    <!-- Department Selection Field -->
                    <div class="target-field" id="field_department" style="display: none;">
                        <label class="field-label">Select Department</label>
                        <select name="department_id" class="form-control">
                            <option value="">-- Choose Department --</option>
                            <?php 
                            // Reset departments pointer
                            $departments = getDepartmentsForDropdown($conn);
                            if ($departments): while($dept = $departments->fetch_assoc()): 
                            ?>
                            <option value="<?php echo $dept['department_id']; ?>">
                                <?php echo htmlspecialchars($dept['department_name']); ?>
                            </option>
                            <?php endwhile; endif; ?>
                        </select>
                    </div>
                </div>
                
                <!-- Notification Details Section -->
                <div class="form-section">
                    <h4>2. Notification Details</h4>
                    
                    <div class="form-row" style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem;">
                        <div class="form-group">
                            <label style="font-weight: 600; font-size: 0.85rem;">Notification Type</label>
                            <select name="type" class="form-control" onchange="updatePreview()">
                                <option value="info">📢 Information</option>
                                <option value="success">✅ Success</option>
                                <option value="warning">⚠️ Warning</option>
                                <option value="error">❌ Error</option>
                                <option value="reminder">⏰ Reminder</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label style="font-weight: 600; font-size: 0.85rem;">Title</label>
                        <input type="text" name="title" class="form-control" required 
                               placeholder="e.g., System Update, Training Reminder, etc." oninput="updatePreview()">
                    </div>
                    
                    <div class="form-group">
                        <label style="font-weight: 600; font-size: 0.85rem;">Message</label>
                        <textarea name="message" class="form-control" rows="5" required 
                                  placeholder="Write your notification message here..." 
                                  oninput="updatePreview(); updateCharCount(this);" maxlength="500"></textarea>
                        <div class="char-counter">
                            <span id="charCount">0</span>/500 characters
                        </div>
                    </div>
                    
                    <!-- Optional Settings -->
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; margin-top: 1rem;">
                        <div class="form-group">
                            <label style="font-weight: 600; font-size: 0.85rem;">Priority</label>
                            <select name="priority" class="form-control">
                                <option value="normal">🟢 Normal</option>
                                <option value="high">🔴 High</option>
                                <option value="urgent">🟠 Urgent</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label style="font-weight: 600; font-size: 0.85rem;">Expires After</label>
                            <select name="expiry" class="form-control">
                                <option value="7">7 Days</option>
                                <option value="30">30 Days</option>
                                <option value="never">Never</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label class="checkbox-label">
                            <input type="checkbox" name="send_email" value="1"> 
                            <i class="fas fa-envelope"></i> Also send as email notification
                        </label>
                    </div>
                </div>
                
                <!-- Preview Section -->
                <div class="form-section preview-section">
                    <h4>3. Preview</h4>
                    <div class="preview-card" id="previewCard">
                        <div class="preview-icon type-info" id="previewIcon">
                            <i class="fas fa-info-circle"></i>
                        </div>
                        <div class="preview-content">
                            <div class="preview-title" id="previewTitle">Notification Title</div>
                            <div class="preview-message" id="previewMessage">Your message will appear here...</div>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeSendNotificationModal()">Cancel</button>
                <button type="submit" name="send_notification" class="btn btn-primary">
                    <i class="fas fa-paper-plane"></i> Send Notification
                </button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<style>
/* ========== NOTIFICATIONS PAGE STYLES ========== */

/* Header Styles */
.notifications-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 2rem;
    flex-wrap: wrap;
    gap: 1rem;
}

.header-left h1 {
    font-size: 2rem;
    font-weight: 700;
    color: var(--gray-900);
    margin-bottom: 0.5rem;
    display: flex;
    align-items: center;
    gap: 12px;
}

.header-subtitle {
    display: flex;
    gap: 8px;
}

.header-actions {
    display: flex;
    gap: 12px;
}

/* Layout */
.notifications-layout {
    display: grid;
    grid-template-columns: 280px 1fr;
    gap: 2rem;
    margin-bottom: 2rem;
}

/* Sidebar Styles */
.notifications-sidebar {
    display: flex;
    flex-direction: column;
    gap: 1.5rem;
}

.sidebar-card {
    background: white;
    border-radius: 28px;
    padding: 1.5rem;
    box-shadow: var(--shadow);
    border: 1px solid var(--gray-200);
    transition: 0.3s;
}

.sidebar-card:hover {
    box-shadow: var(--shadow-lg);
}

.sidebar-card h3 {
    font-size: 1rem;
    font-weight: 700;
    color: var(--gray-700);
    margin-bottom: 1.2rem;
    display: flex;
    align-items: center;
    gap: 8px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

/* Mini Stats */
.stats-mini {
    display: flex;
    justify-content: space-between;
    gap: 10px;
}

.stat-mini-item {
    text-align: center;
    flex: 1;
    padding: 0.8rem 0.5rem;
    background: var(--gray-50);
    border-radius: 20px;
}

.stat-mini-label {
    display: block;
    font-size: 0.7rem;
    color: var(--gray-500);
    margin-bottom: 4px;
}

.stat-mini-value {
    font-size: 1.4rem;
    font-weight: 700;
    color: var(--gray-800);
}

/* Filter Buttons */
.filter-buttons {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.filter-btn {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 0.8rem 1rem;
    border-radius: 20px;
    color: var(--gray-700);
    text-decoration: none;
    transition: 0.2s;
    font-size: 0.9rem;
    position: relative;
}

.filter-btn:hover {
    background: var(--gray-100);
}

.filter-btn.active {
    background: var(--accent-soft);
    color: var(--accent);
    font-weight: 600;
}

.filter-btn .count {
    margin-left: auto;
    background: var(--gray-200);
    padding: 2px 8px;
    border-radius: 30px;
    font-size: 0.75rem;
    font-weight: 600;
}

.filter-btn.type-info.active { background: rgba(52, 152, 219, 0.1); color: #3498db; }
.filter-btn.type-success.active { background: rgba(46, 204, 113, 0.1); color: #2ecc71; }
.filter-btn.type-warning.active { background: rgba(230, 138, 46, 0.1); color: #e68a2e; }
.filter-btn.type-error.active { background: rgba(194, 65, 60, 0.1); color: #c2413c; }
.filter-btn.type-reminder.active { background: rgba(155, 89, 182, 0.1); color: #9b59b6; }

/* Filter Links */
.filter-links {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.filter-link {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 0.8rem 1rem;
    border-radius: 20px;
    color: var(--gray-700);
    text-decoration: none;
    transition: 0.2s;
}

.filter-link:hover {
    background: var(--gray-100);
}

.filter-link.active {
    background: var(--accent-soft);
    color: var(--accent);
    font-weight: 600;
}

.filter-link .count {
    margin-left: auto;
    color: var(--gray-500);
    font-size: 0.8rem;
}

/* Notifications List */
.notifications-main {
    background: white;
    border-radius: 36px;
    padding: 1.8rem;
    box-shadow: var(--shadow);
    border: 1px solid var(--gray-200);
}

.list-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 1.5rem;
    padding-bottom: 1rem;
    border-bottom: 2px solid var(--gray-100);
}

.list-header h3 {
    font-size: 1.2rem;
    font-weight: 700;
    color: var(--gray-800);
    display: flex;
    align-items: center;
    gap: 8px;
}

.filter-indicator {
    font-size: 0.8rem;
    background: var(--gray-100);
    padding: 4px 10px;
    border-radius: 30px;
    color: var(--gray-600);
    font-weight: normal;
}

.list-count {
    color: var(--gray-500);
    font-size: 0.85rem;
}

.notification-item {
    display: flex;
    gap: 1.2rem;
    padding: 1.2rem;
    border-radius: 24px;
    background: white;
    border: 1px solid var(--gray-200);
    margin-bottom: 1rem;
    transition: all 0.3s;
    cursor: pointer;
    position: relative;
}

.notification-item:hover {
    transform: translateX(4px);
    box-shadow: var(--shadow);
    border-color: var(--accent);
}

.notification-item.unread {
    background: linear-gradient(to right, rgba(0, 180, 179, 0.02), white);
    border-left: 4px solid var(--accent);
}

.notif-icon {
    width: 50px;
    height: 50px;
    border-radius: 18px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.4rem;
    flex-shrink: 0;
}

.notif-icon.type-info { background: rgba(52, 152, 219, 0.15); color: #3498db; }
.notif-icon.type-success { background: rgba(46, 204, 113, 0.15); color: #2ecc71; }
.notif-icon.type-warning { background: rgba(230, 138, 46, 0.15); color: #e68a2e; }
.notif-icon.type-error { background: rgba(194, 65, 60, 0.15); color: #c2413c; }
.notif-icon.type-reminder { background: rgba(155, 89, 182, 0.15); color: #9b59b6; }

.notif-content {
    flex: 1;
}

.notif-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    margin-bottom: 0.5rem;
}

.notif-title {
    font-size: 1rem;
    font-weight: 600;
    color: var(--gray-800);
    display: flex;
    align-items: center;
    gap: 8px;
}

.unread-dot {
    width: 8px;
    height: 8px;
    background: var(--accent);
    border-radius: 50%;
    display: inline-block;
}

.notif-time {
    font-size: 0.75rem;
    color: var(--gray-500);
}

.notif-message {
    font-size: 0.9rem;
    color: var(--gray-600);
    margin-bottom: 0.8rem;
    line-height: 1.5;
}

.notif-footer {
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.notif-recipient {
    font-size: 0.8rem;
    color: var(--gray-500);
    display: flex;
    align-items: center;
    gap: 6px;
}

.dept-badge {
    background: var(--gray-100);
    padding: 2px 8px;
    border-radius: 30px;
    font-size: 0.7rem;
    color: var(--gray-600);
}

.notif-actions {
    display: flex;
    gap: 6px;
    opacity: 0;
    transition: opacity 0.2s;
}

.notification-item:hover .notif-actions {
    opacity: 1;
}

.action-btn {
    width: 32px;
    height: 32px;
    border-radius: 12px;
    border: 1px solid var(--gray-200);
    background: white;
    color: var(--gray-600);
    cursor: pointer;
    transition: 0.2s;
    display: inline-flex;
    align-items: center;
    justify-content: center;
}

.action-btn:hover {
    background: var(--accent);
    color: white;
    border-color: var(--accent);
}

.action-btn[type="submit"]:hover[name="delete_notification"] {
    background: var(--danger);
    border-color: var(--danger);
}

/* Detail View */
.notification-detail-view {
    margin-bottom: 2rem;
}

.detail-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 1.5rem;
}

.detail-header h2 {
    font-size: 1.4rem;
    font-weight: 700;
    color: var(--gray-800);
}

.detail-card {
    background: var(--gray-50);
    border-radius: 32px;
    padding: 2rem;
    border: 1px solid var(--gray-200);
}

.detail-type-badge {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 0.5rem 1.2rem;
    border-radius: 50px;
    font-weight: 600;
    margin-bottom: 1.5rem;
}

.detail-type-badge.type-info { background: rgba(52, 152, 219, 0.15); color: #3498db; }
.detail-type-badge.type-success { background: rgba(46, 204, 113, 0.15); color: #2ecc71; }
.detail-type-badge.type-warning { background: rgba(230, 138, 46, 0.15); color: #e68a2e; }
.detail-type-badge.type-error { background: rgba(194, 65, 60, 0.15); color: #c2413c; }
.detail-type-badge.type-reminder { background: rgba(155, 89, 182, 0.15); color: #9b59b6; }

.detail-title {
    font-size: 1.8rem;
    font-weight: 700;
    color: var(--gray-900);
    margin-bottom: 1rem;
}

.detail-meta {
    display: flex;
    gap: 2rem;
    margin-bottom: 2rem;
    color: var(--gray-600);
    font-size: 0.9rem;
    flex-wrap: wrap;
}

.detail-meta span {
    display: flex;
    align-items: center;
    gap: 6px;
}

.detail-message {
    font-size: 1.1rem;
    line-height: 1.8;
    color: var(--gray-700);
    background: white;
    padding: 2rem;
    border-radius: 24px;
    margin-bottom: 2rem;
    white-space: pre-wrap;
}

.detail-actions {
    display: flex;
    gap: 1rem;
    justify-content: flex-end;
}

/* Empty State */
.empty-state {
    text-align: center;
    padding: 4rem 2rem;
}

.empty-icon {
    width: 100px;
    height: 100px;
    background: var(--gray-100);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 3rem;
    color: var(--gray-400);
    margin: 0 auto 1.5rem;
}

.empty-state h3 {
    font-size: 1.4rem;
    color: var(--gray-700);
    margin-bottom: 0.5rem;
}

.empty-state p {
    color: var(--gray-500);
    margin-bottom: 2rem;
}

/* Pagination */
.pagination {
    display: flex;
    justify-content: center;
    align-items: center;
    gap: 6px;
    margin-top: 2rem;
    padding-top: 1.5rem;
    border-top: 1px solid var(--gray-200);
}

.page-btn {
    min-width: 40px;
    height: 40px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 0 12px;
    border-radius: 14px;
    background: white;
    border: 1px solid var(--gray-200);
    color: var(--gray-700);
    text-decoration: none;
    font-size: 0.9rem;
    transition: 0.2s;
}

.page-btn:hover {
    background: var(--gray-100);
    border-color: var(--gray-300);
}

.page-btn.active {
    background: var(--accent);
    color: white;
    border-color: var(--accent);
}

.page-dots {
    color: var(--gray-500);
    padding: 0 4px;
}

/* Modal Styles */
.modal {
    display: none;
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background: rgba(0,0,0,0.2);
    backdrop-filter: blur(8px);
    align-items: center;
    justify-content: center;
    z-index: 2000;
}

.modal-card {
    background: white;
    max-width: 600px;
    width: 90%;
    border-radius: 48px;
    box-shadow: var(--shadow-xl);
    overflow: hidden;
    animation: modalSlideIn 0.3s ease;
}

.modal-lg .modal-card {
    max-width: 700px;
}

@keyframes modalSlideIn {
    from { opacity: 0; transform: translateY(-30px); }
    to { opacity: 1; transform: translateY(0); }
}

.modal-header {
    padding: 1.8rem 2rem;
    background: linear-gradient(145deg, #00b4b3, #008080);
    color: white;
    display: flex;
    align-items: center;
    justify-content: space-between;
}

.modal-header h3 {
    font-size: 1.4rem;
    font-weight: 700;
    display: flex;
    align-items: center;
    gap: 12px;
}

.close-modal {
    background: rgba(255,255,255,0.2);
    border: none;
    color: white;
    width: 40px;
    height: 40px;
    border-radius: 50%;
    font-size: 1.5rem;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    transition: 0.2s;
}

.close-modal:hover {
    background: rgba(255,255,255,0.3);
    transform: rotate(90deg);
}

.modal-body {
    padding: 2rem;
    max-height: 70vh;
    overflow-y: auto;
}

.modal-footer {
    padding: 1.5rem 2rem;
    background: var(--gray-100);
    display: flex;
    gap: 1rem;
    justify-content: flex-end;
}

.form-section {
    margin-bottom: 2rem;
}

.form-section h4 {
    font-size: 1rem;
    font-weight: 700;
    color: var(--gray-700);
    margin-bottom: 1.2rem;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.form-group {
    margin-bottom: 1.2rem;
}

.form-group label {
    display: block;
    margin-bottom: 0.5rem;
    color: var(--gray-700);
    font-weight: 600;
    font-size: 0.85rem;
}

.form-control {
    width: 100%;
    padding: 0.9rem 1.2rem;
    border: 1.5px solid var(--gray-300);
    border-radius: 30px;
    font-size: 0.95rem;
    transition: var(--transition);
    font-family: 'Inter', sans-serif;
}

.form-control:focus {
    border-color: var(--accent);
    outline: none;
    box-shadow: 0 0 0 3px rgba(0,180,179,0.1);
}

textarea.form-control {
    resize: vertical;
    min-height: 100px;
    border-radius: 24px;
}

select.form-control {
    appearance: none;
    background-image: url("data:image/svg+xml;charset=UTF-8,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='currentColor' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3e%3cpolyline points='6 9 12 15 18 9'%3e%3c/polyline%3e%3c/svg%3e");
    background-repeat: no-repeat;
    background-position: right 1.2rem center;
    background-size: 1.2rem;
}

.target-options {
    display: flex;
    gap: 1rem;
    margin-bottom: 1.5rem;
}

.target-option {
    flex: 1;
}

.target-option input[type="radio"] {
    display: none;
}

.target-option label {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 8px;
    padding: 1rem;
    border: 2px solid var(--gray-200);
    border-radius: 24px;
    cursor: pointer;
    transition: 0.2s;
    text-align: center;
}

.target-option label i {
    font-size: 1.5rem;
    color: var(--gray-500);
}

.target-option label span {
    font-weight: 600;
    color: var(--gray-600);
}

.target-option input[type="radio"]:checked + label {
    border-color: var(--accent);
    background: var(--accent-soft);
}

.target-option input[type="radio"]:checked + label i {
    color: var(--accent);
}

.target-option input[type="radio"]:checked + label span {
    color: var(--accent);
}

.target-field {
    margin-top: 1rem;
    padding: 1rem;
    background: var(--gray-50);
    border-radius: 20px;
}

.field-label {
    display: block;
    font-size: 0.85rem;
    font-weight: 600;
    color: var(--gray-700);
    margin-bottom: 0.5rem;
}

.type-selector {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
}

.type-option input[type="radio"] {
    display: none;
}

.type-label {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 0.6rem 1.2rem;
    border-radius: 40px;
    font-size: 0.85rem;
    font-weight: 600;
    cursor: pointer;
    transition: 0.2s;
    border: 2px solid transparent;
}

.type-label.type-info {
    background: rgba(52, 152, 219, 0.1);
    color: #3498db;
}

.type-label.type-success {
    background: rgba(46, 204, 113, 0.1);
    color: #2ecc71;
}

.type-label.type-warning {
    background: rgba(230, 138, 46, 0.1);
    color: #e68a2e;
}

.type-label.type-error {
    background: rgba(194, 65, 60, 0.1);
    color: #c2413c;
}

.type-label.type-reminder {
    background: rgba(155, 89, 182, 0.1);
    color: #9b59b6;
}

.type-option input[type="radio"]:checked + .type-label {
    border-color: currentColor;
    transform: scale(1.05);
}

.char-counter {
    text-align: right;
    font-size: 0.8rem;
    color: var(--gray-500);
    margin-top: 0.5rem;
}

.checkbox-label {
    display: flex;
    align-items: center;
    gap: 8px;
    cursor: pointer;
}

.checkbox-label input[type="checkbox"] {
    width: 18px;
    height: 18px;
    cursor: pointer;
}

.preview-section {
    background: linear-gradient(145deg, var(--gray-50), white);
    padding: 1.5rem;
    border-radius: 28px;
}

.preview-card {
    display: flex;
    gap: 1rem;
    padding: 1rem;
    background: white;
    border-radius: 20px;
    box-shadow: var(--shadow-sm);
}

.preview-icon {
    width: 40px;
    height: 40px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.2rem;
}

.preview-icon.type-info { background: rgba(52, 152, 219, 0.15); color: #3498db; }
.preview-icon.type-success { background: rgba(46, 204, 113, 0.15); color: #2ecc71; }
.preview-icon.type-warning { background: rgba(230, 138, 46, 0.15); color: #e68a2e; }
.preview-icon.type-error { background: rgba(194, 65, 60, 0.15); color: #c2413c; }
.preview-icon.type-reminder { background: rgba(155, 89, 182, 0.15); color: #9b59b6; }

.preview-content {
    flex: 1;
}

.preview-title {
    font-weight: 700;
    color: var(--gray-800);
    margin-bottom: 0.2rem;
}

.preview-message {
    font-size: 0.9rem;
    color: var(--gray-600);
}

/* Alert Styles */
.alert-modern {
    padding: 1rem 1.5rem;
    border-radius: 50px;
    margin-bottom: 1.5rem;
    display: flex;
    align-items: center;
    gap: 12px;
    animation: slideDown 0.3s ease;
}

@keyframes slideDown {
    from { opacity: 0; transform: translateY(-20px); }
    to { opacity: 1; transform: translateY(0); }
}

.alert-success {
    background: rgba(46, 204, 113, 0.15);
    color: #2ecc71;
    border: 1px solid #2ecc71;
}

.alert-error {
    background: rgba(194, 65, 60, 0.15);
    color: #c2413c;
    border: 1px solid #c2413c;
}

.alert-close {
    margin-left: auto;
    background: none;
    border: none;
    color: currentColor;
    font-size: 1.2rem;
    cursor: pointer;
    opacity: 0.7;
}

.alert-close:hover {
    opacity: 1;
}

/* Badge Styles */
.badge {
    padding: 0.4rem 1rem;
    border-radius: 50px;
    font-size: 0.75rem;
    font-weight: 600;
    display: inline-block;
}

.badge-warning {
    background: rgba(230, 138, 46, 0.15);
    color: #e68a2e;
}

.badge-secondary {
    background: var(--gray-200);
    color: var(--gray-600);
}

/* Button Styles */
.btn-sm {
    padding: 0.4rem 1rem;
    font-size: 0.85rem;
}

/* Responsive Design */
@media (max-width: 1200px) {
    .notifications-layout {
        grid-template-columns: 240px 1fr;
        gap: 1.5rem;
    }
}

@media (max-width: 992px) {
    .notifications-layout {
        grid-template-columns: 1fr;
    }
    
    .notifications-sidebar {
        display: grid;
        grid-template-columns: repeat(2, 1fr);
    }
}

@media (max-width: 768px) {
    .notifications-header {
        flex-direction: column;
        align-items: flex-start;
    }
    
    .header-actions {
        width: 100%;
        flex-direction: column;
    }
    
    .header-actions .btn {
        width: 100%;
    }
    
    .notifications-sidebar {
        grid-template-columns: 1fr;
    }
    
    .detail-meta {
        flex-direction: column;
        gap: 0.5rem;
    }
    
    .target-options {
        flex-direction: column;
    }
    
    .modal-body {
        padding: 1.5rem;
    }
}

/* Animations */
@keyframes slideIn {
    from {
        opacity: 0;
        transform: translateX(20px);
    }
    to {
        opacity: 1;
        transform: translateX(0);
    }
}

.notification-item {
    animation: slideIn 0.3s ease;
}

.notification-item:nth-child(1) { animation-delay: 0.05s; }
.notification-item:nth-child(2) { animation-delay: 0.1s; }
.notification-item:nth-child(3) { animation-delay: 0.15s; }
.notification-item:nth-child(4) { animation-delay: 0.2s; }
.notification-item:nth-child(5) { animation-delay: 0.25s; }
</style>

<script>
// ========== MODAL FUNCTIONS ==========



function openSendNotificationModal() {
    document.getElementById('sendNotificationModal').style.display = 'flex';
    // Reset form
    document.getElementById('notificationForm').reset();
    // Show single employee field by default
    document.getElementById('field_single').style.display = 'block';
    document.getElementById('field_department').style.display = 'none';
    // Reset char count
    updateCharCount(document.querySelector('textarea[name="message"]'));
    // Update preview
    updatePreview();
}

function closeSendNotificationModal() {
    document.getElementById('sendNotificationModal').style.display = 'none';
}

// Toggle target fields based on selection
function toggleTargetFields() {
    const targetSingle = document.getElementById('target_single');
    const targetDepartment = document.getElementById('target_department');
    const targetAll = document.getElementById('target_all');
    
    document.getElementById('field_single').style.display = targetSingle.checked ? 'block' : 'none';
    document.getElementById('field_department').style.display = targetDepartment.checked ? 'block' : 'none';
}

// Update character count
function updateCharCount(textarea) {
    const charCount = document.getElementById('charCount');
    if (charCount && textarea) {
        charCount.textContent = textarea.value.length;
    }
}

// Live preview update
function updatePreview() {
    const titleInput = document.querySelector('input[name="title"]');
    const messageInput = document.querySelector('textarea[name="message"]');
    const typeSelect = document.querySelector('select[name="type"]');
    const previewTitle = document.getElementById('previewTitle');
    const previewMessage = document.getElementById('previewMessage');
    const previewIcon = document.getElementById('previewIcon');
    
    if (!previewTitle || !previewMessage || !previewIcon) return;
    
    const title = titleInput?.value || 'Notification Title';
    const message = messageInput?.value || 'Your message will appear here...';
    const type = typeSelect?.value || 'info';
    
    previewTitle.textContent = title;
    previewMessage.textContent = message;
    
    // Update icon based on type
    const iconMap = {
        'info': 'fa-info-circle',
        'success': 'fa-check-circle',
        'warning': 'fa-exclamation-triangle',
        'error': 'fa-times-circle',
        'reminder': 'fa-clock'
    };
    
    previewIcon.className = `preview-icon type-${type}`;
    previewIcon.innerHTML = `<i class="fas ${iconMap[type]}"></i>`;
}


// Add event listeners for preview
document.addEventListener('DOMContentLoaded', function() {
    const titleInput = document.querySelector('input[name="title"]');
    const messageInput = document.querySelector('textarea[name="message"]');
    const typeSelect = document.querySelector('select[name="type"]');
    
    if (titleInput) titleInput.addEventListener('input', updatePreview);
    if (messageInput) {
        messageInput.addEventListener('input', function() {
            updatePreview();
            updateCharCount(this);
        });
        // Limit characters
        messageInput.addEventListener('keypress', function(e) {
            if (this.value.length >= 500) {
                e.preventDefault();
            }
        });
    }
    if (typeSelect) typeSelect.addEventListener('change', updatePreview);
});

// Close modal when clicking outside
window.addEventListener('click', (e) => {
    const sendModal = document.getElementById('sendNotificationModal');

    if (e.target === sendModal) sendModal.style.display = 'none';
});

// Auto dismiss alerts
setTimeout(() => {
    document.querySelectorAll('.alert-modern').forEach(el => {
        el.style.transition = 'opacity 0.5s';
        el.style.opacity = '0';
        setTimeout(() => el.style.display = 'none', 500);
    });
}, 5000);

// Keyboard shortcuts
document.addEventListener('keydown', function(e) {
    // ESC to close modal
    if (e.key === 'Escape') {
        closeSendNotificationModal();
    }
    
    // Ctrl+N to open new notification (for admins)
    <?php if ($is_admin): ?>
    if (e.ctrlKey && e.key === 'n') {
        e.preventDefault();
        openSendNotificationModal();
    }
    <?php endif; ?>
});

 (() => {
  const toast = document.getElementById("toastNotification");
  if (!toast) return;

  const nid = toast.getAttribute("data-id");
  const lastShown = localStorage.getItem("lastToastId");

  // إذا نفس الإشعار انعرض قبل، لا تعرضه
  if (lastShown === nid) {
    toast.remove();
    return;
  }

  // سجّل أنه انعرض
  localStorage.setItem("lastToastId", nid);

  // اعرض التوست
  setTimeout(() => toast.classList.add("show"), 100);

  // بعد ما يطلع، علّمه read في الخلفية
  fetch("mark_notification_read.php", {
    method: "POST",
    headers: { "Content-Type": "application/x-www-form-urlencoded" },
    body: "notification_id=" + encodeURIComponent(nid)
  });

  // اخفاء بعد ثانيتين
  setTimeout(() => toast.classList.remove("show"), 2000);
})();
</script>

<?php
// Close connection
$conn->close();
?>