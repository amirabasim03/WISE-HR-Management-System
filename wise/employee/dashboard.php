<?php
// dashboard.php - Employee Dashboard with High Performance & Stunning Design
require_once 'frame.php'; // This includes the navigation, session check, and database connection

if (isset($_SESSION['first_name'])) {
    $first_name = $_SESSION['first_name'];
} else {
    $first_name = "Guest"; // إذا لم يتم تعيين الاسم في الجلسة
}


// Set current page for active state in navigation
$current_page = 'dashboard.php';

// ========== FETCH COMPREHENSIVE DASHBOARD DATA ==========

// 1. Employee Statistics
$stats = [];

// Total leaves taken this year
$year_start = date('Y-01-01');
$year_end = date('Y-12-31');
$leaves_query = "SELECT 
                    COUNT(*) as total_leaves,
                    SUM(CASE WHEN status = 'approved' THEN days_count ELSE 0 END) as approved_days,
                    SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_leaves,
                    SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as approved_leaves
                FROM LEAVE_REQUEST 
                WHERE employee_id = ? AND start_date BETWEEN ? AND ?";
$leaves_stmt = $conn->prepare($leaves_query);
$leaves_stmt->bind_param("iss", $employee_id, $year_start, $year_end);
$leaves_stmt->execute();
$stats['leaves'] = $leaves_stmt->get_result()->fetch_assoc();

// 2. Training Statistics
$training_query = "SELECT 
                    COUNT(DISTINCT e.training_id) as enrolled_trainings,
                    SUM(CASE WHEN e.status = 'completed' THEN 1 ELSE 0 END) as completed_trainings,
                    SUM(CASE WHEN e.status = 'approved' AND t.end_date >= CURDATE() THEN 1 ELSE 0 END) as active_trainings,
                    AVG(e.final_score) as avg_score,
                    AVG(e.final_rating) as avg_rating
                  FROM ENROLLMENT e
                  JOIN TRAINING_PROGRAM t ON e.training_id = t.training_id
                  WHERE e.employee_id = ?";
$training_stmt = $conn->prepare($training_query);
$training_stmt->bind_param("i", $employee_id);
$training_stmt->execute();
$stats['trainings'] = $training_stmt->get_result()->fetch_assoc();

// 3. Certificate count
$cert_query = "SELECT COUNT(*) as total_certificates FROM CERTIFICATE WHERE employee_id = ?";
$cert_stmt = $conn->prepare($cert_query);
$cert_stmt->bind_param("i", $employee_id);
$cert_stmt->execute();
$stats['certificates'] = $cert_stmt->get_result()->fetch_assoc()['total_certificates'];

// 4. Performance overview from PROGRESS_TRACKING
$performance_query = "SELECT 
                        AVG(completion_percentage) as avg_completion,
                        AVG(score) as avg_score,
                        AVG(kpi_score) as avg_kpi,
                        performance_status,
                        COUNT(*) as total_progress_records
                      FROM PROGRESS_TRACKING 
                      WHERE employee_id = ? 
                      GROUP BY employee_id";
$perf_stmt = $conn->prepare($performance_query);
$perf_stmt->bind_param("i", $employee_id);
$perf_stmt->execute();
$stats['performance'] = $perf_stmt->get_result()->fetch_assoc();

// 5. Recent activities (combined notifications and enrollments)
$recent_activities = [];

// Recent notifications
$notif_activity_query = "SELECT 
                            'notification' as type,
                            title,
                            message,
                            created_date as date,
                            type as notification_type
                          FROM NOTIFICATION 
                          WHERE employee_id = ? 
                          ORDER BY created_date DESC 
                          LIMIT 5";
$notif_act_stmt = $conn->prepare($notif_activity_query);
$notif_act_stmt->bind_param("i", $employee_id);
$notif_act_stmt->execute();
$notifications_activity = $notif_act_stmt->get_result();

while($row = $notifications_activity->fetch_assoc()) {
    $recent_activities[] = $row;
}

// Recent enrollments/training activities
$enroll_activity_query = "SELECT 
                            'enrollment' as type,
                            CONCAT('Enrolled in: ', tp.program_name) as title,
                            CONCAT('Status: ', e.status) as message,
                            e.enrollment_date as date,
                            e.status as enrollment_status
                          FROM ENROLLMENT e
                          JOIN TRAINING_PROGRAM tp ON e.training_id = tp.training_id
                          WHERE e.employee_id = ?
                          ORDER BY e.enrollment_date DESC 
                          LIMIT 5";
$enroll_act_stmt = $conn->prepare($enroll_activity_query);
$enroll_act_stmt->bind_param("i", $employee_id);
$enroll_act_stmt->execute();
$enrollments_activity = $enroll_act_stmt->get_result();

while($row = $enrollments_activity->fetch_assoc()) {
    $recent_activities[] = $row;
}

// Sort activities by date (most recent first)
usort($recent_activities, function($a, $b) {
    return strtotime($b['date']) - strtotime($a['date']);
});
$recent_activities = array_slice($recent_activities, 0, 4);

// 6. Upcoming trainings
$upcoming_trainings_query = "SELECT 
                                tp.training_id,
                                tp.program_name,
                                tp.description,
                                tp.start_date,
                                tp.end_date,
                                tp.status,
                                e.status as enrollment_status,
                                e.enrollment_date,
                                DATEDIFF(tp.start_date, CURDATE()) as days_until_start
                              FROM TRAINING_PROGRAM tp
                              LEFT JOIN ENROLLMENT e ON tp.training_id = e.training_id AND e.employee_id = ?
                              WHERE tp.start_date >= CURDATE() 
                                 OR (tp.start_date <= CURDATE() AND tp.end_date >= CURDATE())
                              ORDER BY tp.start_date ASC
                              LIMIT 5";
$upcoming_stmt = $conn->prepare($upcoming_trainings_query);
$upcoming_stmt->bind_param("i", $employee_id);
$upcoming_stmt->execute();
$upcoming_trainings = $upcoming_stmt->get_result();

// 7. Leave request status
$leave_status_query = "SELECT 
                        leave_id,
                        leave_type,
                        start_date,
                        end_date,
                        days_count,
                        status,
                        created_date,
                        DATEDIFF(start_date, CURDATE()) as days_until_leave
                      FROM LEAVE_REQUEST 
                      WHERE employee_id = ? 
                      ORDER BY created_date DESC 
                      LIMIT 5";
$leave_status_stmt = $conn->prepare($leave_status_query);
$leave_status_stmt->bind_param("i", $employee_id);
$leave_status_stmt->execute();
$recent_leaves = $leave_status_stmt->get_result();

// 8. Performance chart data (last 6 months)
$performance_chart_query = "SELECT 
                              DATE_FORMAT(last_updated, '%b') as month_name,
                              MONTH(last_updated) as month_num,
                              YEAR(last_updated) as year,
                              AVG(completion_percentage) as avg_completion,
                              AVG(score) as avg_score,
                              AVG(kpi_score) as avg_kpi
                            FROM PROGRESS_TRACKING 
                            WHERE employee_id = ? 
                              AND last_updated >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
                            GROUP BY YEAR(last_updated), MONTH(last_updated), DATE_FORMAT(last_updated, '%b')
                            ORDER BY YEAR(last_updated) ASC, MONTH(last_updated) ASC
                            LIMIT 6";
$chart_stmt = $conn->prepare($performance_chart_query);
$chart_stmt->bind_param("i", $employee_id);
$chart_stmt->execute();
$chart_data = $chart_stmt->get_result();

// 9. Department ranking/comparison
$ranking_query = "SELECT 
                    d.department_name,
                    COUNT(DISTINCT e.employee_id) as dept_employees,
                    (SELECT AVG(score) FROM PROGRESS_TRACKING pt 
                     JOIN EMPLOYEE emp ON pt.employee_id = emp.employee_id 
                     WHERE emp.department_id = d.department_id) as dept_avg_score,
                    (SELECT AVG(score) FROM PROGRESS_TRACKING WHERE employee_id = ?) as my_avg_score
                  FROM DEPARTMENT d
                  JOIN EMPLOYEE e ON d.department_id = e.department_id
                  WHERE d.department_id = (SELECT department_id FROM EMPLOYEE WHERE employee_id = ?)
                  GROUP BY d.department_id";
$ranking_stmt = $conn->prepare($ranking_query);
$ranking_stmt->bind_param("ii", $employee_id, $employee_id);
$ranking_stmt->execute();
$ranking = $ranking_stmt->get_result()->fetch_assoc();

// 10. Upcoming deadlines
$deadlines_query = "SELECT 
                      'training' as source,
                      tp.program_name as title,
                      tp.end_date as deadline_date,
                      DATEDIFF(tp.end_date, CURDATE()) as days_left,
                      CONCAT('Training ends in ', DATEDIFF(tp.end_date, CURDATE()), ' days') as description
                    FROM ENROLLMENT e
                    JOIN TRAINING_PROGRAM tp ON e.training_id = tp.training_id
                    WHERE e.employee_id = ? 
                      AND e.status = 'approved'
                      AND tp.end_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)
                    UNION ALL
                    SELECT 
                      'leave' as source,
                      leave_type as title,
                      start_date as deadline_date,
                      DATEDIFF(start_date, CURDATE()) as days_left,
                      CONCAT(leave_type, ' leave starts in ', DATEDIFF(start_date, CURDATE()), ' days') as description
                    FROM LEAVE_REQUEST 
                    WHERE employee_id = ? 
                      AND status = 'approved'
                      AND start_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)
                    ORDER BY days_left ASC
                    LIMIT 5";
$deadlines_stmt = $conn->prepare($deadlines_query);
$deadlines_stmt->bind_param("ii", $employee_id, $employee_id);
$deadlines_stmt->execute();
$deadlines = $deadlines_stmt->get_result();

// 11. Recent certificates
$recent_certs_query = "SELECT 
                          certificate_id,
                          certificate_name,
                          issuing_organization,
                          issue_date,
                          training_id
                        FROM CERTIFICATE 
                        WHERE employee_id = ? 
                        ORDER BY issue_date DESC 
                        LIMIT 4";
$certs_stmt = $conn->prepare($recent_certs_query);
$certs_stmt->bind_param("i", $employee_id);
$certs_stmt->execute();
$recent_certs = $certs_stmt->get_result();

// 12. Performance rating distribution
$rating_distribution_query = "SELECT 
                                performance_status,
                                COUNT(*) as count
                              FROM PROGRESS_TRACKING 
                              WHERE employee_id = ? 
                              GROUP BY performance_status";
$rating_stmt = $conn->prepare($rating_distribution_query);
$rating_stmt->bind_param("i", $employee_id);
$rating_stmt->execute();
$rating_distribution = $rating_stmt->get_result();


?>

<!-- Additional Styles for Dashboard -->
<style>
    /* ========== DASHBOARD SPECIFIC STYLES ========== */
    .dashboard-grid {
        display: grid;
        grid-template-columns: repeat(12, 1fr);
        gap: 1.5rem;
        margin-top: 1.5rem;
    }

    /* Welcome Hero Section */
    .welcome-hero {
        grid-column: span 12;
        background: linear-gradient(135deg, var(--primary) 0%, var(--primary-light) 100%);
        border-radius: var(--radius-lg);
        padding: 2rem;
        color: white;
        display: flex;
        align-items: center;
        justify-content: space-between;
        box-shadow: var(--shadow-lg);
        position: relative;
        overflow: hidden;
    }
    .welcome-hero::before {
        content: '';
        position: absolute;
        top: -50%;
        right: -10%;
        width: 300px;
        height: 300px;
        background: rgba(255,255,255,0.1);
        border-radius: 50%;
        transform: rotate(25deg);
    }
    .welcome-hero::after {
        content: '';
        position: absolute;
        bottom: -50%;
        left: -10%;
        width: 300px;
        height: 300px;
        background: rgba(255,255,255,0.1);
        border-radius: 50%;
        transform: rotate(15deg);
    }
    .hero-content {
        position: relative;
        z-index: 2;
    }
    .hero-content h1 {
        font-size: 2.5rem;
        font-weight: 800;
        margin-bottom: 0.5rem;
        letter-spacing: -0.02em;
    }
    .hero-content p {
        font-size: 1.1rem;
        opacity: 0.95;
        max-width: 500px;
    }
    .hero-date {
        background: rgba(255,255,255,0.2);
        backdrop-filter: blur(10px);
        padding: 1rem 2rem;
        border-radius: 50px;
        font-weight: 600;
        border: 1px solid rgba(255,255,255,0.3);
        position: relative;
        z-index: 2;
    }
    .hero-date i {
        margin-right: 10px;
    }

    /* Stats Cards */
    .stat-card-large {
        grid-column: span 3;
        background: white;
        border-radius: var(--radius-lg);
        padding: 1.5rem;
        box-shadow: var(--shadow);
        border: 1px solid var(--gray-200);
        transition: var(--transition);
        position: relative;
        overflow: hidden;
    }
    .stat-card-large:hover {
        transform: translateY(-5px);
        box-shadow: var(--shadow-lg);
        border-color: var(--accent-soft);
    }
    .stat-icon-large {
        width: 60px;
        height: 60px;
        border-radius: 18px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 2rem;
        margin-bottom: 1rem;
    }
    .stat-value {
        font-size: 2.5rem;
        font-weight: 800;
        color: var(--gray-800);
        line-height: 1.2;
    }
    .stat-label {
        color: var(--gray-600);
        font-weight: 500;
        font-size: 0.9rem;
        margin-bottom: 0.5rem;
    }
    .stat-trend {
        display: flex;
        align-items: center;
        gap: 5px;
        font-size: 0.85rem;
        color: var(--success);
    }

    /* Performance Card */
    .performance-card {
        grid-column: span 4;
        background: white;
        border-radius: var(--radius-lg);
        padding: 1.5rem;
        box-shadow: var(--shadow);
        border: 1px solid var(--gray-200);
    }
    .performance-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 1.2rem;
    }
    .performance-header h3 {
        font-size: 1.1rem;
        font-weight: 700;
        color: var(--gray-800);
    }
    .performance-badge {
        padding: 0.3rem 1rem;
        border-radius: 30px;
        font-size: 0.75rem;
        font-weight: 700;
    }
    .performance-badge.excellent { background: #d4edda; color: #155724; }
    .performance-badge.good { background: #d1ecf1; color: #0c5460; }
    .performance-badge.average { background: #fff3cd; color: #856404; }
    .performance-badge.needs_improvement { background: #f8d7da; color: #721c24; }

    .progress-circle {
        width: 120px;
        height: 120px;
        margin: 0 auto 1.5rem;
        position: relative;
    }
    .progress-circle svg {
        width: 120px;
        height: 120px;
        transform: rotate(-90deg);
    }
    .progress-circle circle {
        fill: none;
        stroke-width: 8;
        stroke-linecap: round;
    }
    .progress-circle .bg {
        stroke: var(--gray-200);
    }
    .progress-circle .progress {
        stroke: var(--accent);
        stroke-dasharray: 314.159;
        stroke-dashoffset: <?php echo 314.159 * (1 - (($stats['performance']['avg_completion'] ?? 0) / 100)); ?>;
        transition: stroke-dashoffset 0.5s ease;
    }
    .progress-text {
        position: absolute;
        top: 50%;
        left: 50%;
        transform: translate(-50%, -50%);
        text-align: center;
    }
    .progress-text .value {
        font-size: 1.8rem;
        font-weight: 800;
        color: var(--gray-800);
        line-height: 1;
    }
    .progress-text .label {
        font-size: 0.7rem;
        color: var(--gray-600);
    }

    /* Activity Timeline */
    .activity-card {
        grid-column: span 4;
        background: white;
        border-radius: var(--radius-lg);
        padding: 1.5rem;
        box-shadow: var(--shadow);
        border: 1px solid var(--gray-200);
    }
    .timeline {
        margin-top: 1rem;
    }
    .timeline-item {
        display: flex;
        gap: 1rem;
        padding: 1rem 0;
        border-bottom: 1px solid var(--gray-200);
        position: relative;
    }
    .timeline-item:last-child {
        border-bottom: none;
    }
    .timeline-icon {
        width: 40px;
        height: 40px;
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.2rem;
        flex-shrink: 0;
    }
    .timeline-icon.notification { background: var(--info-light); color: var(--info); }
    .timeline-icon.enrollment { background: var(--success-light); color: var(--success); }
    .timeline-content {
        flex: 1;
    }
    .timeline-title {
        font-weight: 600;
        color: var(--gray-800);
        margin-bottom: 0.2rem;
    }
    .timeline-subtitle {
        font-size: 0.85rem;
        color: var(--gray-600);
        margin-bottom: 0.2rem;
    }
    .timeline-time {
        font-size: 0.7rem;
        color: var(--gray-500);
        display: flex;
        align-items: center;
        gap: 5px;
    }

    /* Deadlines Card */
    .deadlines-card {
        grid-column: span 4;
        background: white;
        border-radius: var(--radius-lg);
        padding: 1.5rem;
        box-shadow: var(--shadow);
        border: 1px solid var(--gray-200);
    }
    .deadline-item {
        display: flex;
        align-items: center;
        gap: 1rem;
        padding: 0.8rem 0;
        border-bottom: 1px solid var(--gray-200);
    }
    .deadline-item:last-child {
        border-bottom: none;
    }
    .deadline-days {
        min-width: 60px;
        height: 60px;
        background: var(--primary-soft);
        border-radius: 16px;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        font-weight: 700;
        color: var(--primary);
    }
    .deadline-days .number {
        font-size: 1.3rem;
        line-height: 1;
    }
    .deadline-days .text {
        font-size: 0.65rem;
        text-transform: uppercase;
    }
    .deadline-info {
        flex: 1;
    }
    .deadline-info h4 {
        font-weight: 600;
        color: var(--gray-800);
        margin-bottom: 0.2rem;
    }
    .deadline-info p {
        font-size: 0.85rem;
        color: var(--gray-600);
    }

    /* Training Grid */
    .training-grid {
        grid-column: span 8;
        background: white;
        border-radius: var(--radius-lg);
        padding: 1.5rem;
        box-shadow: var(--shadow);
        border: 1px solid var(--gray-200);
    }
    .training-item {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 1rem 0;
        border-bottom: 1px solid var(--gray-200);
    }
    .training-item:last-child {
        border-bottom: none;
    }
    .training-info {
        flex: 1;
    }
    .training-info h4 {
        font-weight: 600;
        color: var(--gray-800);
        margin-bottom: 0.3rem;
    }
    .training-meta {
        display: flex;
        gap: 1rem;
        font-size: 0.85rem;
        color: var(--gray-600);
    }
    .training-meta span i {
        margin-right: 5px;
        color: var(--accent);
    }
    .training-status {
        padding: 0.3rem 1rem;
        border-radius: 30px;
        font-size: 0.75rem;
        font-weight: 600;
    }
    .training-status.enrolled { background: var(--info-light); color: var(--info); }
    .training-status.completed { background: var(--success-light); color: var(--success); }
    .training-status.pending { background: var(--warning-light); color: var(--warning); }

    /* Certificates Showcase */
    .certificates-showcase {
        grid-column: span 4;
        background: white;
        border-radius: var(--radius-lg);
        padding: 1.5rem;
        box-shadow: var(--shadow);
        border: 1px solid var(--gray-200);
    }
    .certificate-mini-grid {
        display: grid;
        grid-template-columns: repeat(2, 1fr);
        gap: 1rem;
        margin-top: 1rem;
    }
    .certificate-mini {
        background: linear-gradient(135deg, var(--primary-soft) 0%, white 100%);
        border-radius: 16px;
        padding: 1rem;
        text-align: center;
        border: 1px solid var(--gray-200);
        transition: var(--transition);
        cursor: pointer;
    }
    .certificate-mini:hover {
        transform: translateY(-3px);
        box-shadow: var(--shadow);
        border-color: var(--accent);
    }
    .certificate-mini i {
        font-size: 2rem;
        color: var(--accent);
        margin-bottom: 0.5rem;
    }
    .certificate-mini h4 {
        font-size: 0.85rem;
        font-weight: 600;
        color: var(--gray-800);
        margin-bottom: 0.2rem;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .certificate-mini p {
        font-size: 0.7rem;
        color: var(--gray-600);
    }

    /* Quick Actions */
    .quick-actions {
        grid-column: span 3;
        background: white;
        border-radius: var(--radius-lg);
        padding: 1.5rem;
        box-shadow: var(--shadow);
        border: 1px solid var(--gray-200);
    }
    .actions-grid {
        display: grid;
        grid-template-columns: repeat(2, 1fr);
        gap: 0.8rem;
        margin-top: 1rem;
    }
    .action-btn {
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 8px;
        padding: 1rem 0.5rem;
        background: var(--gray-100);
        border-radius: 16px;
        text-decoration: none;
        color: var(--gray-700);
        transition: var(--transition);
        border: 1px solid transparent;
    }
    .action-btn:hover {
        background: white;
        border-color: var(--accent);
        transform: translateY(-3px);
        box-shadow: var(--shadow);
        color: var(--accent);
    }
    .action-btn i {
        font-size: 1.3rem;
    }
    .action-btn span {
        font-size: 0.75rem;
        font-weight: 600;
        text-align: center;
    }

    /* Chart Container */
    .chart-container {
        grid-column: span 9;
        background: white;
        border-radius: var(--radius-lg);
        padding: 1.5rem;
        box-shadow: var(--shadow);
        border: 1px solid var(--gray-200);
    }

    /* Department Comparison */
    .comparison-card {
        grid-column: span 3;
        background: white;
        border-radius: var(--radius-lg);
        padding: 1.5rem;
        box-shadow: var(--shadow);
        border: 1px solid var(--gray-200);
    }
    .comparison-bar {
        margin: 1rem 0;
    }
    .comparison-item {
        margin-bottom: 1rem;
    }
    .comparison-label {
        display: flex;
        justify-content: space-between;
        margin-bottom: 0.3rem;
        font-size: 0.85rem;
        color: var(--gray-700);
    }
    .progress-bar-bg {
        height: 8px;
        background: var(--gray-200);
        border-radius: 20px;
        overflow: hidden;
    }
    .progress-bar-fill {
        height: 100%;
        background: linear-gradient(90deg, var(--accent), var(--primary));
        border-radius: 20px;
        width: 0%;
        transition: width 0.3s ease;
    }

    /* Empty States */
    .empty-state {
        text-align: center;
        padding: 2rem;
        color: var(--gray-500);
    }
    .empty-state i {
        font-size: 3rem;
        margin-bottom: 1rem;
        opacity: 0.3;
    }
    .empty-state p {
        font-size: 0.9rem;
    }



    /* ========== FLOATING CHATBOT ========== */
.chatbot-fab {
    position: fixed;
    bottom: 24px;
    right: 24px;
    width: 64px;
    height: 64px;
    border-radius: 50%;
    background: linear-gradient(135deg, var(--primary) 0%, var(--accent) 100%);
    color: white;
    border: none;
    box-shadow: 0 12px 30px rgba(44, 82, 130, 0.28);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.45rem;
    cursor: pointer;
    z-index: 9999;
    transition: 0.25s ease;
}

.chatbot-fab:hover {
    transform: translateY(-3px) scale(1.03);
    box-shadow: 0 18px 36px rgba(44, 82, 130, 0.34);
}

.chatbot-window {
    position: fixed;
    bottom: 100px;
    right: 24px;
    width: 360px;
    max-width: calc(100vw - 32px);
    height: 520px;
    background: #fff;
    border-radius: 22px;
    box-shadow: 0 18px 50px rgba(15, 23, 42, 0.18);
    border: 1px solid var(--gray-200);
    overflow: hidden;
    z-index: 9999;
    display: none;
    flex-direction: column;
}

.chatbot-window.open {
    display: flex;
}

.chatbot-header {
    background: linear-gradient(135deg, var(--primary) 0%, var(--primary-light) 100%);
    color: #fff;
    padding: 1rem 1rem 0.9rem;
    display: flex;
    align-items: center;
    justify-content: space-between;
}

.chatbot-header-left {
    display: flex;
    align-items: center;
    gap: 0.75rem;
}

.chatbot-avatar {
    width: 42px;
    height: 42px;
    border-radius: 14px;
    background: rgba(255,255,255,0.18);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.1rem;
}

.chatbot-title {
    font-size: 1rem;
    font-weight: 700;
    margin: 0;
}

.chatbot-subtitle {
    font-size: 0.78rem;
    opacity: 0.92;
    margin-top: 2px;
}

.chatbot-close {
    background: rgba(255,255,255,0.14);
    color: white;
    border: none;
    width: 36px;
    height: 36px;
    border-radius: 10px;
    cursor: pointer;
    font-size: 1rem;
}

.chatbot-body {
    flex: 1;
    padding: 1rem;
    overflow-y: auto;
    background: #f8fafc;
}

.chatbot-message {
    max-width: 85%;
    padding: 0.8rem 0.95rem;
    border-radius: 16px;
    margin-bottom: 0.8rem;
    line-height: 1.5;
    font-size: 0.92rem;
    white-space: pre-wrap;
    word-wrap: break-word;
}

.chatbot-message.bot {
    background: #ffffff;
    color: var(--gray-800);
    border: 1px solid var(--gray-200);
    border-bottom-left-radius: 6px;
}

.chatbot-message.user {
    background: linear-gradient(135deg, var(--primary) 0%, var(--accent) 100%);
    color: #fff;
    margin-left: auto;
    border-bottom-right-radius: 6px;
}

.chatbot-suggestions {
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem;
    margin-top: 0.4rem;
    margin-bottom: 1rem;
}

.chatbot-suggestion {
    border: 1px solid var(--gray-300);
    background: white;
    color: var(--gray-700);
    border-radius: 999px;
    padding: 0.45rem 0.8rem;
    font-size: 0.8rem;
    cursor: pointer;
    transition: 0.2s ease;
}

.chatbot-suggestion:hover {
    border-color: var(--accent);
    color: var(--accent);
}

.chatbot-footer {
    padding: 0.9rem;
    border-top: 1px solid var(--gray-200);
    background: white;
}

.chatbot-form {
    display: flex;
    gap: 0.6rem;
    align-items: center;
}

.chatbot-input {
    flex: 1;
    border: 1px solid var(--gray-300);
    border-radius: 14px;
    padding: 0.85rem 0.95rem;
    outline: none;
    font-size: 0.92rem;
}

.chatbot-input:focus {
    border-color: var(--accent);
    box-shadow: 0 0 0 3px rgba(66, 153, 225, 0.12);
}

.chatbot-send {
    border: none;
    background: linear-gradient(135deg, var(--primary) 0%, var(--accent) 100%);
    color: white;
    width: 46px;
    height: 46px;
    border-radius: 14px;
    cursor: pointer;
    font-size: 1rem;
    flex-shrink: 0;
}

.chatbot-typing {
    font-size: 0.8rem;
    color: var(--gray-500);
    margin: 0.2rem 0 0.8rem 0.2rem;
    display: none;
}

@media (max-width: 768px) {
    .chatbot-window {
        right: 12px;
        bottom: 88px;
        width: calc(100vw - 24px);
        height: 70vh;
    }

    .chatbot-fab {
        right: 12px;
        bottom: 16px;
    }
}


</style>

<!-- ========== DASHBOARD CONTENT ========== -->
<div class="dashboard-grid">
    
    <!-- Welcome Hero Section -->
    <div class="welcome-hero">
        <div class="hero-content">
            <h1>Welcome back, <?php echo htmlspecialchars($first_name); ?>! 👋</h1>
            <p>Here's your performance overview and upcoming activities. You're doing great!</p>
        </div>
        <div class="hero-date">
            <i class="far fa-calendar-alt"></i> <?php echo date('l, F j, Y'); ?>
        </div>
    </div>

    <!-- Statistics Cards -->
    <div class="stat-card-large">
        <div class="stat-icon-large" style="background: #E8F0FE; color: var(--primary);">
            <i class="fas fa-calendar-check"></i>
        </div>
        <div class="stat-value"><?php echo $stats['leaves']['approved_days'] ?? 0; ?></div>
        <div class="stat-label">Leave Days Taken</div>
        <div class="stat-trend">
            <i class="fas fa-arrow-up"></i> 
            <?php echo $stats['leaves']['approved_leaves'] ?? 0; ?> approved leaves
        </div>
    </div>

    <div class="stat-card-large">
        <div class="stat-icon-large" style="background: #E6F7EC; color: var(--success);">
            <i class="fas fa-graduation-cap"></i>
        </div>
        <div class="stat-value"><?php echo $stats['trainings']['active_trainings'] ?? 0; ?></div>
        <div class="stat-label">Active Trainings</div>
        <div class="stat-trend">
            <i class="fas fa-check-circle"></i> 
            <?php echo $stats['trainings']['completed_trainings'] ?? 0; ?> completed
        </div>
    </div>

    <div class="stat-card-large">
        <div class="stat-icon-large" style="background: #FEF2E0; color: var(--warning);">
            <i class="fas fa-certificate"></i>
        </div>
        <div class="stat-value"><?php echo $stats['certificates'] ?? 0; ?></div>
        <div class="stat-label">Certificates</div>
        <div class="stat-trend">
            <i class="fas fa-star"></i> Professional growth
        </div>
    </div>

    <div class="stat-card-large">
        <div class="stat-icon-large" style="background: #F0E7FF; color: var(--purple);">
            <i class="fas fa-chart-line"></i>
        </div>
        <div class="stat-value"><?php echo round($stats['performance']['avg_score'] ?? 0, 1); ?>%</div>
        <div class="stat-label">Avg. Performance</div>
        <div class="stat-trend">
            <i class="fas fa-arrow-up"></i> 
            <?php echo $stats['performance']['performance_status'] ?? 'active'; ?>
        </div>
    </div>

    <!-- Performance Overview Card -->
    <div class="performance-card">
        <div class="performance-header">
            <h3><i class="fas fa-chart-pie" style="margin-right: 8px; color: var(--accent);"></i> Performance Overview</h3>
            <span class="performance-badge <?php echo str_replace(' ', '_', $stats['performance']['performance_status'] ?? 'average'); ?>">
                <?php echo ucfirst($stats['performance']['performance_status'] ?? 'Average'); ?>
            </span>
        </div>
        
        <div class="progress-circle">
            <svg viewBox="0 0 100 100">
                <circle class="bg" cx="50" cy="50" r="45"></circle>
                <circle class="progress" cx="50" cy="50" r="45"></circle>
            </svg>
            <div class="progress-text">
                <div class="value"><?php echo round($stats['performance']['avg_completion'] ?? 0); ?>%</div>
                <div class="label">Completion</div>
            </div>
        </div>

        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; text-align: center;">
            <div>
                <div style="font-size: 1.3rem; font-weight: 700; color: var(--gray-800);"><?php echo round($stats['performance']['avg_kpi'] ?? 0, 1); ?></div>
                <div style="font-size: 0.75rem; color: var(--gray-600);">Avg KPI Score</div>
            </div>
            <div>
                <div style="font-size: 1.3rem; font-weight: 700; color: var(--gray-800);"><?php echo round($stats['performance']['avg_score'] ?? 0, 1); ?>%</div>
                <div style="font-size: 0.75rem; color: var(--gray-600);">Avg Score</div>
            </div>
        </div>
    </div>

    <!-- Activity Timeline Card -->
    <div class="activity-card">
        <div class="performance-header">
            <h3><i class="fas fa-history" style="margin-right: 8px; color: var(--accent);"></i> Recent Activity</h3>
            <a href="my_notifications.php" style="color: var(--accent); font-size: 0.85rem;">View all</a>
        </div>
        
        <div class="timeline">
            <?php if(empty($recent_activities)): ?>
                <div class="empty-state">
                    <i class="far fa-clock"></i>
                    <p>No recent activities</p>
                </div>
            <?php else: ?>
                <?php foreach($recent_activities as $activity): ?>
                <div class="timeline-item">
                    <div class="timeline-icon <?php echo $activity['type']; ?>">
                        <i class="fas <?php echo $activity['type'] == 'notification' ? 'fa-bell' : 'fa-book-open'; ?>"></i>
                    </div>
                    <div class="timeline-content">
                        <div class="timeline-title"><?php echo htmlspecialchars($activity['title']); ?></div>
                        <div class="timeline-subtitle"><?php echo htmlspecialchars($activity['message']); ?></div>
                        <div class="timeline-time">
                            <i class="far fa-clock"></i>
                            <?php echo date('M d, H:i', strtotime($activity['date'])); ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- Upcoming Deadlines Card -->
    <div class="deadlines-card">
        <div class="performance-header">
            <h3><i class="fas fa-clock" style="margin-right: 8px; color: var(--warning);"></i> Upcoming Deadlines</h3>
            <span class="badge-warning badge"><?php echo $deadlines->num_rows; ?> pending</span>
        </div>
        
        <div class="deadlines-list">
            <?php if($deadlines->num_rows == 0): ?>
                <div class="empty-state">
                    <i class="far fa-calendar-check"></i>
                    <p>No upcoming deadlines</p>
                </div>
            <?php else: ?>
                <?php while($deadline = $deadlines->fetch_assoc()): ?>
                <div class="deadline-item">
                    <div class="deadline-days">
                        <span class="number"><?php echo $deadline['days_left']; ?></span>
                        <span class="text">days</span>
                    </div>
                    <div class="deadline-info">
                        <h4><?php echo htmlspecialchars($deadline['title']); ?></h4>
                        <p><?php echo htmlspecialchars($deadline['description']); ?></p>
                    </div>
                </div>
                <?php endwhile; ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- Upcoming Trainings Grid -->
    <div class="training-grid">
        <div class="performance-header">
            <h3><i class="fas fa-book-open" style="margin-right: 8px; color: var(--accent);"></i> Your Trainings</h3>
            <a href="my_trainings.php" style="color: var(--accent); font-size: 0.85rem;">View all</a>
        </div>
        
        <div class="training-list">
            <?php if($upcoming_trainings->num_rows == 0): ?>
                <div class="empty-state">
                    <i class="fas fa-book"></i>
                    <p>No trainings available</p>
                    <a href="my_trainings.php" class="btn btn-primary" style="margin-top: 1rem;">Browse Trainings</a>
                </div>
            <?php else: ?>
                <?php while($training = $upcoming_trainings->fetch_assoc()): ?>
                <div class="training-item">
                    <div class="training-info">
                        <h4><?php echo htmlspecialchars($training['program_name']); ?></h4>
                        <div class="training-meta">
                            <span><i class="far fa-calendar-alt"></i> <?php echo date('M d', strtotime($training['start_date'])); ?> - <?php echo date('M d, Y', strtotime($training['end_date'])); ?></span>
                            <span><i class="far fa-clock"></i> <?php echo $training['days_until_start'] > 0 ? 'Starts in ' . $training['days_until_start'] . ' days' : 'Ongoing'; ?></span>
                        </div>
                    </div>
                    <span class="training-status <?php echo $training['enrollment_status'] ?? 'pending'; ?>">
                        <?php echo ucfirst($training['enrollment_status'] ?? 'Not Enrolled'); ?>
                    </span>
                </div>
                <?php endwhile; ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- Certificates Showcase -->
    <div class="certificates-showcase">
        <div class="performance-header">
            <h3><i class="fas fa-certificate" style="margin-right: 8px; color: var(--accent);"></i> Certificates</h3>
            <a href="my_certificates.php" style="color: var(--accent); font-size: 0.85rem;">View all</a>
        </div>
        
        <?php if($recent_certs->num_rows == 0): ?>
            <div class="empty-state">
                <i class="fas fa-certificate"></i>
                <p>No certificates yet</p>
                <p style="font-size: 0.8rem; margin-top: 0.5rem;">Complete trainings to earn certificates</p>
            </div>
        <?php else: ?>
            <div class="certificate-mini-grid">
                <?php while($cert = $recent_certs->fetch_assoc()): ?>
                <div class="certificate-mini" onclick="window.location.href='view_certificate.php?id=<?php echo $cert['certificate_id']; ?>'">
                    <i class="fas fa-award"></i>
                    <h4><?php echo htmlspecialchars(substr($cert['certificate_name'], 0, 20)) . '...'; ?></h4>
                    <p><?php echo date('M Y', strtotime($cert['issue_date'])); ?></p>
                </div>
                <?php endwhile; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- Quick Actions -->
    <div class="quick-actions">
        <h3 style="font-size: 1.1rem; font-weight: 700; color: var(--gray-800); margin-bottom: 1rem;">
            <i class="fas fa-bolt" style="margin-right: 8px; color: var(--accent);"></i> Quick Actions
        </h3>
        <div class="actions-grid">
            <a href="my_leaves.php" class="action-btn">
                <i class="fas fa-umbrella-beach"></i>
                <span>Apply Leave</span>
            </a>
            <a href="my_trainings.php" class="action-btn">
                <i class="fas fa-search"></i>
                <span>Browse Trainings</span>
            </a>
            <a href="my_certificates.php" class="action-btn">
                <i class="fas fa-upload"></i>
                <span>Upload Cert</span>
            </a>
            <a href="my_profile.php" class="action-btn">
                <i class="fas fa-user-edit"></i>
                <span>Update Profile</span>
            </a>
            <a href="my_leaves.php" class="action-btn">
                <i class="fas fa-clock"></i>
                <span>Attendance</span>
            </a>
        </div>
    </div>


    <!-- Department Comparison -->
    <div class="comparison-card">
        <h3 style="font-size: 1.1rem; font-weight: 700; color: var(--gray-800); margin-bottom: 1rem;">
            <i class="fas fa-chart-simple" style="margin-right: 8px; color: var(--accent);"></i> Department Comparison
        </h3>
        
        <?php if($ranking): ?>
        <div class="comparison-bar">
            <div class="comparison-item">
                <div class="comparison-label">
                    <span>Your Score</span>
                    <span><?php echo round($ranking['my_avg_score'] ?? 0, 1); ?>%</span>
                </div>
                <div class="progress-bar-bg">
                    <div class="progress-bar-fill" style="width: <?php echo min(100, $ranking['my_avg_score'] ?? 0); ?>%;"></div>
                </div>
            </div>
            <div class="comparison-item">
                <div class="comparison-label">
                    <span>Dept Average (<?php echo htmlspecialchars($ranking['department_name']); ?>)</span>
                    <span><?php echo round($ranking['dept_avg_score'] ?? 0, 1); ?>%</span>
                </div>
                <div class="progress-bar-bg">
                    <div class="progress-bar-fill" style="width: <?php echo min(100, $ranking['dept_avg_score'] ?? 0); ?>%; background: var(--gray-500);"></div>
                </div>
            </div>
        </div>
        <div style="margin-top: 1.5rem; text-align: center; padding: 1rem; background: var(--gray-100); border-radius: 16px;">
            <span style="font-size: 2rem; font-weight: 800; color: var(--primary);">
                <?php 
                    $diff = ($ranking['my_avg_score'] ?? 0) - ($ranking['dept_avg_score'] ?? 0);
                    echo $diff > 0 ? '+' . round($diff, 1) . '%' : round($diff, 1) . '%';
                ?>
            </span>
            <p style="font-size: 0.8rem; color: var(--gray-600);">vs Department Average</p>
        </div>
        <?php else: ?>
        <div class="empty-state">
            <i class="fas fa-chart-bar"></i>
            <p>No comparison data available</p>
        </div>
        <?php endif; ?>
    </div>
</div>



<!-- ========== WISE CHATBOT ========== -->
<button type="button" class="chatbot-fab" id="chatbotFab" title="WISE Assistant">
    <i class="fas fa-comments"></i>
</button>

<div class="chatbot-window" id="chatbotWindow">
    <div class="chatbot-header">
        <div class="chatbot-header-left">
            <div class="chatbot-avatar">
                <i class="fas fa-robot"></i>
            </div>
            <div>
                <p class="chatbot-title">WISE Assistant</p>
                <div class="chatbot-subtitle">Employee Support Assistant</div>
            </div>
        </div>
        <button type="button" class="chatbot-close" id="chatbotClose">
            <i class="fas fa-times"></i>
        </button>
    </div>

    <div class="chatbot-body" id="chatbotBody">
        <div class="chatbot-message bot">
            Hi <?php echo htmlspecialchars($first_name); ?> 👋
            <br><br>
            I’m your WISE assistant. I can help you with:
            <br>• Leave requests
            <br>• Trainings
            <br>• Certificates
            <br>• Navigation inside the system
        </div>

        <div class="chatbot-suggestions" id="chatbotSuggestions">
            <button class="chatbot-suggestion" type="button">How do I apply for leave?</button>
            <button class="chatbot-suggestion" type="button">Show my trainings</button>
            <button class="chatbot-suggestion" type="button">Where are my certificates?</button>
            <button class="chatbot-suggestion" type="button">Help</button>
        </div>

        <div class="chatbot-typing" id="chatbotTyping">WISE Assistant is typing...</div>
    </div>

    <div class="chatbot-footer">
        <form id="chatbotForm" class="chatbot-form">
            <input
                type="text"
                id="chatbotInput"
                class="chatbot-input"
                placeholder="Ask me anything..."
                autocomplete="off"
            >
            <button type="submit" class="chatbot-send">
                <i class="fas fa-paper-plane"></i>
            </button>
        </form>
    </div>
</div>

<!-- Performance Chart Script -->
<script>
document.addEventListener('DOMContentLoaded', function() {
    const ctx = document.getElementById('performanceChart').getContext('2d');
    
    // Prepare chart data from PHP
    const chartData = <?php 
        $months = [];
        $completion = [];
        $scores = [];
        
        while($row = $chart_data->fetch_assoc()) {
            $months[] = $row['month_name'] . ' ' . $row['year'];
            $completion[] = round($row['avg_completion'] ?? 0, 1);
            $scores[] = round($row['avg_score'] ?? 0, 1);
        }
        
        echo json_encode([
            'months' => $months,
            'completion' => $completion,
            'scores' => $scores
        ]);
    ?>;
    
    new Chart(ctx, {
        type: 'line',
        data: {
            labels: chartData.months,
            datasets: [
                {
                    label: 'Completion %',
                    data: chartData.completion,
                    borderColor: '#2c5282',
                    backgroundColor: 'rgba(44, 82, 130, 0.1)',
                    borderWidth: 3,
                    pointBackgroundColor: '#2c5282',
                    pointBorderColor: '#fff',
                    pointBorderWidth: 2,
                    pointRadius: 5,
                    pointHoverRadius: 7,
                    tension: 0.3,
                    fill: true
                },
                {
                    label: 'Score %',
                    data: chartData.scores,
                    borderColor: '#2f855a',
                    backgroundColor: 'rgba(47, 133, 90, 0.1)',
                    borderWidth: 3,
                    pointBackgroundColor: '#2f855a',
                    pointBorderColor: '#fff',
                    pointBorderWidth: 2,
                    pointRadius: 5,
                    pointHoverRadius: 7,
                    tension: 0.3,
                    fill: true
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    display: false
                },
                tooltip: {
                    backgroundColor: 'rgba(26, 32, 44, 0.9)',
                    titleColor: '#fff',
                    bodyColor: '#e2e8f0',
                    padding: 12,
                    cornerRadius: 8
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    max: 100,
                    grid: {
                        color: 'rgba(0, 0, 0, 0.05)'
                    }
                },
                x: {
                    grid: {
                        display: false
                    }
                }
            }
        }
    });
});





document.addEventListener('DOMContentLoaded', function () {
    const chatbotFab = document.getElementById('chatbotFab');
    const chatbotWindow = document.getElementById('chatbotWindow');
    const chatbotClose = document.getElementById('chatbotClose');
    const chatbotForm = document.getElementById('chatbotForm');
    const chatbotInput = document.getElementById('chatbotInput');
    const chatbotBody = document.getElementById('chatbotBody');
    const chatbotTyping = document.getElementById('chatbotTyping');
    const chatbotSuggestions = document.getElementById('chatbotSuggestions');

    function toggleChatbot() {
        chatbotWindow.classList.toggle('open');
    }

    function scrollChatToBottom() {
        chatbotBody.scrollTop = chatbotBody.scrollHeight;
    }

    function addMessage(text, sender = 'bot') {
        const msg = document.createElement('div');
        msg.className = `chatbot-message ${sender}`;
        msg.textContent = text;
        chatbotBody.appendChild(msg);
        scrollChatToBottom();
    }

    function showTyping(show = true) {
        chatbotTyping.style.display = show ? 'block' : 'none';
        scrollChatToBottom();
    }

    function sendMessage(message) {
        if (!message) return;

        addMessage(message, 'user');
        chatbotInput.value = '';
        showTyping(true);

        setTimeout(() => {
            fetch('http://127.0.0.1:5000/chat', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({
                    message: message,
                    employee_id: <?php echo (int)$employee_id; ?>
                })
            })
            .then(res => res.json())
            .then(data => {
                showTyping(false);

                if (data.response) {
                    addMessage(data.response, 'bot');
                } else if (data.error) {
                    addMessage('Error: ' + data.error, 'bot');
                } else {
                    addMessage('Sorry, no valid response was returned.', 'bot');
                }
            })
            .catch(error => {
                showTyping(false);
                addMessage('Connection error. Please try again.', 'bot');
                console.error('Chatbot fetch error:', error);
            });
        }, 600);
    }

    chatbotFab.addEventListener('click', toggleChatbot);
    chatbotClose.addEventListener('click', toggleChatbot);

    chatbotForm.addEventListener('submit', function (e) {
        e.preventDefault();
        const message = chatbotInput.value.trim();
        sendMessage(message);
    });

    chatbotSuggestions.addEventListener('click', function (e) {
        if (e.target.classList.contains('chatbot-suggestion')) {
            sendMessage(e.target.textContent.trim());
        }
    });
});

</script>