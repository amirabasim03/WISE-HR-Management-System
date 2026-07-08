<?php
// my_trainings.php - Employee Training Management
require_once 'frame.php';

// Set current page for active state
$current_page = 'my_trainings.php';

// ========== HANDLE FORM SUBMISSIONS ==========
$success_message = '';
$error_message = '';

// Handle enrollment in a training
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    
    if ($_POST['action'] === 'enroll_training') {
        $training_id = intval($_POST['training_id']);
        
        // Check if already enrolled
        $check_sql = "SELECT enrollment_id, status FROM ENROLLMENT 
                      WHERE employee_id = ? AND training_id = ?";
        $check_stmt = $conn->prepare($check_sql);
        $check_stmt->bind_param("ii", $employee_id, $training_id);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result();
        
        if ($check_result->num_rows > 0) {
            $enrollment = $check_result->fetch_assoc();
            if ($enrollment['status'] == 'pending') {
                $error_message = "Your enrollment request is already pending approval.";
            } elseif ($enrollment['status'] == 'approved' || $enrollment['status'] == 'completed') {
                $error_message = "You are already enrolled in this training program.";
            } else {
                $error_message = "You have already requested enrollment in this training.";
            }
        } else {
            // Check training capacity
            $cap_sql = "SELECT capacity, enrolled_count FROM TRAINING_PROGRAM WHERE training_id = ?";
            $cap_stmt = $conn->prepare($cap_sql);
            $cap_stmt->bind_param("i", $training_id);
            $cap_stmt->execute();
            $cap_result = $cap_stmt->get_result();
            $training = $cap_result->fetch_assoc();
            
            if ($training['enrolled_count'] >= $training['capacity']) {
                $error_message = "This training program has reached maximum capacity.";
            } else {
                // Insert enrollment request
                $insert_sql = "INSERT INTO ENROLLMENT (employee_id, training_id, status) 
                              VALUES (?, ?, 'pending')";
                $insert_stmt = $conn->prepare($insert_sql);
                $insert_stmt->bind_param("ii", $employee_id, $training_id);
                
                if ($insert_stmt->execute()) {
                    $enrollment_id = $conn->insert_id;
                    
                    // Create notification for admins
                    $notif_sql = "INSERT INTO NOTIFICATION 
                                 (employee_id, title, message, type, related_entity, related_entity_id)
                                 SELECT 
                                     e.employee_id,
                                     'New Training Enrollment',
                                     CONCAT(?, ' ', ?, ' has requested enrollment in a training program'),
                                     'info',
                                     'enrollment',
                                     ?
                                 FROM EMPLOYEE e
                                 WHERE e.role = 'admin'";
                    $notif_stmt = $conn->prepare($notif_sql);
                    $notif_stmt->bind_param("ssi", $first_name, $last_name, $enrollment_id);
                    $notif_stmt->execute();
                    
                    $success_message = "Enrollment request submitted successfully! Waiting for approval.";
                } else {
                    $error_message = "Error submitting enrollment request.";
                }
            }
        }
    }
    
    elseif ($_POST['action'] === 'withdraw_enrollment') {
        $enrollment_id = intval($_POST['enrollment_id']);
        
        $update_sql = "UPDATE ENROLLMENT SET status = 'withdrawn' 
                      WHERE enrollment_id = ? AND employee_id = ? AND status = 'pending'";
        $update_stmt = $conn->prepare($update_sql);
        $update_stmt->bind_param("ii", $enrollment_id, $employee_id);
        
        if ($update_stmt->execute() && $update_stmt->affected_rows > 0) {
            $success_message = "Enrollment request withdrawn successfully.";
        } else {
            $error_message = "Cannot withdraw this enrollment request.";
        }
    }
}

// ========== FETCH TRAINING DATA ==========

// 1. Statistics
$stats_query = "SELECT 
                    COUNT(CASE WHEN e.status = 'approved' AND t.end_date >= CURDATE() THEN 1 END) as active_trainings,
                    COUNT(CASE WHEN e.status = 'completed' THEN 1 END) as completed_trainings,
                    COUNT(CASE WHEN e.status = 'pending' THEN 1 END) as pending_trainings,
                    COUNT(CASE WHEN e.status = 'approved' THEN 1 END) as total_enrolled,
                    SUM(CASE WHEN e.status = 'completed' THEN DATEDIFF(t.end_date, t.start_date) ELSE 0 END) as total_hours,
                    AVG(CASE WHEN e.status = 'completed' THEN e.final_score ELSE NULL END) as avg_score
                FROM ENROLLMENT e
                JOIN TRAINING_PROGRAM t ON e.training_id = t.training_id
                WHERE e.employee_id = ?";
$stats_stmt = $conn->prepare($stats_query);
$stats_stmt->bind_param("i", $employee_id);
$stats_stmt->execute();
$stats_result = $stats_stmt->get_result();
$stats = $stats_result->fetch_assoc();

// Default values if null
$stats['active_trainings'] = $stats['active_trainings'] ?? 0;
$stats['completed_trainings'] = $stats['completed_trainings'] ?? 0;
$stats['pending_trainings'] = $stats['pending_trainings'] ?? 0;
$stats['total_enrolled'] = $stats['total_enrolled'] ?? 0;
$stats['total_hours'] = $stats['total_hours'] ?? 0;
$stats['avg_score'] = $stats['avg_score'] ?? 0;

// 2. Enrolled/Active Trainings
$enrolled_query = "SELECT 
                    t.training_id,
                    t.program_name,
                    t.description,
                    t.start_date,
                    t.end_date,
                    t.status as training_status,
                    e.enrollment_id,
                    e.status as enrollment_status,
                    e.enrollment_date,
                    e.completion_date,
                    e.attendance_rate,
                    e.final_rating,
                    e.final_score,
                    e.final_status,
                    (SELECT COUNT(*) FROM PROGRESS_TRACKING WHERE employee_id = ? AND training_id = t.training_id) as total_milestones,
                    (SELECT COUNT(*) FROM PROGRESS_TRACKING WHERE employee_id = ? AND training_id = t.training_id AND completion_percentage = 100) as completed_milestones,
                    AVG(pt.completion_percentage) as avg_completion,
                    DATEDIFF(t.end_date, CURDATE()) as days_remaining,
                    CASE 
                        WHEN e.status = 'completed' THEN 'completed'
                        WHEN e.status = 'approved' AND t.end_date < CURDATE() THEN 'overdue'
                        WHEN e.status = 'approved' AND t.start_date <= CURDATE() THEN 'in_progress'
                        WHEN e.status = 'approved' AND t.start_date > CURDATE() THEN 'upcoming'
                        ELSE e.status
                    END as display_status,
                    t.capacity,
                    t.enrolled_count,
                    t.prerequisites
                FROM ENROLLMENT e
                JOIN TRAINING_PROGRAM t ON e.training_id = t.training_id
                LEFT JOIN PROGRESS_TRACKING pt ON e.employee_id = pt.employee_id AND e.training_id = pt.training_id
                WHERE e.employee_id = ? AND e.status IN ('approved', 'completed')
                GROUP BY t.training_id, e.enrollment_id
                ORDER BY 
                    CASE 
                        WHEN e.status = 'approved' AND t.end_date >= CURDATE() THEN 1
                        WHEN e.status = 'approved' AND t.end_date < CURDATE() THEN 2
                        WHEN e.status = 'completed' THEN 3
                        ELSE 4
                    END,
                    t.start_date ASC";
$enrolled_stmt = $conn->prepare($enrolled_query);
$enrolled_stmt->bind_param("iii", $employee_id, $employee_id, $employee_id);
$enrolled_stmt->execute();
$enrolled_trainings = $enrolled_stmt->get_result();

// 3. Pending Enrollments
$pending_query = "SELECT 
                    t.training_id,
                    t.program_name,
                    t.description,
                    t.start_date,
                    t.end_date,
                    t.capacity,
                    t.enrolled_count,
                    e.enrollment_id,
                    e.enrollment_date,
                    e.status,
                    DATEDIFF(t.start_date, CURDATE()) as days_until_start
                FROM ENROLLMENT e
                JOIN TRAINING_PROGRAM t ON e.training_id = t.training_id
                WHERE e.employee_id = ? AND e.status = 'pending'
                ORDER BY e.enrollment_date DESC";
$pending_stmt = $conn->prepare($pending_query);
$pending_stmt->bind_param("i", $employee_id);
$pending_stmt->execute();
$pending_enrollments = $pending_stmt->get_result();

// 4. Available Trainings (not enrolled)
$available_query = "SELECT 
                    t.training_id,
                    t.program_name,
                    t.description,
                    t.start_date,
                    t.end_date,
                    t.capacity,
                    t.enrolled_count,
                    t.prerequisites,
                    t.status,
                    (t.capacity - t.enrolled_count) as available_spots,
                    DATEDIFF(t.start_date, CURDATE()) as days_until_start,
                    (SELECT COUNT(*) FROM TRAINING_MILESTONES WHERE training_id = t.training_id) as total_milestones
                FROM TRAINING_PROGRAM t
                WHERE t.status IN ('upcoming', 'ongoing')
                    AND t.training_id NOT IN (
                        SELECT training_id FROM ENROLLMENT 
                        WHERE employee_id = ? AND status IN ('pending', 'approved', 'completed')
                    )
                ORDER BY t.start_date ASC";
$available_stmt = $conn->prepare($available_query);
$available_stmt->bind_param("i", $employee_id);
$available_stmt->execute();
$available_trainings = $available_stmt->get_result();

// 5. Milestone progress for each active training (for display in cards)
$milestones_data = [];
if ($enrolled_trainings && $enrolled_trainings->num_rows > 0) {
    $enrolled_trainings->data_seek(0);
    while ($training = $enrolled_trainings->fetch_assoc()) {
        $milestone_query = "SELECT 
                                pt.progress_id,
                                pt.milestone_id,
                                pt.milestone_title,
                                pt.completion_percentage,
                                pt.score,
                                pt.performance_status,
                                pt.last_updated,
                                tm.milestone_order,
                                tm.is_required
                            FROM PROGRESS_TRACKING pt
                            JOIN TRAINING_MILESTONES tm ON pt.milestone_id = tm.milestone_id
                            WHERE pt.employee_id = ? AND pt.training_id = ?
                            ORDER BY tm.milestone_order";
        $milestone_stmt = $conn->prepare($milestone_query);
        $milestone_stmt->bind_param("ii", $employee_id, $training['training_id']);
        $milestone_stmt->execute();
        $milestones_data[$training['training_id']] = $milestone_stmt->get_result();
    }
    $enrolled_trainings->data_seek(0);
}

// 6. Certificates earned
$certificates_query = "SELECT 
                        c.certificate_id,
                        c.certificate_name,
                        c.issuing_organization,
                        c.issue_date,
                        c.expiry_date,
                        c.verification_code,
                        c.file_path,
                        t.program_name,
                        t.training_id
                    FROM CERTIFICATE c
                    JOIN TRAINING_PROGRAM t ON c.training_id = t.training_id
                    WHERE c.employee_id = ?
                    ORDER BY c.issue_date DESC";
$certificates_stmt = $conn->prepare($certificates_query);
$certificates_stmt->bind_param("i", $employee_id);
$certificates_stmt->execute();
$certificates = $certificates_stmt->get_result();

// 7. Training categories for filter
$categories_query = "SELECT DISTINCT 
                        SUBSTRING_INDEX(program_name, ' ', 1) as category
                    FROM TRAINING_PROGRAM
                    ORDER BY category";
$categories_result = $conn->query($categories_query);

// ========== PRELOAD TRAINING DETAILS FOR MODAL ==========
$all_training_ids = [];
$enrolled_trainings->data_seek(0);
while ($row = $enrolled_trainings->fetch_assoc()) {
    $all_training_ids[] = $row['training_id'];
}
$available_trainings->data_seek(0);
while ($row = $available_trainings->fetch_assoc()) {
    $all_training_ids[] = $row['training_id'];
}
$pending_enrollments->data_seek(0);
while ($row = $pending_enrollments->fetch_assoc()) {
    $all_training_ids[] = $row['training_id'];
}

$all_training_ids = array_unique($all_training_ids);

// Fetch milestones for all these trainings
$milestones_by_training = [];
if (!empty($all_training_ids)) {
    $ids_string = implode(',', array_fill(0, count($all_training_ids), '?'));
    $milestones_sql = "SELECT training_id, milestone_id, milestone_title, milestone_order, is_required 
                       FROM TRAINING_MILESTONES 
                       WHERE training_id IN ($ids_string)
                       ORDER BY training_id, milestone_order";
    $milestones_stmt = $conn->prepare($milestones_sql);
    $types = str_repeat('i', count($all_training_ids));
    $milestones_stmt->bind_param($types, ...$all_training_ids);
    $milestones_stmt->execute();
    $milestones_result = $milestones_stmt->get_result();
    while ($row = $milestones_result->fetch_assoc()) {
        $tid = $row['training_id'];
        if (!isset($milestones_by_training[$tid])) {
            $milestones_by_training[$tid] = [];
        }
        $milestones_by_training[$tid][] = [
            'milestone_id' => $row['milestone_id'],
            'title' => $row['milestone_title'],
            'order' => $row['milestone_order'],
            'required' => (bool)$row['is_required']
        ];
    }
}

// Build JavaScript trainingDetails object
$training_details_js = [];
// Enrolled
$enrolled_trainings->data_seek(0);
while ($row = $enrolled_trainings->fetch_assoc()) {
    $training_details_js[$row['training_id']] = [
        'program_name' => $row['program_name'],
        'description' => $row['description'],
        'start_date' => $row['start_date'],
        'end_date' => $row['end_date'],
        'capacity' => $row['capacity'],
        'enrolled_count' => $row['enrolled_count'],
        'status' => $row['training_status'],
        'prerequisites' => $row['prerequisites'] ?? '',
        'enrollment_status' => $row['enrollment_status'],
        'milestones' => $milestones_by_training[$row['training_id']] ?? []
    ];
}
// Available
$available_trainings->data_seek(0);
while ($row = $available_trainings->fetch_assoc()) {
    $training_details_js[$row['training_id']] = [
        'program_name' => $row['program_name'],
        'description' => $row['description'],
        'start_date' => $row['start_date'],
        'end_date' => $row['end_date'],
        'capacity' => $row['capacity'],
        'enrolled_count' => $row['enrolled_count'],
        'status' => $row['status'],
        'prerequisites' => $row['prerequisites'] ?? '',
        'enrollment_status' => 'not_enrolled',
        'milestones' => $milestones_by_training[$row['training_id']] ?? []
    ];
}
// Pending (optional)
$pending_enrollments->data_seek(0);
while ($row = $pending_enrollments->fetch_assoc()) {
    if (!isset($training_details_js[$row['training_id']])) {
        $training_details_js[$row['training_id']] = [
            'program_name' => $row['program_name'],
            'description' => $row['description'],
            'start_date' => $row['start_date'],
            'end_date' => $row['end_date'],
            'capacity' => $row['capacity'],
            'enrolled_count' => $row['enrolled_count'],
            'status' => 'pending', // training status unknown, but okay
            'prerequisites' => '',
            'enrollment_status' => 'pending',
            'milestones' => $milestones_by_training[$row['training_id']] ?? []
        ];
    }
}

// Reset result pointers for later display
$enrolled_trainings->data_seek(0);
$available_trainings->data_seek(0);
$pending_enrollments->data_seek(0);
?>

<!-- Styles (same as original, keep everything) -->
<style>
    /* ========== TRAINING SPECIFIC STYLES ========== */
    .training-dashboard {
        display: grid;
        grid-template-columns: repeat(12, 1fr);
        gap: 1.5rem;
        margin-top: 1.5rem;
    }

    /* Welcome Card */
    .welcome-card {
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
    .welcome-card::before {
        content: '📚';
        position: absolute;
        bottom: -20px;
        right: -20px;
        font-size: 10rem;
        opacity: 0.1;
        transform: rotate(-15deg);
    }
    .welcome-content h1 {
        font-size: 2rem;
        font-weight: 700;
        margin-bottom: 0.5rem;
    }
    .welcome-content p {
        opacity: 0.9;
        font-size: 1rem;
    }
    .welcome-stats {
        display: flex;
        gap: 2rem;
        background: rgba(255,255,255,0.2);
        backdrop-filter: blur(10px);
        padding: 1rem 2rem;
        border-radius: 60px;
        border: 1px solid rgba(255,255,255,0.3);
    }
    .welcome-stat-item {
        text-align: center;
    }
    .welcome-stat-value {
        font-size: 1.8rem;
        font-weight: 700;
        line-height: 1.2;
    }
    .welcome-stat-label {
        font-size: 0.8rem;
        opacity: 0.8;
    }

    /* Stats Cards */
    .stat-card-modern {
        grid-column: span 3;
        background: white;
        border-radius: var(--radius-lg);
        padding: 1.5rem;
        box-shadow: var(--shadow);
        border: 1px solid var(--gray-200);
        transition: all 0.3s ease;
        position: relative;
        overflow: hidden;
    }
    .stat-card-modern:hover {
        transform: translateY(-5px);
        box-shadow: var(--shadow-lg);
    }
    .stat-card-modern::after {
        content: '';
        position: absolute;
        top: 0;
        right: 0;
        width: 80px;
        height: 80px;
        background: linear-gradient(135deg, transparent 50%, rgba(0,180,179,0.1) 50%);
        border-radius: 0 0 0 80px;
    }
    .stat-icon-modern {
        width: 50px;
        height: 50px;
        border-radius: 16px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.8rem;
        margin-bottom: 1rem;
    }
    .stat-value-modern {
        font-size: 2.2rem;
        font-weight: 800;
        color: var(--gray-800);
        line-height: 1.2;
    }
    .stat-label-modern {
        color: var(--gray-600);
        font-weight: 500;
        font-size: 0.9rem;
    }

    /* Tabs Navigation */
    .tabs-container {
        grid-column: span 12;
        background: white;
        border-radius: 60px;
        padding: 0.5rem;
        display: flex;
        gap: 0.5rem;
        border: 1px solid var(--gray-200);
        box-shadow: var(--shadow);
        margin-bottom: 0.5rem;
    }
    .tab-btn {
        flex: 1;
        padding: 1rem;
        border: none;
        background: transparent;
        border-radius: 50px;
        font-weight: 600;
        color: var(--gray-600);
        cursor: pointer;
        transition: all 0.2s;
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
    }
    .tab-btn i {
        font-size: 1.1rem;
    }
    .tab-btn:hover {
        background: var(--gray-100);
        color: var(--primary);
    }
    .tab-btn.active {
        background: var(--accent-gradient);
        color: white;
        box-shadow: 0 4px 12px rgba(0,180,179,0.3);
    }
    .tab-content {
        grid-column: span 12;
        display: none;
    }
    .tab-content.active {
        display: block;
    }

    /* Training Cards */
    .training-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
        gap: 1.5rem;
        margin-top: 1.5rem;
    }
    .training-card {
        background: white;
        border-radius: var(--radius-lg);
        padding: 1.5rem;
        box-shadow: var(--shadow);
        border: 1px solid var(--gray-200);
        transition: all 0.3s ease;
        position: relative;
        overflow: hidden;
    }
    .training-card:hover {
        transform: translateY(-5px);
        box-shadow: var(--shadow-lg);
        border-color: var(--accent-soft);
    }
    .training-card.completed {
        border-left: 4px solid var(--success);
    }
    .training-card.in_progress {
        border-left: 4px solid var(--accent);
    }
    .training-card.pending {
        border-left: 4px solid var(--warning);
    }
    .training-card.upcoming {
        border-left: 4px solid var(--info);
    }
    .training-card.overdue {
        border-left: 4px solid var(--danger);
    }

    .training-header {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        margin-bottom: 1rem;
    }
    .training-title {
        font-size: 1.2rem;
        font-weight: 700;
        color: var(--gray-800);
        margin-bottom: 0.3rem;
    }
    .training-meta {
        display: flex;
        gap: 1rem;
        font-size: 0.8rem;
        color: var(--gray-600);
        margin-bottom: 1rem;
        flex-wrap: wrap;
    }
    .training-meta i {
        color: var(--accent);
        margin-right: 4px;
    }

    /* Progress Bar */
    .progress-container {
        margin: 1rem 0;
    }
    .progress-header {
        display: flex;
        justify-content: space-between;
        font-size: 0.85rem;
        margin-bottom: 0.3rem;
    }
    .progress-bar-bg {
        height: 8px;
        background: var(--gray-200);
        border-radius: 20px;
        overflow: hidden;
    }
    .progress-bar-fill {
        height: 100%;
        border-radius: 20px;
        transition: width 0.3s ease;
    }
    .progress-bar-fill.accent { background: var(--accent); }
    .progress-bar-fill.success { background: var(--success); }
    .progress-bar-fill.warning { background: var(--warning); }
    .progress-bar-fill.info { background: var(--info); }
    .progress-bar-fill.danger { background: var(--danger); }

    /* Milestone List */
    .milestone-list {
        margin: 1rem 0;
        padding: 0.5rem 0;
        border-top: 1px solid var(--gray-200);
        border-bottom: 1px solid var(--gray-200);
    }
    .milestone-item {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 0.5rem 0;
    }
    .milestone-status {
        width: 24px;
        height: 24px;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 0.8rem;
    }
    .milestone-status.completed {
        background: var(--success-light);
        color: var(--success);
    }
    .milestone-status.in-progress {
        background: var(--info-light);
        color: var(--info);
    }
    .milestone-status.pending {
        background: var(--gray-200);
        color: var(--gray-600);
    }
    .milestone-title {
        flex: 1;
        font-size: 0.9rem;
    }
    .milestone-required {
        font-size: 0.7rem;
        padding: 0.2rem 0.5rem;
        border-radius: 20px;
        background: var(--gray-100);
        color: var(--gray-600);
    }

    /* Badges */
    .status-badge {
        padding: 0.3rem 1rem;
        border-radius: 30px;
        font-size: 0.75rem;
        font-weight: 600;
        display: inline-flex;
        align-items: center;
        gap: 5px;
    }
    .status-badge.in_progress { background: var(--accent-soft); color: var(--accent); }
    .status-badge.completed { background: var(--success-light); color: var(--success); }
    .status-badge.pending { background: var(--warning-light); color: var(--warning); }
    .status-badge.upcoming { background: var(--info-light); color: var(--info); }
    .status-badge.approved { background: var(--success-light); color: var(--success); }
    .status-badge.rejected { background: var(--danger-light); color: var(--danger); }
    .status-badge.withdrawn { background: var(--gray-200); color: var(--gray-600); }
    .status-badge.overdue { background: var(--danger-light); color: var(--danger); }

    /* Rating Stars */
    .rating-stars {
        display: inline-flex;
        gap: 2px;
    }
    .rating-stars i {
        font-size: 0.9rem;
        color: #FFD700;
    }
    .rating-stars i.inactive {
        color: var(--gray-300);
    }

    /* Filter Bar */
    .filter-bar {
        background: white;
        border-radius: 60px;
        padding: 0.8rem 1.5rem;
        display: flex;
        gap: 1rem;
        flex-wrap: wrap;
        align-items: center;
        border: 1px solid var(--gray-200);
        box-shadow: var(--shadow);
        margin-bottom: 1.5rem;
    }
    .filter-group {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        background: var(--gray-100);
        padding: 0.3rem;
        border-radius: 40px;
        flex: 1;
        min-width: 150px;
    }
    .filter-group i {
        color: var(--gray-500);
        margin-left: 1rem;
    }
    .filter-select, .filter-input {
        background: transparent;
        border: none;
        padding: 0.7rem 1rem 0.7rem 0;
        font-size: 0.95rem;
        width: 100%;
        outline: none;
        font-family: 'Inter', sans-serif;
    }
    .filter-select {
        cursor: pointer;
    }

    /* Certificate Card */
    .certificate-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
        gap: 1.5rem;
        margin-top: 1.5rem;
    }
    .certificate-card {
        background: linear-gradient(135deg, #fff, var(--gray-50));
        border-radius: var(--radius-lg);
        padding: 1.5rem;
        border: 1px solid var(--gray-200);
        box-shadow: var(--shadow);
        transition: all 0.3s ease;
        text-align: center;
        cursor: pointer;
    }
    .certificate-card:hover {
        transform: translateY(-5px);
        box-shadow: var(--shadow-lg);
        border-color: var(--accent);
    }
    .certificate-icon {
        font-size: 3rem;
        color: var(--accent);
        margin-bottom: 1rem;
    }
    .certificate-title {
        font-weight: 700;
        color: var(--gray-800);
        margin-bottom: 0.5rem;
    }
    .certificate-org {
        font-size: 0.8rem;
        color: var(--gray-600);
        margin-bottom: 0.5rem;
    }
    .certificate-date {
        font-size: 0.75rem;
        color: var(--gray-500);
    }

    /* Modal Styles */
    .modal {
        display: none;
        position: fixed;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        background: rgba(0,0,0,0.5);
        backdrop-filter: blur(5px);
        align-items: center;
        justify-content: center;
        z-index: 2000;
    }
    .modal-content {
        background: white;
        border-radius: 30px;
        width: 90%;
        max-width: 600px;
        max-height: 90vh;
        overflow-y: auto;
        animation: modalSlideIn 0.3s ease;
    }
    @keyframes modalSlideIn {
        from { opacity: 0; transform: translateY(-30px); }
        to { opacity: 1; transform: translateY(0); }
    }
    .modal-header {
        padding: 1.5rem 2rem;
        background: linear-gradient(135deg, var(--primary) 0%, var(--primary-light) 100%);
        color: white;
        border-radius: 30px 30px 0 0;
    }
    .modal-header h3 {
        display: flex;
        align-items: center;
        gap: 10px;
        font-size: 1.3rem;
    }
    .close-modal {
        background: rgba(255,255,255,0.2);
        border: none;
        color: white;
        width: 40px;
        height: 40px;
        border-radius: 50%;
        font-size: 1.5rem;
        cursor: pointer;
        display: flex;
        align-items: center;
        justify-content: center;
        transition: all 0.2s;
    }
    .close-modal:hover {
        background: rgba(255,255,255,0.3);
        transform: rotate(90deg);
    }
    .modal-body {
        padding: 2rem;
    }
    .modal-footer {
        padding: 1.5rem 2rem;
        background: var(--gray-100);
        display: flex;
        gap: 1rem;
        justify-content: flex-end;
        border-radius: 0 0 30px 30px;
    }

    /* Buttons */
    .btn {
        padding: 0.7rem 1.8rem;
        border-radius: 50px;
        font-weight: 600;
        font-size: 0.9rem;
        border: 1px solid transparent;
        transition: var(--transition);
        display: inline-flex;
        align-items: center;
        gap: 8px;
        cursor: pointer;
        text-decoration: none;
        font-family: 'Inter', sans-serif;
    }
    .btn-primary {
        background: var(--accent-gradient);
        color: white;
        box-shadow: 0 8px 16px rgba(0,180,179,0.25);
    }
    .btn-primary:hover {
        transform: translateY(-3px);
        box-shadow: 0 16px 25px rgba(0,180,179,0.35);
    }
    .btn-outline {
        background: white;
        border: 1px solid var(--gray-300);
        color: var(--gray-700);
    }
    .btn-outline:hover {
        background: var(--gray-100);
        border-color: var(--gray-400);
        transform: translateY(-2px);
    }
    .btn:disabled, .btn.disabled {
        opacity: 0.5;
        cursor: not-allowed;
        pointer-events: none;
    }

    /* Badge */
    .badge {
        padding: 0.2rem 0.8rem;
        border-radius: 30px;
        font-size: 0.7rem;
        font-weight: 600;
        display: inline-flex;
        align-items: center;
        gap: 4px;
    }

    /* Empty State */
    .empty-state {
        text-align: center;
        padding: 3rem;
        background: var(--gray-50);
        border-radius: var(--radius-lg);
        color: var(--gray-500);
    }
    .empty-state i {
        font-size: 4rem;
        margin-bottom: 1rem;
        opacity: 0.3;
    }
    .empty-state h4 {
        margin-bottom: 0.5rem;
        color: var(--gray-700);
    }
    .empty-state p {
        margin-bottom: 1.5rem;
        color: var(--gray-600);
    }

    /* Toast Notifications */
    .toast-notification {
        position: fixed;
        top: 90px;
        right: 30px;
        color: white;
        padding: 1rem 1.5rem;
        border-radius: 50px;
        box-shadow: 0 10px 25px rgba(0,0,0,0.2);
        z-index: 9999;
        display: flex;
        align-items: center;
        gap: 10px;
        font-weight: 500;
        animation: slideInRight 0.3s ease;
    }
    .toast-success {
        background: var(--success);
        border-left: 4px solid #0a4620;
    }
    .toast-error {
        background: var(--danger);
        border-left: 4px solid #8b2e2e;
    }
    .toast-warning {
        background: var(--warning);
        border-left: 4px solid #8b4e1a;
    }
    .toast-info {
        background: var(--info);
        border-left: 4px solid #1a4b6e;
    }
    @keyframes slideInRight {
        from { opacity: 0; transform: translateX(30px); }
        to { opacity: 1; transform: translateX(0); }
    }
    @keyframes slideOutRight {
        from { opacity: 1; transform: translateX(0); }
        to { opacity: 0; transform: translateX(30px); }
    }

    /* Alert Modern */
    .alert-modern {
        padding: 1rem 1.8rem;
        border-radius: 60px;
        margin-bottom: 2rem;
        display: flex;
        align-items: center;
        gap: 14px;
        font-weight: 500;
        background: white;
        box-shadow: var(--shadow-lg);
        border-left: 6px solid transparent;
        animation: slideIn 0.3s ease;
    }
    @keyframes slideIn {
        from { opacity: 0; transform: translateY(-10px); }
        to { opacity: 1; transform: translateY(0); }
    }
    .alert-success { border-left-color: var(--success); background: var(--success-light); color: #0a3622; }
    .alert-danger { border-left-color: var(--danger); background: var(--danger-light); color: #5f1f1f; }
    .alert-info { border-left-color: var(--info); background: var(--info-light); color: #1e5f8e; }
    .alert-warning { border-left-color: var(--warning); background: var(--warning-light); color: #b45a1c; }

    /* Utility Classes */
    .text-center { text-align: center; }
    .text-right { text-align: right; }
    .mt-1 { margin-top: 0.5rem; }
    .mt-2 { margin-top: 1rem; }
    .mt-3 { margin-top: 1.5rem; }
    .mt-4 { margin-top: 2rem; }
    .mb-1 { margin-bottom: 0.5rem; }
    .mb-2 { margin-bottom: 1rem; }
    .mb-3 { margin-bottom: 1.5rem; }
    .mb-4 { margin-bottom: 2rem; }
    .w-100 { width: 100%; }
    .d-flex { display: flex; }
    .flex-wrap { flex-wrap: wrap; }
    .align-center { align-items: center; }
    .justify-between { justify-content: space-between; }
    .gap-1 { gap: 0.5rem; }
    .gap-2 { gap: 1rem; }
    .gap-3 { gap: 1.5rem; }

    /* Responsive */
    @media (max-width: 1200px) {
        .stat-card-modern { grid-column: span 6; }
    }
    @media (max-width: 992px) {
        .training-grid { grid-template-columns: repeat(2, 1fr); }
    }
    @media (max-width: 768px) {
        .stat-card-modern { grid-column: span 12; }
        .welcome-card { flex-direction: column; text-align: center; gap: 1.5rem; }
        .welcome-stats { flex-wrap: wrap; justify-content: center; width: 100%; }
        .tabs-container { flex-wrap: wrap; border-radius: 30px; }
        .tab-btn { flex: auto; padding: 0.8rem; }
        .training-grid { grid-template-columns: 1fr; }
        .filter-bar { flex-direction: column; align-items: stretch; border-radius: 30px; }
        .filter-group { min-width: 100%; }
        .btn { width: 100%; justify-content: center; }
        .modal-content { width: 95%; }
    }
    @media (max-width: 480px) {
        .welcome-stats { flex-direction: column; gap: 1rem; }
        .welcome-stat-item { width: 100%; }
        .training-meta { flex-direction: column; gap: 0.5rem; }
    }
</style>

<!-- ========== TRAINING DASHBOARD ========== -->
<div class="training-dashboard">

    <!-- Welcome Card -->
    <div class="welcome-card">
        <div class="welcome-content">
            <h1>My Learning Journey</h1>
            <p>Track your progress, enroll in new courses, and earn certificates</p>
        </div>
        <div class="welcome-stats">
            <div class="welcome-stat-item">
                <div class="welcome-stat-value"><?php echo $stats['active_trainings']; ?></div>
                <div class="welcome-stat-label">Active</div>
            </div>
            <div class="welcome-stat-item">
                <div class="welcome-stat-value"><?php echo $stats['completed_trainings']; ?></div>
                <div class="welcome-stat-label">Completed</div>
            </div>
            <div class="welcome-stat-item">
                <div class="welcome-stat-value"><?php echo $stats['total_hours']; ?></div>
                <div class="welcome-stat-label">Hours</div>
            </div>
        </div>
    </div>

    <!-- Statistics Cards -->
    <div class="stat-card-modern">
        <div class="stat-icon-modern" style="background: #E8F0FE; color: var(--primary);">
            <i class="fas fa-play-circle"></i>
        </div>
        <div class="stat-value-modern"><?php echo $stats['active_trainings']; ?></div>
        <div class="stat-label-modern">Active Trainings</div>
    </div>

    <div class="stat-card-modern">
        <div class="stat-icon-modern" style="background: #E6F7EC; color: var(--success);">
            <i class="fas fa-check-circle"></i>
        </div>
        <div class="stat-value-modern"><?php echo $stats['completed_trainings']; ?></div>
        <div class="stat-label-modern">Completed</div>
    </div>

    <div class="stat-card-modern">
        <div class="stat-icon-modern" style="background: #FEF2E0; color: var(--warning);">
            <i class="fas fa-hourglass-half"></i>
        </div>
        <div class="stat-value-modern"><?php echo $stats['pending_trainings']; ?></div>
        <div class="stat-label-modern">Pending Approval</div>
    </div>

    <div class="stat-card-modern">
        <div class="stat-icon-modern" style="background: #F0E7FF; color: var(--purple);">
            <i class="fas fa-star"></i>
        </div>
        <div class="stat-value-modern"><?php echo round($stats['avg_score'], 1); ?>%</div>
        <div class="stat-label-modern">Average Score</div>
    </div>

    <!-- Tabs Navigation -->
    <div class="tabs-container">
        <button class="tab-btn active" onclick="switchTab('enrolled')" id="tab-enrolled">
            <i class="fas fa-book-open"></i> My Courses
        </button>
        <button class="tab-btn" onclick="switchTab('available')" id="tab-available">
            <i class="fas fa-search"></i> Available
        </button>
        <button class="tab-btn" onclick="switchTab('pending')" id="tab-pending">
            <i class="fas fa-clock"></i> Pending
            <?php if ($stats['pending_trainings'] > 0): ?>
                <span class="badge" style="background: var(--warning); color: white; margin-left: 5px;"><?php echo $stats['pending_trainings']; ?></span>
            <?php endif; ?>
        </button>
        <button class="tab-btn" onclick="switchTab('certificates')" id="tab-certificates">
            <i class="fas fa-certificate"></i> Certificates
        </button>
    </div>

    <!-- ========== ENROLLED COURSES TAB ========== -->
    <div id="enrolled-tab" class="tab-content active">
        <?php if ($enrolled_trainings && $enrolled_trainings->num_rows > 0): ?>
            <div class="training-grid">
                <?php while($training = $enrolled_trainings->fetch_assoc()): 
                    $status_class = $training['display_status'];
                    $progress = round($training['avg_completion'] ?? 0);
                    $milestones = $milestones_data[$training['training_id']] ?? null;
                ?>
                <div class="training-card <?php echo $status_class; ?>">
                    <div class="training-header">
                        <div>
                            <div class="training-title"><?php echo htmlspecialchars($training['program_name']); ?></div>
                            <span class="status-badge <?php echo $status_class; ?>">
                                <i class="fas fa-<?php 
                                    echo $status_class == 'in_progress' ? 'play' : 
                                        ($status_class == 'completed' ? 'check' : 
                                        ($status_class == 'upcoming' ? 'calendar' : 'exclamation')); 
                                ?>"></i>
                                <?php 
                                    echo $status_class == 'in_progress' ? 'In Progress' : 
                                        ($status_class == 'completed' ? 'Completed' : 
                                        ($status_class == 'upcoming' ? 'Upcoming' : 'Overdue')); 
                                ?>
                            </span>
                        </div>
                        <?php if ($training['final_rating']): ?>
                            <div class="rating-stars">
                                <?php for($i = 1; $i <= 5; $i++): ?>
                                    <i class="fas fa-star <?php echo $i <= $training['final_rating'] ? '' : 'inactive'; ?>"></i>
                                <?php endfor; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="training-meta">
                        <span><i class="far fa-calendar"></i> <?php echo date('M d, Y', strtotime($training['start_date'])); ?></span>
                        <span><i class="far fa-clock"></i> 
                            <?php 
                                if ($training['days_remaining'] > 0) echo $training['days_remaining'] . ' days left';
                                elseif ($training['days_remaining'] == 0) echo 'Ends today';
                                else echo abs($training['days_remaining']) . ' days overdue';
                            ?>
                        </span>
                    </div>

                    <!-- Progress Bar -->
                    <div class="progress-container">
                        <div class="progress-header">
                            <span>Overall Progress</span>
                            <span><?php echo $progress; ?>%</span>
                        </div>
                        <div class="progress-bar-bg">
                            <div class="progress-bar-fill <?php echo $progress == 100 ? 'success' : 'accent'; ?>" 
                                 style="width: <?php echo $progress; ?>%;"></div>
                        </div>
                    </div>

                    <!-- Milestones Preview -->
                    <?php if ($milestones && $milestones->num_rows > 0): ?>
                        <div class="milestone-list">
                            <?php 
                            $count = 0;
                            while($milestone = $milestones->fetch_assoc()): 
                                if ($count++ >= 3) break;
                                $m_status = $milestone['completion_percentage'] == 100 ? 'completed' : 
                                           ($milestone['completion_percentage'] > 0 ? 'in-progress' : 'pending');
                            ?>
                            <div class="milestone-item">
                                <div class="milestone-status <?php echo $m_status; ?>">
                                    <i class="fas fa-<?php 
                                        echo $m_status == 'completed' ? 'check' : 
                                            ($m_status == 'in-progress' ? 'spinner' : 'circle'); 
                                    ?>"></i>
                                </div>
                                <div class="milestone-title"><?php echo htmlspecialchars($milestone['milestone_title']); ?></div>
                                <?php if ($milestone['is_required']): ?>
                                    <span class="milestone-required">Required</span>
                                <?php endif; ?>
                            </div>
                            <?php endwhile; ?>
                            <?php if ($milestones->num_rows > 3): ?>
                                <div style="text-align: center; margin-top: 0.5rem;">
                                    <small style="color: var(--gray-500);">+<?php echo $milestones->num_rows - 3; ?> more milestones</small>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                    <!-- Action Buttons -->
                    <div style="display: flex; gap: 10px; margin-top: 1rem;">
                        <button class="btn btn-primary" style="flex: 1;" onclick="viewTrainingDetails(<?php echo $training['training_id']; ?>)">
                            <i class="fas fa-eye"></i> View Details
                        </button>
                        <button class="btn btn-outline" onclick="continueTraining(<?php echo $training['training_id']; ?>)">
                        <i class="fas fa-play"></i> Continue
                        </button>
                    </div>
                </div>
                <?php endwhile; ?>
            </div>
        <?php else: ?>
            <div class="empty-state">
                <i class="fas fa-book-open"></i>
                <h4 style="margin-bottom: 0.5rem;">No Enrolled Courses</h4>
                <p style="margin-bottom: 1.5rem;">You haven't enrolled in any training programs yet.</p>
                <button class="btn btn-primary" onclick="switchTab('available')">
                    <i class="fas fa-search"></i> Browse Available Courses
                </button>
            </div>
        <?php endif; ?>
    </div>

    <!-- ========== AVAILABLE COURSES TAB ========== -->
    <div id="available-tab" class="tab-content">
        <!-- Filter Bar -->
        <div class="filter-bar">
            <div class="filter-group">
                <i class="fas fa-search"></i>
                <input type="text" id="searchCourses" class="filter-input" placeholder="Search courses..." onkeyup="filterAvailableCourses()">
            </div>
            <div class="filter-group">
                <i class="fas fa-filter"></i>
                <select id="categoryFilter" class="filter-select" onchange="filterAvailableCourses()">
                    <option value="all">All Categories</option>
                    <?php 
                    if ($categories_result) {
                        while($cat = $categories_result->fetch_assoc()): 
                    ?>
                    <option value="<?php echo strtolower($cat['category']); ?>">
                        <?php echo htmlspecialchars($cat['category']); ?>
                    </option>
                    <?php 
                        endwhile;
                    } 
                    ?>
                </select>
            </div>
        </div>

        <?php if ($available_trainings && $available_trainings->num_rows > 0): ?>
            <div class="training-grid" id="availableCoursesGrid">
                <?php while($course = $available_trainings->fetch_assoc()): 
                    $available_spots = $course['available_spots'];
                    $spots_percent = ($course['enrolled_count'] / $course['capacity']) * 100;
                ?>
                <div class="training-card" data-title="<?php echo strtolower($course['program_name']); ?>" 
                     data-category="<?php echo strtolower(explode(' ', $course['program_name'])[0]); ?>">
                    <div class="training-header">
                        <div class="training-title"><?php echo htmlspecialchars($course['program_name']); ?></div>
                        <?php if ($available_spots <= 5 && $available_spots > 0): ?>
                            <span class="status-badge warning">Only <?php echo $available_spots; ?> left!</span>
                        <?php elseif ($available_spots <= 0): ?>
                            <span class="status-badge rejected">Full</span>
                        <?php endif; ?>
                    </div>

                    <div style="font-size: 0.9rem; color: var(--gray-600); margin-bottom: 1rem;">
                        <?php echo substr(htmlspecialchars($course['description']), 0, 100) . '...'; ?>
                    </div>

                    <div class="training-meta">
                        <span><i class="far fa-calendar"></i> Starts: <?php echo date('M d, Y', strtotime($course['start_date'])); ?></span>
                        <span><i class="far fa-clock"></i> <?php echo $course['days_until_start'] > 0 ? $course['days_until_start'] . ' days' : 'Starting soon'; ?></span>
                    </div>

                    <div class="training-meta">
                        <span><i class="fas fa-users"></i> <?php echo $course['enrolled_count']; ?>/<?php echo $course['capacity']; ?> enrolled</span>
                        <span><i class="fas fa-tasks"></i> <?php echo $course['total_milestones']; ?> milestones</span>
                    </div>

                    <!-- Enrollment Progress -->
                    <div class="progress-container">
                        <div class="progress-header">
                            <span>Enrollment</span>
                            <span><?php echo round($spots_percent); ?>% full</span>
                        </div>
                        <div class="progress-bar-bg">
                            <div class="progress-bar-fill warning" style="width: <?php echo $spots_percent; ?>%;"></div>
                        </div>
                    </div>

                    <!-- Prerequisites -->
                    <?php if (!empty($course['prerequisites'])): ?>
                        <div style="font-size: 0.8rem; color: var(--gray-500); margin: 0.5rem 0;">
                            <i class="fas fa-info-circle"></i> Prerequisites: <?php echo htmlspecialchars($course['prerequisites']); ?>
                        </div>
                    <?php endif; ?>

                    <!-- Action Buttons -->
                    <div style="margin-top: 1rem;">
                        <?php if ($available_spots > 0): ?>
                            <form method="POST" style="display: inline-block; width: 100%;">
                                <input type="hidden" name="action" value="enroll_training">
                                <input type="hidden" name="training_id" value="<?php echo $course['training_id']; ?>">
                                <button type="submit" class="btn btn-primary" style="width: 100%;" 
                                        onclick="return confirm('Are you sure you want to enroll in this course?')">
                                    <i class="fas fa-user-plus"></i> Enroll Now
                                </button>
                            </form>
                        <?php else: ?>
                            <button class="btn btn-outline" style="width: 100%;" disabled>
                                <i class="fas fa-ban"></i> Course Full
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endwhile; ?>
            </div>
        <?php else: ?>
            <div class="empty-state">
                <i class="fas fa-search"></i>
                <h4 style="margin-bottom: 0.5rem;">No Available Courses</h4>
                <p style="color: var(--gray-600);">Check back later for new training opportunities.</p>
            </div>
        <?php endif; ?>
    </div>

    <!-- ========== PENDING ENROLLMENTS TAB ========== -->
    <div id="pending-tab" class="tab-content">
        <?php if ($pending_enrollments && $pending_enrollments->num_rows > 0): ?>
            <div class="training-grid">
                <?php while($pending = $pending_enrollments->fetch_assoc()): ?>
                <div class="training-card pending">
                    <div class="training-header">
                        <div class="training-title"><?php echo htmlspecialchars($pending['program_name']); ?></div>
                        <span class="status-badge pending">
                            <i class="fas fa-clock"></i> Pending Approval
                        </span>
                    </div>

                    <div class="training-meta">
                        <span><i class="far fa-calendar"></i> Starts: <?php echo date('M d, Y', strtotime($pending['start_date'])); ?></span>
                        <span><i class="far fa-clock"></i> in <?php echo $pending['days_until_start']; ?> days</span>
                    </div>

                    <div class="training-meta">
                        <span><i class="fas fa-users"></i> <?php echo $pending['enrolled_count']; ?>/<?php echo $pending['capacity']; ?> enrolled</span>
                        <span><i class="far fa-calendar-check"></i> Requested: <?php echo date('M d', strtotime($pending['enrollment_date'])); ?></span>
                    </div>

                    <div style="background: var(--warning-light); padding: 0.8rem; border-radius: 12px; margin: 1rem 0;">
                        <i class="fas fa-info-circle" style="color: var(--warning);"></i>
                        <small>Your enrollment request is pending approval from the administrator.</small>
                    </div>

                    <!-- Withdraw Button -->
                    <form method="POST" onsubmit="return confirm('Are you sure you want to withdraw this enrollment request?')">
                        <input type="hidden" name="action" value="withdraw_enrollment">
                        <input type="hidden" name="enrollment_id" value="<?php echo $pending['enrollment_id']; ?>">
                        <button type="submit" class="btn btn-outline" style="width: 100%; border-color: var(--danger); color: var(--danger);">
                            <i class="fas fa-times"></i> Withdraw Request
                        </button>
                    </form>
                </div>
                <?php endwhile; ?>
            </div>
        <?php else: ?>
            <div class="empty-state">
                <i class="fas fa-clock"></i>
                <h4 style="margin-bottom: 0.5rem;">No Pending Requests</h4>
                <p>You don't have any pending enrollment requests.</p>
            </div>
        <?php endif; ?>
    </div>

    <!-- ========== CERTIFICATES TAB ========== -->
    <div id="certificates-tab" class="tab-content">
        <?php if ($certificates && $certificates->num_rows > 0): ?>
            <div class="certificate-grid">
                <?php while($cert = $certificates->fetch_assoc()): ?>
                <div class="certificate-card" onclick="viewCertificate(<?php echo $cert['certificate_id']; ?>)">
                    <div class="certificate-icon">
                        <i class="fas fa-certificate"></i>
                    </div>
                    <div class="certificate-title"><?php echo htmlspecialchars($cert['certificate_name']); ?></div>
                    <div class="certificate-org"><?php echo htmlspecialchars($cert['issuing_organization']); ?></div>
                    <div class="certificate-date">Issued: <?php echo date('M d, Y', strtotime($cert['issue_date'])); ?></div>
                    <?php if ($cert['expiry_date']): ?>
                        <div class="certificate-date">Expires: <?php echo date('M d, Y', strtotime($cert['expiry_date'])); ?></div>
                    <?php endif; ?>
                    <div style="margin-top: 1rem;">
                        <span class="badge" style="background: var(--accent-soft); color: var(--accent);">
                            <i class="fas fa-code"></i> <?php echo $cert['verification_code']; ?>
                        </span>
                    </div>
                </div>
                <?php endwhile; ?>
            </div>
        <?php else: ?>
            <div class="empty-state">
                <i class="fas fa-certificate"></i>
                <h4 style="margin-bottom: 0.5rem;">No Certificates Yet</h4>
                <p>Complete training programs to earn certificates.</p>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- ========== TRAINING DETAILS MODAL ========== -->
<div class="modal" id="trainingDetailsModal">
    <div class="modal-content">
        <div class="modal-header">
            <h3><i class="fas fa-info-circle"></i> Training Details</h3>
            <button class="close-modal" onclick="closeModal('trainingDetailsModal')">&times;</button>
        </div>
        <div class="modal-body" id="trainingDetailsContent">
            <!-- Loaded dynamically via JavaScript -->
        </div>
        <div class="modal-footer">
            <button class="btn btn-outline" onclick="closeModal('trainingDetailsModal')">Close</button>
        </div>
    </div>
</div>

<!-- ========== CERTIFICATE MODAL ========== -->
<div class="modal" id="certificateModal">
    <div class="modal-content" style="max-width: 400px;">
        <div class="modal-header" style="background: linear-gradient(145deg, #7b4b9a, #5a3a72);">
            <h3><i class="fas fa-certificate"></i> Certificate</h3>
            <button class="close-modal" onclick="closeModal('certificateModal')">&times;</button>
        </div>
        <div class="modal-body" id="certificateContent">
            <!-- Loaded dynamically -->
        </div>
        <div class="modal-footer">
            <button class="btn btn-primary" onclick="downloadCertificate()">
                <i class="fas fa-download"></i> Download
            </button>
            <button class="btn btn-outline" onclick="closeModal('certificateModal')">Close</button>
        </div>
    </div>
</div>

<script>
// ========== PRELOADED TRAINING DETAILS ==========
var trainingDetails = <?php echo json_encode($training_details_js); ?>;

// Helper to format dates
function formatDate(dateString) {
    if (!dateString) return 'N/A';
    const options = { year: 'numeric', month: 'short', day: 'numeric' };
    return new Date(dateString).toLocaleDateString(undefined, options);
}

// ========== VIEW TRAINING DETAILS (USING PRELOADED DATA) ==========
function viewTrainingDetails(trainingId) {
    var data = trainingDetails[trainingId];
    if (!data) {
        document.getElementById('trainingDetailsContent').innerHTML = `
            <div style="text-align: center; padding: 2rem; color: var(--danger);">
                <i class="fas fa-exclamation-circle" style="font-size: 3rem; margin-bottom: 1rem;"></i>
                <h4>Error</h4>
                <p>Training details not found.</p>
            </div>
        `;
        openModal('trainingDetailsModal');
        return;
    }

    // Build milestones HTML
    let milestonesHtml = '';
    if (data.milestones && data.milestones.length > 0) {
        milestonesHtml = '<div style="margin-top: 1.5rem;"><h4 style="margin-bottom: 1rem;">Milestones</h4><ul style="list-style: none; padding: 0;">';
        data.milestones.forEach(m => {
            milestonesHtml += `
                <li style="display: flex; align-items: center; gap: 10px; padding: 0.5rem 0; border-bottom: 1px solid var(--gray-200);">
                    <span style="width: 30px; height: 30px; border-radius: 50%; background: var(--accent-soft); color: var(--accent); display: flex; align-items: center; justify-content: center; font-weight: 700;">${m.order}</span>
                    <span>${m.title}</span>
                    ${m.required ? '<span class="badge" style="background: var(--warning-light); color: var(--warning);">Required</span>' : ''}
                </li>
            `;
        });
        milestonesHtml += '</ul></div>';
    } else {
        milestonesHtml = '<p style="color: var(--gray-500); margin-top: 1rem;">No milestones defined for this training.</p>';
    }

    // Determine action button based on enrollment status
    let actionButton = '';
    const spotsLeft = data.capacity - data.enrolled_count;
    if (data.enrollment_status === 'not_enrolled') {
        if (spotsLeft > 0 && (data.status === 'upcoming' || data.status === 'ongoing')) {
            actionButton = `
                <form method="POST" style="display: inline;">
                    <input type="hidden" name="action" value="enroll_training">
                    <input type="hidden" name="training_id" value="${trainingId}">
                    <button type="submit" class="btn btn-primary" onclick="return confirm('Enroll in this course?')">
                        <i class="fas fa-user-plus"></i> Enroll Now
                    </button>
                </form>
            `;
        } else {
            actionButton = `<button class="btn btn-outline" disabled><i class="fas fa-ban"></i> ${spotsLeft <= 0 ? 'Full' : 'Not Available'}</button>`;
        }
    } else if (data.enrollment_status === 'approved' || data.enrollment_status === 'completed') {
        actionButton = `<a href="training_progress.php?training_id=${trainingId}" class="btn btn-primary"><i class="fas fa-play"></i> Continue</a>`;
    } else if (data.enrollment_status === 'pending') {
        actionButton = `<span class="status-badge pending"><i class="fas fa-clock"></i> Pending Approval</span>`;
    }

    // Build full content
    const content = `
        <div style="display: flex; flex-direction: column; gap: 1.2rem;">
            <div>
                <h2 style="font-size: 1.5rem; color: var(--primary); margin-bottom: 0.5rem;">${data.program_name}</h2>
                <p style="color: var(--gray-700);">${data.description || 'No description provided.'}</p>
            </div>

            <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 1rem; background: var(--gray-50); padding: 1rem; border-radius: var(--radius);">
                <div><i class="far fa-calendar" style="color: var(--accent);"></i> <strong>Start:</strong> ${formatDate(data.start_date)}</div>
                <div><i class="far fa-calendar-check" style="color: var(--accent);"></i> <strong>End:</strong> ${formatDate(data.end_date)}</div>
                <div><i class="fas fa-users" style="color: var(--accent);"></i> <strong>Enrolled:</strong> ${data.enrolled_count}/${data.capacity} (${spotsLeft} left)</div>
                <div><i class="fas fa-tag" style="color: var(--accent);"></i> <strong>Status:</strong> <span class="status-badge ${data.status}">${data.status}</span></div>
            </div>

            <div>
                <h4 style="margin-bottom: 0.5rem;"><i class="fas fa-info-circle"></i> Prerequisites</h4>
                <p style="color: var(--gray-700);">${data.prerequisites || 'None'}</p>
            </div>

            ${milestonesHtml}

            <div style="margin-top: 1rem; text-align: center;">
                ${actionButton}
            </div>
        </div>
    `;

    document.getElementById('trainingDetailsContent').innerHTML = content;
    openModal('trainingDetailsModal');
}

// ========== CONTINUE TRAINING ==========
function continueTraining(trainingId) {
    window.location.href = `training_progress.php?training_id=${trainingId}`;
}

// ========== VIEW CERTIFICATE ==========
function viewCertificate(certificateId) {
    document.getElementById('certificateContent').innerHTML = `
        <div style="text-align: center; padding: 2rem;">
            <i class="fas fa-spinner fa-spin" style="font-size: 2rem; color: var(--accent);"></i>
            <p style="margin-top: 1rem;">Loading certificate...</p>
        </div>
    `;
    openModal('certificateModal');
    
    // Simulate loading (replace with actual AJAX if needed)
    setTimeout(() => {
        document.getElementById('certificateContent').innerHTML = `
            <div style="text-align: center;">
                <div style="background: linear-gradient(135deg, #1e3a5f, #2b4c7c); color: white; padding: 2rem; border-radius: 16px; margin-bottom: 1.5rem;">
                    <i class="fas fa-certificate" style="font-size: 3rem; margin-bottom: 1rem;"></i>
                    <h3 style="color: white;">Certificate of Completion</h3>
                    <p style="opacity: 0.8;">Certificate ID: #${certificateId}</p>
                </div>
                <p style="margin: 1rem 0;">This certifies that</p>
                <h4 style="font-size: 1.3rem;">${document.querySelector('.profile-name')?.textContent || 'Employee'}</h4>
                <p style="margin: 1rem 0;">has successfully completed the training program</p>
                <h5 style="color: var(--accent); margin-bottom: 1rem;">Program Name</h5>
                <p style="font-size: 0.85rem; color: var(--gray-500);">Issued: ${new Date().toLocaleDateString()}</p>
            </div>
        `;
    }, 1000);
}

// ========== DOWNLOAD CERTIFICATE ==========
function downloadCertificate() {
    alert('Certificate download functionality would be implemented here.');
}

// ========== TAB SWITCHING ==========
function switchTab(tabName) {
    document.querySelectorAll('.tab-content').forEach(tab => tab.classList.remove('active'));
    document.querySelectorAll('.tab-btn').forEach(btn => btn.classList.remove('active'));
    
    document.getElementById(tabName + '-tab').classList.add('active');
    document.getElementById('tab-' + tabName).classList.add('active');
}

// ========== FILTER AVAILABLE COURSES ==========
function filterAvailableCourses() {
    const searchTerm = document.getElementById('searchCourses').value.toLowerCase();
    const category = document.getElementById('categoryFilter').value;
    const courses = document.querySelectorAll('#availableCoursesGrid .training-card');
    
    courses.forEach(course => {
        const title = course.dataset.title;
        const courseCategory = course.dataset.category;
        
        let show = true;
        if (searchTerm && !title.includes(searchTerm)) show = false;
        if (category !== 'all' && courseCategory !== category) show = false;
        
        course.style.display = show ? 'block' : 'none';
    });
}

// ========== MODAL FUNCTIONS ==========
function openModal(modalId) {
    document.getElementById(modalId).style.display = 'flex';
}

function closeModal(modalId) {
    document.getElementById(modalId).style.display = 'none';
}

window.addEventListener('click', (e) => {
    if (e.target.classList.contains('modal')) {
        e.target.style.display = 'none';
    }
});

// ========== TOAST NOTIFICATIONS ==========
<?php if ($success_message): ?>
showToast('<?php echo addslashes($success_message); ?>', 'success');
<?php elseif ($error_message): ?>
showToast('<?php echo addslashes($error_message); ?>', 'error');
<?php endif; ?>

function showToast(message, type) {
    const toast = document.createElement('div');
    toast.className = `toast-notification toast-${type}`;
    toast.innerHTML = `
        <i class="fas fa-${type === 'success' ? 'check-circle' : 'exclamation-circle'}"></i>
        ${message}
    `;
    document.body.appendChild(toast);
    
    setTimeout(() => {
        toast.style.animation = 'slideOutRight 0.3s ease';
        setTimeout(() => toast.remove(), 300);
    }, 3000);
}

// Auto-dismiss alerts
setTimeout(() => {
    document.querySelectorAll('.alert-modern').forEach(el => {
        if (el) el.style.display = 'none';
    });
}, 4000);
</script>

<?php $conn->close(); ?>