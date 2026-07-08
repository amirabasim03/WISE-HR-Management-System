<?php
// Include the frame which handles session and database connection
require_once 'frame.php';

// الحصول على اسم المدير من الجلسة
$admin_name = isset($_SESSION['first_name']) 
    ? $_SESSION['first_name'] 
    : (isset($_SESSION['admin_name']) ? $_SESSION['admin_name'] : "Admin");
    
// الحصول على معرف المدير من الجلسة
$admin_id = isset($_SESSION['admin_id']) ? $_SESSION['admin_id'] : 0;  // إذا لم يكن موجودًا، استخدم 0


// ====================== FUNCTIONS FOR DASHBOARD ======================

// Function to get employee count
function getEmployeeCount($conn) {
    $sql = "SELECT COUNT(*) as count FROM EMPLOYEE";
    $result = $conn->query($sql);
    return $result ? $result->fetch_assoc()['count'] : 0;
}

// Function to get training programs count
function getTrainingCount($conn) {
    $sql = "SELECT COUNT(*) as count FROM TRAINING_PROGRAM WHERE status IN ('upcoming', 'ongoing')";
    $result = $conn->query($sql);
    return $result ? $result->fetch_assoc()['count'] : 0;
}

// Function to get pending leave requests count
function getPendingLeavesCount($conn) {
    $sql = "SELECT COUNT(*) as count FROM LEAVE_REQUEST WHERE status = 'pending'";
    $result = $conn->query($sql);
    return $result ? $result->fetch_assoc()['count'] : 0;
}

// Function to get pending enrollments count
function getPendingEnrollmentsCount($conn) {
    $sql = "SELECT COUNT(*) as count FROM ENROLLMENT WHERE status = 'pending'";
    $result = $conn->query($sql);
    return $result ? $result->fetch_assoc()['count'] : 0;
}

// Function to get recent notifications
function getRecentNotifications($conn, $limit = 5) {
    $sql = "SELECT n.*, e.first_name, e.last_name 
            FROM NOTIFICATION n 
            LEFT JOIN EMPLOYEE e ON n.employee_id = e.employee_id 
            ORDER BY n.created_date DESC LIMIT ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $limit);
    $stmt->execute();
    return $stmt->get_result();
}

// Function to get recent activities
function getRecentActivities($conn, $limit = 5) {
    $sql = "SELECT 'leave' as type, l.leave_id as id, l.created_date as date, 
                   CONCAT(e.first_name, ' ', e.last_name) as employee_name,
                   CONCAT('Leave request: ', l.leave_type) as description, l.status
            FROM LEAVE_REQUEST l
            JOIN EMPLOYEE e ON l.employee_id = e.employee_id
            UNION ALL
            SELECT 'enrollment' as type, en.enrollment_id as id, en.enrollment_date as date,
                   CONCAT(e.first_name, ' ', e.last_name) as employee_name,
                   CONCAT('Enrolled in: ', t.program_name) as description, en.status
            FROM ENROLLMENT en
            JOIN EMPLOYEE e ON en.employee_id = e.employee_id
            JOIN TRAINING_PROGRAM t ON en.training_id = t.training_id
            ORDER BY date DESC LIMIT ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $limit);
    $stmt->execute();
    return $stmt->get_result();
}

// Function to get department distribution
function getDepartmentDistribution($conn) {
    $sql = "SELECT d.department_name, COUNT(e.employee_id) as employee_count 
            FROM DEPARTMENT d
            LEFT JOIN EMPLOYEE e ON d.department_id = e.department_id
            GROUP BY d.department_id
            ORDER BY employee_count DESC";
    return $conn->query($sql);
}

// Function to get monthly trends
function getMonthlyTrends($conn) {
    $sql = "SELECT 
                DATE_FORMAT(created_date, '%Y-%m') as month,
                COUNT(*) as count,
                'employee' as type
            FROM EMPLOYEE 
            WHERE created_date >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
            GROUP BY DATE_FORMAT(created_date, '%Y-%m')
            UNION ALL
            SELECT 
                DATE_FORMAT(enrollment_date, '%Y-%m') as month,
                COUNT(*) as count,
                'enrollment' as type
            FROM ENROLLMENT 
            WHERE enrollment_date >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
            GROUP BY DATE_FORMAT(enrollment_date, '%Y-%m')
            ORDER BY month";
    return $conn->query($sql);
}

// ====================== SEND ANNOUNCEMENT ======================


// ====================== GET DASHBOARD DATA ======================
$employee_count = getEmployeeCount($conn);
$training_count = getTrainingCount($conn);
$pending_leaves = getPendingLeavesCount($conn);
$pending_enrollments = getPendingEnrollmentsCount($conn);
$recent_notifications = getRecentNotifications($conn);
$recent_activities = getRecentActivities($conn);
$department_distribution = getDepartmentDistribution($conn);
$monthly_trends = getMonthlyTrends($conn);

// Get performance data for chart
$performance_sql = "SELECT 
    COUNT(CASE WHEN performance_status = 'excellent' THEN 1 END) as excellent,
    COUNT(CASE WHEN performance_status = 'good' THEN 1 END) as good,
    COUNT(CASE WHEN performance_status = 'average' THEN 1 END) as average,
    COUNT(CASE WHEN performance_status = 'needs_improvement' THEN 1 END) as needs_improvement,
    COUNT(CASE WHEN performance_status = 'poor' THEN 1 END) as poor
    FROM PROGRESS_TRACKING";
$performance_result = $conn->query($performance_sql);
$performance_data = $performance_result ? $performance_result->fetch_assoc() : [];

// Get enrollment status data
$enrollment_status_sql = "SELECT 
    COUNT(CASE WHEN status = 'pending' THEN 1 END) as pending,
    COUNT(CASE WHEN status = 'approved' THEN 1 END) as approved,
    COUNT(CASE WHEN status = 'rejected' THEN 1 END) as rejected,
    COUNT(CASE WHEN status = 'completed' THEN 1 END) as completed
    FROM ENROLLMENT";
$enrollment_status_result = $conn->query($enrollment_status_sql);
$enrollment_status_data = $enrollment_status_result ? $enrollment_status_result->fetch_assoc() : [];

// Process monthly trends for chart
$months = [];
$employee_trends = [];
$enrollment_trends = [];

if ($monthly_trends) {
    $trends_data = [];
    while ($row = $monthly_trends->fetch_assoc()) {
        $trends_data[$row['month']][$row['type']] = $row['count'];
    }
    
    foreach ($trends_data as $month => $data) {
        $months[] = date('M', strtotime($month . '-01'));
        $employee_trends[] = $data['employee'] ?? 0;
        $enrollment_trends[] = $data['enrollment'] ?? 0;
    }
}

// Process department data for chart
$dept_names = [];
$dept_counts = [];
if ($department_distribution) {
    while ($row = $department_distribution->fetch_assoc()) {
        $dept_names[] = $row['department_name'];
        $dept_counts[] = $row['employee_count'];
    }
    // Reset pointer
    $department_distribution = getDepartmentDistribution($conn);
}

// Mark that this is dashboard page for any specific logic
$is_dashboard = true;
?>

<!-- ========== DASHBOARD HEADER ========== -->
<div class="dashboard-header">
    <div class="greeting">
        <h1>Welcome back, <?php echo explode(' ', $admin_name)[0]; ?> 👋</h1>
        <p>
            <i class="fas fa-shield-alt" style="color: var(--accent);"></i> 
            Full system control · Real-time insights
        </p>
    </div>
    <div class="date-badge">
        <i class="fas fa-calendar-day" style="color: var(--accent);"></i> 
        <?php echo date('l, F j, Y'); ?>
    </div>
</div>

<!-- ========== STATS CARDS ========== -->
<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-info">
            <h4>Total Employees</h4>
            <div class="stat-number"><?php echo $employee_count; ?></div>
            <span class="stat-unit">active staff</span>
        </div>
        <div class="stat-icon"><i class="fas fa-user-tie"></i></div>
    </div>
    <div class="stat-card">
        <div class="stat-info">
            <h4>Training Programs</h4>
            <div class="stat-number"><?php echo $training_count; ?></div>
            <span class="stat-unit">active & upcoming</span>
        </div>
        <div class="stat-icon"><i class="fas fa-book-open"></i></div>
    </div>
    <div class="stat-card">
        <div class="stat-info">
            <h4>Pending Leaves</h4>
            <div class="stat-number" style="color: var(--warning);"><?php echo $pending_leaves; ?></div>
            <span class="stat-unit">require review</span>
        </div>
        <div class="stat-icon"><i class="fas fa-clock"></i></div>
    </div>
    <div class="stat-card">
        <div class="stat-info">
            <h4>Pending Enrollments</h4>
            <div class="stat-number" style="color: var(--danger);"><?php echo $pending_enrollments; ?></div>
            <span class="stat-unit">awaiting approval</span>
        </div>
        <div class="stat-icon"><i class="fas fa-clipboard-check"></i></div>
    </div>
</div>

<!-- ========== CHARTS ROW ========== -->
<div class="charts-row">
    <div class="chart-panel">
        <div class="chart-header">
            <h3><i class="fas fa-chart-pie" style="color: var(--accent);"></i> Performance Distribution</h3>
            <span class="badge badge-info">Q2 2025</span>
        </div>
        <div class="chart-container">
            <canvas id="performanceChart"></canvas>
        </div>
    </div>
    <div class="chart-panel">
        <div class="chart-header">
            <h3><i class="fas fa-chart-bar" style="color: var(--purple);"></i> Enrollment Status</h3>
            <span class="badge badge-purple">total</span>
        </div>
        <div class="chart-container">
            <canvas id="enrollmentChart"></canvas>
        </div>
    </div>
</div>

<!-- ========== SECOND CHARTS ROW ========== -->
<div class="charts-row">
    <div class="chart-panel">
        <div class="chart-header">
            <h3><i class="fas fa-building" style="color: var(--primary);"></i> Department Distribution</h3>
            <span class="badge badge-info">by employees</span>
        </div>
        <div class="chart-container">
            <canvas id="departmentChart"></canvas>
        </div>
    </div>
    <div class="chart-panel">
        <div class="chart-header">
            <h3><i class="fas fa-chart-line" style="color: var(--success);"></i> 6-Month Trends</h3>
            <span class="badge badge-success">growth</span>
        </div>
        <div class="chart-container">
            <canvas id="trendsChart"></canvas>
        </div>
    </div>
</div>

<!-- ========== QUICK ACTIONS ========== -->
<div style="display: flex; gap: 1.2rem; margin: 2rem 0 2.5rem;">
    <button class="btn btn-primary" onclick="window.location.href='employees.php?openAdd=1'">
        <i class="fas fa-user-plus"></i> Add Employee
    </button>
    <button class="btn btn-outline" onclick="window.location.href='notifications.php'">
        <i class="fas fa-paper-plane"></i> Send Notification
    </button>
    <button class="btn btn-outline" onclick="window.location.href='training.php?openAddTraining=1'">

        <i class="fas fa-plus-circle"></i> New Training
    </button>
    <button class="btn btn-outline" onclick="window.location.href='certificate.php?openAddCertificate=1'">
        <i class="fas fa-certificate"></i> Generate Certificate
    </button>

   <button class="btn btn-outline" onclick="window.location.href='admin_analytics.php'">
        <i class="fas fa-chart-line"></i> Go to Analytics
    </button>



</div>

<!-- ========== RECENT ACTIVITIES & NOTIFICATIONS ========== -->
<div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1.8rem; margin-bottom: 2rem;">
    <!-- Recent Activities -->
    <div class="data-section" style="margin-top: 0;">
        <div class="section-title">
            <h2><i class="fas fa-history" style="color: var(--accent);"></i> Recent Activities</h2>
            <a href="leaves.php" class="btn btn-outline" style="padding: 0.5rem 1.2rem;">View All</a>
        </div>
        <div style="display: flex; flex-direction: column; gap: 1rem;">
            <?php if ($recent_activities && $recent_activities->num_rows > 0): ?>
                <?php while($activity = $recent_activities->fetch_assoc()): ?>
                    <div style="display: flex; align-items: center; gap: 1rem; padding: 0.8rem; border-radius: 16px; background: var(--gray-50);">
                        <div style="width: 40px; height: 40px; border-radius: 12px; 
                                    background: <?php echo $activity['type'] == 'leave' ? 'var(--warning-light)' : 'var(--info-light)'; ?>; 
                                    display: flex; align-items: center; justify-content: center;">
                            <i class="fas fa-<?php echo $activity['type'] == 'leave' ? 'calendar-alt' : 'clipboard-list'; ?>" 
                               style="color: <?php echo $activity['type'] == 'leave' ? 'var(--warning)' : 'var(--info)'; ?>;"></i>
                        </div>
                        <div style="flex: 1;">
                            <div style="font-weight: 600;"><?php echo htmlspecialchars($activity['employee_name']); ?></div>
                            <div style="font-size: 0.85rem; color: var(--gray-600);"><?php echo htmlspecialchars($activity['description']); ?></div>
                        </div>
                        <div style="display: flex; flex-direction: column; align-items: flex-end;">
                            <span class="badge badge-<?php 
                                echo $activity['status'] == 'pending' ? 'warning' : 
                                    ($activity['status'] == 'approved' ? 'success' : 'danger'); 
                            ?>">
                                <?php echo ucfirst($activity['status']); ?>
                            </span>
                            <span style="font-size: 0.7rem; color: var(--gray-500); margin-top: 4px;">
                                <?php echo date('M d, H:i', strtotime($activity['date'])); ?>
                            </span>
                        </div>
                    </div>
                <?php endwhile; ?>
            <?php else: ?>
                <p style="color: var(--gray-500); text-align: center; padding: 2rem;">No recent activities</p>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- Notifications -->
    <div class="data-section" style="margin-top: 0;">
        <div class="section-title">
            <h2><i class="fas fa-bell" style="color: var(--warning);"></i> Notifications</h2>
            <a href="notifications.php" class="btn btn-outline" style="padding: 0.5rem 1.2rem;">View All</a>
        </div>
        <div style="display: flex; flex-direction: column; gap: 1rem;">
            <?php if ($recent_notifications && $recent_notifications->num_rows > 0): ?>
                <?php while($notif = $recent_notifications->fetch_assoc()): ?>
                    <div style="display: flex; align-items: center; gap: 1rem; padding: 0.8rem; border-radius: 16px; background: var(--gray-50);">
                        <div style="width: 40px; height: 40px; border-radius: 12px; 
                                    background: <?php 
                                        echo $notif['type'] == 'success' ? 'var(--success-light)' : 
                                            ($notif['type'] == 'warning' ? 'var(--warning-light)' : 
                                            ($notif['type'] == 'error' ? 'var(--danger-light)' : 'var(--info-light)')); 
                                    ?>; 
                                    display: flex; align-items: center; justify-content: center;">
                            <i class="fas fa-<?php 
                                echo $notif['type'] == 'success' ? 'check-circle' : 
                                    ($notif['type'] == 'warning' ? 'exclamation-triangle' : 
                                    ($notif['type'] == 'error' ? 'times-circle' : 'info-circle')); 
                            ?>" style="color: <?php 
                                echo $notif['type'] == 'success' ? 'var(--success)' : 
                                    ($notif['type'] == 'warning' ? 'var(--warning)' : 
                                    ($notif['type'] == 'error' ? 'var(--danger)' : 'var(--info)')); 
                            ?>;"></i>
                        </div>
                        <div style="flex: 1;">
                            <div style="font-weight: 600;"><?php echo htmlspecialchars($notif['title']); ?></div>
                            <div style="font-size: 0.85rem; color: var(--gray-600);"><?php echo htmlspecialchars($notif['message']); ?></div>
                        </div>
                        <span style="font-size: 0.7rem; color: var(--gray-500);">
                            <?php echo date('M d', strtotime($notif['created_date'])); ?>
                        </span>
                    </div>
                <?php endwhile; ?>
            <?php else: ?>
                <p style="color: var(--gray-500); text-align: center; padding: 2rem;">No new notifications</p>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- ========== UPCOMING TRAININGS ========== -->
<div class="data-section">
    <div class="section-title">
        <h2><i class="fas fa-calendar-alt" style="color: var(--purple);"></i> Upcoming Trainings</h2>
        <a href="training.php" class="btn btn-outline">Manage Trainings</a>
    </div>
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>Program Name</th>
                    <th>Start Date</th>
                    <th>End Date</th>
                    <th>Capacity</th>
                    <th>Enrolled</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php
                $upcoming_sql = "SELECT t.*, 
                                (SELECT COUNT(*) FROM ENROLLMENT WHERE training_id = t.training_id AND status IN ('approved', 'pending')) as enrolled
                                FROM TRAINING_PROGRAM t 
                                WHERE t.status IN ('upcoming', 'ongoing')
                                ORDER BY t.start_date ASC LIMIT 5";
                $upcoming_result = $conn->query($upcoming_sql);
                if ($upcoming_result && $upcoming_result->num_rows > 0):
                    while($training = $upcoming_result->fetch_assoc()):
                ?>
                <tr>
                    <td><span style="font-weight: 600;"><?php echo htmlspecialchars($training['program_name']); ?></span></td>
                    <td><?php echo date('M d, Y', strtotime($training['start_date'])); ?></td>
                    <td><?php echo date('M d, Y', strtotime($training['end_date'])); ?></td>
                    <td><?php echo $training['capacity']; ?></td>
                    <td>
                        <span style="font-weight: 600;"><?php echo $training['enrolled']; ?></span>
                        <span style="color: var(--gray-500);">/ <?php echo $training['capacity']; ?></span>
                    </td>
                    <td>
                        <span class="badge badge-<?php echo $training['status'] == 'ongoing' ? 'success' : 'info'; ?>">
                            <?php echo ucfirst($training['status']); ?>
                        </span>
                    </td>
                    <td>
                        <a href="training.php?view=<?php echo $training['training_id']; ?>" class="btn btn-outline" style="padding: 0.4rem 1rem;">
                            <i class="fas fa-eye"></i> View
                        </a>
                    </td>
                </tr>
                <?php 
                    endwhile;
                else:
                ?>
                <tr>
                    <td colspan="7" style="text-align: center; color: var(--gray-500);">No upcoming trainings</td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- ========== QUICK ACTION MODALS ========== -->
<!-- Add Employee Modal -->

<!-- Announcement Modal -->

<!-- Add Training Modal -->


<!-- Generate Certificate Modal -->



<style>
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

@keyframes modalSlideIn {
    from { opacity: 0; transform: translateY(-30px); }
    to { opacity: 1; transform: translateY(0); }
}

.modal-header {
    padding: 1.8rem 2rem;
    background: var(--accent-gradient);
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
    max-height: 60vh;
    overflow-y: auto;
}

.modal-footer {
    padding: 1.5rem 2rem;
    background: var(--gray-100);
    display: flex;
    gap: 1rem;
    justify-content: flex-end;
}

.form-group {
    margin-bottom: 1.2rem;
}

.form-group label {
    display: block;
    margin-bottom: 0.5rem;
    color: var(--gray-700);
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

.dashboard-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 2.5rem;
}

.greeting h1 {
    font-size: 2.2rem;
    font-weight: 700;
    color: var(--gray-900);
    letter-spacing: -0.02em;
    margin-bottom: 0.3rem;
}

.greeting p {
    color: var(--gray-600);
    display: flex;
    align-items: center;
    gap: 8px;
}

.date-badge {
    background: white;
    padding: 0.6rem 1.5rem;
    border-radius: 50px;
    box-shadow: var(--shadow);
    display: flex;
    align-items: center;
    gap: 12px;
    font-weight: 500;
    border: 1px solid var(--gray-200);
}

.stats-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 1.8rem;
    margin-bottom: 2.8rem;
}

.stat-card {
    background: white;
    border-radius: 28px;
    padding: 2rem 1.8rem;
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    transition: 0.3s;
    border: 1px solid var(--gray-200);
    box-shadow: var(--shadow);
    position: relative;
    overflow: hidden;
}

.stat-card::after {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    width: 100%;
    height: 6px;
    background: var(--accent-gradient);
}

.stat-card:hover {
    transform: translateY(-6px);
    box-shadow: var(--shadow-xl);
    border-color: white;
}

.stat-info h4 {
    font-size: 0.85rem;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    color: var(--gray-500);
    margin-bottom: 0.5rem;
}

.stat-number {
    font-size: 3rem;
    font-weight: 800;
    color: var(--gray-900);
    line-height: 1;
    margin-bottom: 0.2rem;
}

.stat-unit {
    font-size: 0.8rem;
    color: var(--gray-500);
    font-weight: 500;
}

.stat-icon {
    width: 60px;
    height: 60px;
    background: var(--gray-100);
    border-radius: 20px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: var(--accent);
    font-size: 2rem;
}

.stat-card:nth-child(1) .stat-icon { background: var(--primary-soft); color: var(--primary); }
.stat-card:nth-child(2) .stat-icon { background: var(--purple-light); color: var(--purple); }
.stat-card:nth-child(3) .stat-icon { background: var(--warning-light); color: var(--warning); }
.stat-card:nth-child(4) .stat-icon { background: var(--danger-light); color: var(--danger); }

.charts-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 1.8rem;
    margin-bottom: 2.8rem;
}

.chart-panel {
    background: white;
    border-radius: 32px;
    padding: 1.8rem;
    box-shadow: var(--shadow);
    border: 1px solid var(--gray-200);
    transition: 0.3s;
}

.chart-panel:hover {
    box-shadow: var(--shadow-lg);
}

.chart-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 1.2rem;
}

.chart-header h3 {
    font-weight: 700;
    font-size: 1.2rem;
    color: var(--gray-800);
    display: flex;
    align-items: center;
    gap: 10px;
}

.chart-container {
    position: relative;
    width: 100%;
    height: 260px !important;
    max-height: 260px;
}

.data-section {
    background: white;
    border-radius: 36px;
    padding: 2.2rem;
    margin-top: 2.2rem;
    box-shadow: var(--shadow);
    border: 1px solid var(--gray-200);
}

.section-title {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 2rem;
}

.section-title h2 {
    font-size: 1.6rem;
    font-weight: 700;
    color: var(--gray-800);
    display: flex;
    align-items: center;
    gap: 14px;
}

.table-responsive {
    overflow-x: auto;
    border-radius: 24px;
    background: var(--gray-50);
}

table {
    width: 100%;
    border-collapse: collapse;
}

th {
    padding: 1.2rem 1.2rem;
    background: var(--gray-100);
    color: var(--gray-700);
    font-weight: 700;
    font-size: 0.8rem;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

td {
    padding: 1.2rem;
    border-bottom: 1px solid var(--gray-200);
    color: var(--gray-700);
}

tr:hover td {
    background-color: var(--accent-soft);
}

canvas {
    max-height: 260px !important;
    width: 100% !important;
}
</style>

<script>
// ========== CHARTS INITIALIZATION ==========
document.addEventListener('DOMContentLoaded', function() {
    // Performance Chart
    const perfCtx = document.getElementById('performanceChart')?.getContext('2d');
    if (perfCtx) {
        new Chart(perfCtx, {
            type: 'doughnut',
            data: {
                labels: ['Excellent', 'Good', 'Average', 'Needs Improvement', 'Poor'],
                datasets: [{
                    data: [
                        <?php echo $performance_data['excellent'] ?? 0; ?>,
                        <?php echo $performance_data['good'] ?? 0; ?>,
                        <?php echo $performance_data['average'] ?? 0; ?>,
                        <?php echo $performance_data['needs_improvement'] ?? 0; ?>,
                        <?php echo $performance_data['poor'] ?? 0; ?>
                    ],
                    backgroundColor: ['#1f8b4c', '#2ecc71', '#3498db', '#e68a2e', '#c2413c'],
                    borderWidth: 0,
                }]
            },
            options: { 
                responsive: true, 
                maintainAspectRatio: false, 
                plugins: { 
                    legend: { 
                        position: 'bottom',
                        labels: { boxWidth: 12, padding: 15 }
                    } 
                } 
            }
        });
    }
    
    // Enrollment Chart
    const enrollCtx = document.getElementById('enrollmentChart')?.getContext('2d');
    if (enrollCtx) {
        new Chart(enrollCtx, {
            type: 'bar',
            data: {
                labels: ['Pending', 'Approved', 'Rejected', 'Completed'],
                datasets: [{
                    label: 'Enrollments',
                    data: [
                        <?php echo $enrollment_status_data['pending'] ?? 0; ?>,
                        <?php echo $enrollment_status_data['approved'] ?? 0; ?>,
                        <?php echo $enrollment_status_data['rejected'] ?? 0; ?>,
                        <?php echo $enrollment_status_data['completed'] ?? 0; ?>
                    ],
                    backgroundColor: ['#e68a2e', '#1f8b4c', '#c2413c', '#2c7da0'],
                    borderRadius: 8
                }]
            },
            options: { 
                responsive: true, 
                maintainAspectRatio: false, 
                scales: { 
                    y: { 
                        beginAtZero: true, 
                        ticks: { stepSize: 1 } 
                    } 
                },
                plugins: {
                    legend: { display: false }
                }
            }
        });
    }
    
    // Department Chart
    const deptCtx = document.getElementById('departmentChart')?.getContext('2d');
    if (deptCtx) {
        new Chart(deptCtx, {
            type: 'doughnut',
            data: {
                labels: <?php echo json_encode($dept_names); ?>,
                datasets: [{
                    data: <?php echo json_encode($dept_counts); ?>,
                    backgroundColor: ['#0f2b3c', '#1e4a6b', '#2c7da0', '#3498db', '#5fa8d3', '#7b4b9a', '#9b59b6'],
                    borderWidth: 0,
                }]
            },
            options: { 
                responsive: true, 
                maintainAspectRatio: false, 
                plugins: { 
                    legend: { 
                        position: 'bottom',
                        labels: { boxWidth: 12, padding: 15 }
                    } 
                } 
            }
        });
    }
    
    // Trends Chart
    const trendsCtx = document.getElementById('trendsChart')?.getContext('2d');
    if (trendsCtx) {
        new Chart(trendsCtx, {
            type: 'line',
            data: {
                labels: <?php echo json_encode($months); ?>,
                datasets: [
                    {
                        label: 'New Employees',
                        data: <?php echo json_encode($employee_trends); ?>,
                        borderColor: '#00b4b3',
                        backgroundColor: 'rgba(0,180,179,0.1)',
                        borderWidth: 3,
                        pointBackgroundColor: '#00b4b3',
                        pointBorderColor: 'white',
                        pointBorderWidth: 2,
                        pointRadius: 5,
                        pointHoverRadius: 8,
                        tension: 0.3,
                        fill: true
                    },
                    {
                        label: 'Enrollments',
                        data: <?php echo json_encode($enrollment_trends); ?>,
                        borderColor: '#7b4b9a',
                        backgroundColor: 'rgba(123,75,154,0.1)',
                        borderWidth: 3,
                        pointBackgroundColor: '#7b4b9a',
                        pointBorderColor: 'white',
                        pointBorderWidth: 2,
                        pointRadius: 5,
                        pointHoverRadius: 8,
                        tension: 0.3,
                        fill: true
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: { stepSize: 1 }
                    }
                },
                plugins: {
                    tooltip: { mode: 'index', intersect: false },
                    legend: { position: 'bottom' }
                }
            }
        });
    }
});

// ========== CHATBOT FUNCTIONALITY ==========
document.addEventListener('DOMContentLoaded', function() {
    const chatToggle = document.getElementById('chatbotToggleBtn');
    const chatWindow = document.getElementById('chatWindow');
    const chatClose = document.getElementById('chatCloseBtn');
    const chatSend = document.getElementById('chatSendBtn');
    const chatInput = document.getElementById('chatInput');
    const chatMessages = document.getElementById('chatMessages');
    
    // Toggle chat window
    chatToggle.addEventListener('click', function() {
        chatWindow.classList.toggle('open');
        if (chatWindow.classList.contains('open')) {
            chatInput.focus();
        }
    });
    
    // Close chat window
    chatClose.addEventListener('click', function() {
        chatWindow.classList.remove('open');
    });
    
    // Send message function
    function sendMessage() {
        const message = chatInput.value.trim();
        if (message === '') return;
        
        // Add user message
        addMessage(message, 'user');
        chatInput.value = '';
        
        // Show typing indicator
        const typingId = showTypingIndicator();
        
        // Send to backend (admin_chat.py)
        fetch('admin_chat.py', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({
                message: message,
                admin_id: <?php echo $admin_id; ?>,
                timestamp: new Date().toISOString()
            })
        })
        .then(response => response.json())
        .then(data => {
            // Remove typing indicator
            removeTypingIndicator(typingId);
            
            // Add bot response
            if (data.response) {
                addMessage(data.response, 'bot');
                
                // If there are suggestions, add them as quick replies
                if (data.suggestions && data.suggestions.length > 0) {
                    addSuggestions(data.suggestions);
                }
            } else if (data.error) {
                addMessage("Sorry, I encountered an error. Please try again later.", 'bot');
            }
        })
        .catch(error => {
            // Remove typing indicator
            removeTypingIndicator(typingId);
            
            // For now, simulate response (until Python backend is ready)
            simulateBotResponse(message);
        });
    }
    
    // Simulate bot response (temporary until Python backend is ready)
    function simulateBotResponse(message) {
        setTimeout(() => {
            let response = "I understand you're asking about: \"" + message + "\". ";
            
            if (message.toLowerCase().includes('employee')) {
                response += "Currently we have <?php echo $employee_count; ?> employees in the system. ";
                response += "Would you like to see detailed employee reports?";
            } else if (message.toLowerCase().includes('training')) {
                response += "There are <?php echo $training_count; ?> active training programs. ";
                response += "I can help you enroll employees or check training progress.";
            } else if (message.toLowerCase().includes('leave') || message.toLowerCase().includes('vacation')) {
                response += "You have <?php echo $pending_leaves; ?> pending leave requests waiting for your approval.";
            } else if (message.toLowerCase().includes('certificate')) {
                response += "I can help you generate certificates for completed trainings. ";
                response += "Click the 'Generate Certificate' button in the quick actions section.";
            } else {
                response += "I'm here to help you manage the WISE system. You can ask me about employees, trainings, leaves, or certificates.";
            }
            
            addMessage(response, 'bot');
            
            // Add quick reply suggestions
            addSuggestions(['Show employees', 'Pending approvals', 'Training schedule', 'Generate report']);
        }, 1000);
    }
    
    // Add message to chat
    function addMessage(text, sender) {
        const messageDiv = document.createElement('div');
        messageDiv.className = 'message ' + sender;
        
        const contentDiv = document.createElement('div');
        contentDiv.className = 'message-content';
        contentDiv.textContent = text;
        
        const timeSpan = document.createElement('span');
        timeSpan.className = 'message-time';
        const now = new Date();
        timeSpan.textContent = now.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
        
        messageDiv.appendChild(contentDiv);
        messageDiv.appendChild(timeSpan);
        chatMessages.appendChild(messageDiv);
        
        // Scroll to bottom
        chatMessages.scrollTop = chatMessages.scrollHeight;
    }
    
    // Show typing indicator
    function showTypingIndicator() {
        const id = 'typing-' + Date.now();
        const typingDiv = document.createElement('div');
        typingDiv.className = 'message bot';
        typingDiv.id = id;
        
        const contentDiv = document.createElement('div');
        contentDiv.className = 'message-content';
        contentDiv.innerHTML = '<i class="fas fa-circle" style="font-size: 0.5rem; margin-right: 2px;"></i><i class="fas fa-circle" style="font-size: 0.5rem; margin-right: 2px; animation: bounce 1s infinite 0.2s;"></i><i class="fas fa-circle" style="font-size: 0.5rem; animation: bounce 1s infinite 0.4s;"></i>';
        contentDiv.style.padding = '0.8rem 1.2rem';
        
        typingDiv.appendChild(contentDiv);
        chatMessages.appendChild(typingDiv);
        chatMessages.scrollTop = chatMessages.scrollHeight;
        
        return id;
    }
    
    // Remove typing indicator
    function removeTypingIndicator(id) {
        const typing = document.getElementById(id);
        if (typing) typing.remove();
    }
    
    // Add suggestions as quick replies
    function addSuggestions(suggestions) {
        const suggestionsDiv = document.createElement('div');
        suggestionsDiv.className = 'message bot';
        suggestionsDiv.style.marginTop = '8px';
        
        const contentDiv = document.createElement('div');
        contentDiv.className = 'message-content';
        contentDiv.style.background = 'none';
        contentDiv.style.border = 'none';
        contentDiv.style.padding = '0';
        
        const suggestionsContainer = document.createElement('div');
        suggestionsContainer.style.display = 'flex';
        suggestionsContainer.style.flexWrap = 'wrap';
        suggestionsContainer.style.gap = '8px';
        
        suggestions.forEach(suggestion => {
            const btn = document.createElement('button');
            btn.textContent = suggestion;
            btn.style.background = 'white';
            btn.style.border = '1px solid var(--accent)';
            btn.style.color = 'var(--accent)';
            btn.style.padding = '0.5rem 1rem';
            btn.style.borderRadius = '30px';
            btn.style.fontSize = '0.8rem';
            btn.style.fontWeight = '600';
            btn.style.cursor = 'pointer';
            btn.style.transition = 'all 0.2s';
            
            btn.addEventListener('mouseenter', function() {
                this.style.background = 'var(--accent)';
                this.style.color = 'white';
            });
            
            btn.addEventListener('mouseleave', function() {
                this.style.background = 'white';
                this.style.color = 'var(--accent)';
            });
            
            btn.addEventListener('click', function() {
                chatInput.value = this.textContent;
                sendMessage();
            });
            
            suggestionsContainer.appendChild(btn);
        });
        
        contentDiv.appendChild(suggestionsContainer);
        suggestionsDiv.appendChild(contentDiv);
        chatMessages.appendChild(suggestionsDiv);
        chatMessages.scrollTop = chatMessages.scrollHeight;
    }
    
    // Event listeners for sending messages
    chatSend.addEventListener('click', sendMessage);
    
    chatInput.addEventListener('keypress', function(e) {
        if (e.key === 'Enter') {
            sendMessage();
        }
    });
});

// ========== MODAL FUNCTIONS ==========
function openQuickActionModal(modalName) {
    // No dashboard modals anymore
    return;
}
function closeModal(modalId) {
    document.getElementById(modalId).style.display = 'none';
}

// Close modals when clicking outside
window.addEventListener('click', (e) => {
    document.querySelectorAll('.modal').forEach(modal => {
        if (e.target === modal) {
            modal.style.display = 'none';
        }
    });
});

// Auto dismiss alerts
setTimeout(() => {
    document.querySelectorAll('.alert-modern').forEach(el => {
        el.style.transition = 'opacity 0.5s';
        el.style.opacity = '0';
        setTimeout(() => el.style.display = 'none', 500);
    });
}, 5000);

// Add bounce animation for typing indicator
const style = document.createElement('style');
style.textContent = `
@keyframes bounce {
    0%, 60%, 100% { transform: translateY(0); }
    30% { transform: translateY(-6px); }
}
`;
document.head.appendChild(style);
</script>

<?php
// Close connection
$conn->close();
?> 
</body>
</html>