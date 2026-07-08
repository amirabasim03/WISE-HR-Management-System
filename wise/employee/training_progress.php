<?php
ob_start();
require_once 'frame.php';

// Set current page for active state
$current_page = 'my_trainings.php'; // Keep trainings as active parent

// Get training ID from URL
$training_id = isset($_GET['training_id']) ? intval($_GET['training_id']) : 0;

// ========== VALIDATE ACCESS ==========
// Check if employee is enrolled and approved for this training
$access_sql = "SELECT e.status, t.* 
               FROM ENROLLMENT e
               JOIN TRAINING_PROGRAM t ON e.training_id = t.training_id
               WHERE e.employee_id = ? AND e.training_id = ? AND e.status IN ('approved', 'completed')";
$access_stmt = $conn->prepare($access_sql);
$access_stmt->bind_param("ii", $employee_id, $training_id);
$access_stmt->execute();
$access_result = $access_stmt->get_result();

if ($access_result->num_rows === 0) {
    // No access, redirect to my_trainings with error
    header("Location: my_trainings.php?error=not_enrolled");
    exit;
}

$training = $access_result->fetch_assoc();

// ========== HANDLE PROGRESS UPDATE ==========
$success_message = '';
$error_message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_progress'])) {
    // Loop through submitted milestone progress
foreach ($_POST['milestone'] as $milestone_id => $data) {
    $is_completed = isset($data['completed']) && $data['completed'] == '1';
    $percentage = isset($data['percentage']) ? intval($data['percentage']) : 0;

    // إذا شال التيك، لا تخلّي 100 القديمة تنحفظ مرة ثانية
    if ($is_completed) {
        $completion = 100;
    } else {
        $completion = ($percentage == 100) ? 0 : $percentage;
    }

    $notes = isset($data['notes']) ? trim($data['notes']) : '';
    
    

        // Check if progress record exists for this milestone
        $check_sql = "SELECT progress_id FROM PROGRESS_TRACKING 
                      WHERE employee_id = ? AND training_id = ? AND milestone_id = ?";
        $check_stmt = $conn->prepare($check_sql);
        $check_stmt->bind_param("iii", $employee_id, $training_id, $milestone_id);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result();
        
        if ($check_result->num_rows > 0) {
            // Update existing
            $progress = $check_result->fetch_assoc();
            $update_sql = "UPDATE PROGRESS_TRACKING 
                           SET completion_percentage = ?, notes = ?, last_updated = NOW()
                           WHERE progress_id = ?";
            $update_stmt = $conn->prepare($update_sql);
            $update_stmt->bind_param("isi", $completion, $notes, $progress['progress_id']);
            $update_stmt->execute();
        } else {
            // Insert new
            $insert_sql = "INSERT INTO PROGRESS_TRACKING 
                          (employee_id, training_id, milestone_id, milestone_title, completion_percentage, notes)
                          SELECT ?, ?, ?, milestone_title, ?, ?
                          FROM TRAINING_MILESTONES WHERE milestone_id = ?";
            $insert_stmt = $conn->prepare($insert_sql);
            $insert_stmt->bind_param("iiiisi", $employee_id, $training_id, $milestone_id, $completion, $notes, $milestone_id);
            $insert_stmt->execute();
        }
    }
    
    // Recalculate overall progress in ENROLLMENT? (optional)
    // We could update attendance_rate based on average completion
    $avg_sql = "SELECT AVG(completion_percentage) as avg_progress 
                FROM PROGRESS_TRACKING 
                WHERE employee_id = ? AND training_id = ?";
    $avg_stmt = $conn->prepare($avg_sql);
    $avg_stmt->bind_param("ii", $employee_id, $training_id);
    $avg_stmt->execute();
    $avg_result = $avg_stmt->get_result();
    $avg_row = $avg_result->fetch_assoc();
    $avg_progress = $avg_row['avg_progress'] ?? 0;
    
    $update_enroll_sql = "UPDATE ENROLLMENT SET attendance_rate = ? 
                          WHERE employee_id = ? AND training_id = ?";
    $update_enroll_stmt = $conn->prepare($update_enroll_sql);
    $update_enroll_stmt->bind_param("dii", $avg_progress, $employee_id, $training_id);
    $update_enroll_stmt->execute();
    
    $success_message = "Progress updated successfully!";
}

// ========== FETCH MILESTONES AND PROGRESS ==========
// Get all milestones for this training
$milestones_sql = "SELECT m.* 
                   FROM TRAINING_MILESTONES m
                   WHERE m.training_id = ?
                   ORDER BY m.milestone_order ASC";
$milestones_stmt = $conn->prepare($milestones_sql);
$milestones_stmt->bind_param("i", $training_id);
$milestones_stmt->execute();
$milestones = $milestones_stmt->get_result();

// Get existing progress for each milestone
$progress_sql = "SELECT milestone_id, completion_percentage, notes 
                 FROM PROGRESS_TRACKING 
                 WHERE employee_id = ? AND training_id = ?";
$progress_stmt = $conn->prepare($progress_sql);
$progress_stmt->bind_param("ii", $employee_id, $training_id);
$progress_stmt->execute();
$progress_result = $progress_stmt->get_result();

$progress_data = [];
while ($p = $progress_result->fetch_assoc()) {
    $progress_data[$p['milestone_id']] = $p;
}

// Calculate overall progress
$total_milestones = $milestones->num_rows;
$completed_milestones = 0;
$total_weighted = 0;
$milestones->data_seek(0);
while ($m = $milestones->fetch_assoc()) {
    $completion = isset($progress_data[$m['milestone_id']]) ? $progress_data[$m['milestone_id']]['completion_percentage'] : 0;
    if ($completion >= 100) {
        $completed_milestones++;
    }
    // Weighted by required? For simplicity, equal weight
    $total_weighted += $completion;
}
$overall_progress = $total_milestones > 0 ? round($total_weighted / $total_milestones, 1) : 0;
$milestones->data_seek(0);

// Check if training is completed (all required milestones 100%)
$all_required_completed = true;
$milestones->data_seek(0);
while ($m = $milestones->fetch_assoc()) {
    if ($m['is_required']) {
        $completion = isset($progress_data[$m['milestone_id']]) ? $progress_data[$m['milestone_id']]['completion_percentage'] : 0;
        if ($completion < 100) {
            $all_required_completed = false;
            break;
        }
    }
}
$milestones->data_seek(0);

// If all required done and training not marked completed, we could auto-complete? But keep manual for now.

// ========== FETCH CERTIFICATE IF EXISTS ==========
$cert_sql = "SELECT * FROM CERTIFICATE WHERE employee_id = ? AND training_id = ?";
$cert_stmt = $conn->prepare($cert_sql);
$cert_stmt->bind_param("ii", $employee_id, $training_id);
$cert_stmt->execute();
$certificate = $cert_stmt->get_result()->fetch_assoc();

// ========== FETCH FINAL EVALUATION (if any) ==========
$eval_sql = "SELECT final_rating, final_score, final_status, final_notes, evaluated_date 
             FROM ENROLLMENT WHERE employee_id = ? AND training_id = ?";
$eval_stmt = $conn->prepare($eval_sql);
$eval_stmt->bind_param("ii", $employee_id, $training_id);
$eval_stmt->execute();
$evaluation = $eval_stmt->get_result()->fetch_assoc();

if ($training_id <= 0) {
    header("Location: my_trainings.php?error=choose_training");
    exit;
}
?>

<!-- Page Styles -->
<style>
    /* Reuse many styles from my_trainings, plus additional progress-specific */
    .progress-dashboard {
        display: grid;
        grid-template-columns: repeat(12, 1fr);
        gap: 1.5rem;
        margin-top: 1.5rem;
    }

    /* Training Header Card */
    .training-header-card {
        grid-column: span 12;
        background: linear-gradient(135deg, var(--primary) 0%, var(--primary-light) 100%);
        border-radius: var(--radius-lg);
        padding: 2rem;
        color: white;
        box-shadow: var(--shadow-lg);
        position: relative;
        overflow: hidden;
    }
    .training-header-card::after {
        content: '📊';
        position: absolute;
        bottom: -20px;
        right: -20px;
        font-size: 8rem;
        opacity: 0.1;
        transform: rotate(10deg);
    }
    .training-header-content {
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 1.5rem;
    }
    .training-title h1 {
        font-size: 2rem;
        font-weight: 700;
        margin-bottom: 0.5rem;
    }
    .training-meta {
        display: flex;
        gap: 2rem;
        background: rgba(255,255,255,0.15);
        backdrop-filter: blur(10px);
        padding: 1rem 2rem;
        border-radius: 60px;
    }
    .training-meta-item {
        text-align: center;
    }
    .training-meta-value {
        font-size: 1.5rem;
        font-weight: 700;
    }
    .training-meta-label {
        font-size: 0.8rem;
        opacity: 0.8;
    }

    /* Overall Progress Card */
    .overall-progress-card {
        grid-column: span 12;
        background: white;
        border-radius: var(--radius-lg);
        padding: 1.5rem;
        box-shadow: var(--shadow);
        border: 1px solid var(--gray-200);
        display: flex;
        align-items: center;
        gap: 2rem;
        flex-wrap: wrap;
    }
    .progress-circle {
        width: 120px;
        height: 120px;
        position: relative;
    }
    .progress-circle svg {
        width: 120px;
        height: 120px;
        transform: rotate(-90deg);
    }
    .progress-circle-bg {
        fill: none;
        stroke: var(--gray-200);
        stroke-width: 8;
    }
    .progress-circle-fill {
        fill: none;
        stroke: var(--accent);
        stroke-width: 8;
        stroke-linecap: round;
        stroke-dasharray: 314.159; /* 2 * pi * 50 */
        stroke-dashoffset: <?php echo 314.159 * (1 - $overall_progress / 100); ?>;
        transition: stroke-dashoffset 0.3s;
    }
    .progress-circle-text {
        position: absolute;
        top: 50%;
        left: 50%;
        transform: translate(-50%, -50%);
        font-size: 1.8rem;
        font-weight: 800;
        color: var(--gray-800);
    }
    .progress-stats {
        flex: 1;
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(120px, 1fr));
        gap: 1rem;
    }
    .stat-box {
        background: var(--gray-50);
        border-radius: var(--radius);
        padding: 1rem;
        text-align: center;
    }
    .stat-box .value {
        font-size: 1.5rem;
        font-weight: 700;
        color: var(--primary);
    }
    .stat-box .label {
        font-size: 0.8rem;
        color: var(--gray-600);
    }

    /* Milestones Grid */
    .milestones-grid {
        grid-column: span 8;
        display: flex;
        flex-direction: column;
        gap: 1rem;
    }
    .milestone-card {
        background: white;
        border-radius: var(--radius-lg);
        padding: 1.2rem;
        box-shadow: var(--shadow);
        border: 1px solid var(--gray-200);
        transition: all 0.2s;
    }
    .milestone-card:hover {
        box-shadow: var(--shadow-md);
        border-color: var(--accent-soft);
    }
    .milestone-header {
        display: flex;
        align-items: center;
        gap: 1rem;
        margin-bottom: 0.8rem;
        flex-wrap: wrap;
    }
    .milestone-order {
        width: 30px;
        height: 30px;
        border-radius: 50%;
        background: var(--accent-soft);
        color: var(--accent);
        display: flex;
        align-items: center;
        justify-content: center;
        font-weight: 700;
        font-size: 0.9rem;
    }
    .milestone-title {
        font-weight: 600;
        color: var(--gray-800);
        flex: 1;
    }
    .milestone-required {
        padding: 0.2rem 0.8rem;
        background: var(--warning-light);
        color: var(--warning);
        border-radius: 30px;
        font-size: 0.7rem;
        font-weight: 600;
    }
    .milestone-progress {
        display: flex;
        align-items: center;
        gap: 1rem;
        margin-top: 0.8rem;
    }
    .progress-input-group {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        background: var(--gray-100);
        padding: 0.3rem 0.8rem;
        border-radius: 40px;
    }
    .progress-input-group input[type="number"] {
        width: 70px;
        border: none;
        background: transparent;
        font-weight: 600;
        text-align: center;
    }
    .progress-input-group input[type="checkbox"] {
        width: 20px;
        height: 20px;
        accent-color: var(--accent);
    }
    .milestone-notes {
        margin-top: 0.8rem;
        font-size: 0.85rem;
        color: var(--gray-600);
        background: var(--gray-50);
        padding: 0.5rem 1rem;
        border-radius: 30px;
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }
    .milestone-notes i {
        color: var(--accent);
    }

    /* Sidebar */
    .progress-sidebar {
        grid-column: span 4;
        display: flex;
        flex-direction: column;
        gap: 1.5rem;
    }
    .info-card {
        background: white;
        border-radius: var(--radius-lg);
        padding: 1.5rem;
        box-shadow: var(--shadow);
        border: 1px solid var(--gray-200);
    }
    .info-card h3 {
        font-size: 1.1rem;
        margin-bottom: 1rem;
        display: flex;
        align-items: center;
        gap: 8px;
        color: var(--gray-700);
    }
    .info-item {
        display: flex;
        justify-content: space-between;
        padding: 0.5rem 0;
        border-bottom: 1px dashed var(--gray-200);
    }
    .info-item:last-child {
        border-bottom: none;
    }
    .info-label {
        color: var(--gray-600);
    }
    .info-value {
        font-weight: 600;
        color: var(--gray-800);
    }
    .certificate-badge {
        background: linear-gradient(145deg, #7b4b9a, #5a3a72);
        color: white;
        padding: 1rem;
        border-radius: var(--radius);
        text-align: center;
        margin-top: 1rem;
    }
    .certificate-badge i {
        font-size: 2rem;
        margin-bottom: 0.5rem;
    }

    /* Action Buttons */
    .action-buttons {
        grid-column: span 12;
        display: flex;
        gap: 1rem;
        justify-content: flex-end;
        margin: 1rem 0;
    }

    /* Alert/Toast */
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
    .toast-success { background: var(--success); }
    .toast-error { background: var(--danger); }
    @keyframes slideInRight {
        from { opacity: 0; transform: translateX(30px); }
        to { opacity: 1; transform: translateX(0); }
    }
    @keyframes slideOutRight {
        from { opacity: 1; transform: translateX(0); }
        to { opacity: 0; transform: translateX(30px); }
    }

    /* Responsive */
    @media (max-width: 992px) {
        .milestones-grid { grid-column: span 12; }
        .progress-sidebar { grid-column: span 12; }
        .training-header-content { flex-direction: column; align-items: flex-start; }
        .training-meta { width: 100%; justify-content: center; }
    }
    @media (max-width: 576px) {
        .progress-circle { width: 80px; height: 80px; }
        .progress-circle svg { width: 80px; height: 80px; }
        .progress-circle-text { font-size: 1.2rem; }
        .milestone-header { flex-direction: column; align-items: flex-start; }
    }
</style>

<!-- ========== PROGRESS DASHBOARD ========== -->
<div class="progress-dashboard">

    <!-- Training Header -->
    <div class="training-header-card">
        <div class="training-header-content">
            <div class="training-title">
                <h1><?php echo htmlspecialchars($training['program_name']); ?></h1>
                <p><?php echo htmlspecialchars($training['description']); ?></p>
            </div>
            <div class="training-meta">
                <div class="training-meta-item">
                    <div class="training-meta-value"><?php echo date('M d', strtotime($training['start_date'])); ?></div>
                    <div class="training-meta-label">Start</div>
                </div>
                <div class="training-meta-item">
                    <div class="training-meta-value"><?php echo date('M d', strtotime($training['end_date'])); ?></div>
                    <div class="training-meta-label">End</div>
                </div>
                <div class="training-meta-item">
                    <div class="training-meta-value"><?php echo $training['status']; ?></div>
                    <div class="training-meta-label">Status</div>
                </div>
            </div>
        </div>
    </div>

    <!-- Overall Progress Card -->
    <div class="overall-progress-card">
        <div class="progress-circle">
            <svg viewBox="0 0 120 120">
                <circle class="progress-circle-bg" cx="60" cy="60" r="50"></circle>
                <circle class="progress-circle-fill" cx="60" cy="60" r="50"></circle>
            </svg>
            <div class="progress-circle-text"><?php echo $overall_progress; ?>%</div>
        </div>
        <div class="progress-stats">
            <div class="stat-box">
                <div class="value"><?php echo $completed_milestones; ?>/<?php echo $total_milestones; ?></div>
                <div class="label">Milestones Done</div>
            </div>
            <div class="stat-box">
                <div class="value"><?php echo $training['enrolled_count']; ?></div>
                <div class="label">Classmates</div>
            </div>
            <?php if ($evaluation['final_score']): ?>
            <div class="stat-box">
                <div class="value"><?php echo $evaluation['final_score']; ?>%</div>
                <div class="label">Final Score</div>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Main Milestones Form -->
    <form method="POST" class="milestones-grid">
        <input type="hidden" name="update_progress" value="1">
        
        <?php if ($milestones->num_rows > 0): ?>
            <?php while ($milestone = $milestones->fetch_assoc()): 
                $progress = $progress_data[$milestone['milestone_id']] ?? null;
                $completion = $progress['completion_percentage'] ?? 0;
                $notes = $progress['notes'] ?? '';
                $checked = ($completion >= 100) ? 'checked' : '';
            ?>
            <div class="milestone-card">
                <div class="milestone-header">
                    <span class="milestone-order"><?php echo $milestone['milestone_order']; ?></span>
                    <span class="milestone-title"><?php echo htmlspecialchars($milestone['milestone_title']); ?></span>
                    <?php if ($milestone['is_required']): ?>
                        <span class="milestone-required">Required</span>
                    <?php endif; ?>
                </div>

                <div class="milestone-progress">
                    <div class="progress-input-group">
                        <input type="checkbox" name="milestone[<?php echo $milestone['milestone_id']; ?>][completed]" 
                               id="ms_<?php echo $milestone['milestone_id']; ?>" value="1" <?php echo $checked; ?> 
                               onchange="this.form['milestone[<?php echo $milestone['milestone_id']; ?>][percentage]'].disabled = this.checked;">
                        <label for="ms_<?php echo $milestone['milestone_id']; ?>">Mark as done</label>
                    </div>
                    <span style="color: var(--gray-400);">or</span>
                    <div class="progress-input-group">
                        <input type="number" name="milestone[<?php echo $milestone['milestone_id']; ?>][percentage]" 
                               value="<?php echo $completion; ?>" min="0" max="100" step="1" 
                               <?php echo $checked ? 'disabled' : ''; ?>>
                        <span>%</span>
                    </div>
                </div>

                <div class="milestone-notes">
                    
                    <input type="text" name="milestone[<?php echo $milestone['milestone_id']; ?>][notes]" 
                           placeholder=" notes " value="<?php echo htmlspecialchars($notes); ?>" 
                           style="border: none; background: transparent; width: 100%; outline: none;">
                </div>
            </div>
            <?php endwhile; ?>

            <div class="action-buttons">
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-save"></i> Save Progress
                </button>
                <a href="my_trainings.php" class="btn btn-outline">
                    <i class="fas fa-arrow-left"></i> Back to My Trainings
                </a>
            </div>
        <?php else: ?>
            <div class="empty-state" style="grid-column: span 12;">
                <i class="fas fa-tasks"></i>
                <h4>No Milestones Defined</h4>
                <p>This training program doesn't have any milestones yet. Please check back later.</p>
                <a href="my_trainings.php" class="btn btn-outline">
                    <i class="fas fa-arrow-left"></i> Back
                </a>
            </div>
        <?php endif; ?>
    </form>

    <!-- Sidebar Info -->
    <div class="progress-sidebar">
        <!-- Training Info Card -->
        <div class="info-card">
            <h3><i class="fas fa-info-circle"></i> Training Details</h3>
            <div class="info-item">
                <span class="info-label">Program Name</span>
                <span class="info-value"><?php echo htmlspecialchars($training['program_name']); ?></span>
            </div>
            <div class="info-item">
                <span class="info-label">Duration</span>
                <span class="info-value"><?php echo date('M d, Y', strtotime($training['start_date'])); ?> - <?php echo date('M d, Y', strtotime($training['end_date'])); ?></span>
            </div>
            <div class="info-item">
                <span class="info-label">Capacity</span>
                <span class="info-value"><?php echo $training['enrolled_count']; ?>/<?php echo $training['capacity']; ?></span>
            </div>
            <?php if (!empty($training['prerequisites'])): ?>
            <div class="info-item">
                <span class="info-label">Prerequisites</span>
                <span class="info-value"><?php echo htmlspecialchars($training['prerequisites']); ?></span>
            </div>
            <?php endif; ?>
        </div>

        <!-- Certificate Card (if earned) -->
        <?php if ($certificate): ?>
        <div class="info-card">
            <h3><i class="fas fa-certificate"></i> Certificate Earned</h3>
            <div class="certificate-badge">
                <i class="fas fa-certificate"></i>
                <h4><?php echo htmlspecialchars($certificate['certificate_name']); ?></h4>
                <p><?php echo htmlspecialchars($certificate['issuing_organization']); ?></p>
                <small>Issued: <?php echo date('M d, Y', strtotime($certificate['issue_date'])); ?></small>
                <?php if ($certificate['expiry_date']): ?>
                    <br><small>Expires: <?php echo date('M d, Y', strtotime($certificate['expiry_date'])); ?></small>
                <?php endif; ?>
                <div style="margin-top: 0.5rem;">
                    <span class="badge"><?php echo $certificate['verification_code']; ?></span>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Final Evaluation Card (if exists) -->
        <?php if ($evaluation && ($evaluation['final_score'] || $evaluation['final_rating'])): ?>
        <div class="info-card">
            <h3><i class="fas fa-star"></i> Final Evaluation</h3>
            <?php if ($evaluation['final_score']): ?>
            <div class="info-item">
                <span class="info-label">Score</span>
                <span class="info-value"><?php echo $evaluation['final_score']; ?>%</span>
            </div>
            <?php endif; ?>
            <?php if ($evaluation['final_rating']): ?>
            <div class="info-item">
                <span class="info-label">Rating</span>
                <span class="info-value">
                    <?php for ($i=1; $i<=5; $i++): ?>
                        <i class="fas fa-star" style="color: <?php echo $i <= $evaluation['final_rating'] ? '#FFD700' : '#ccc'; ?>"></i>
                    <?php endfor; ?>
                </span>
            </div>
            <?php endif; ?>
            <?php if ($evaluation['final_status']): ?>
            <div class="info-item">
                <span class="info-label">Status</span>
                <span class="info-value"><?php echo ucfirst($evaluation['final_status']); ?></span>
            </div>
            <?php endif; ?>
            <?php if ($evaluation['final_notes']): ?>
            <div class="info-item">
                <span class="info-label">Notes</span>
                <span class="info-value"><?php echo htmlspecialchars($evaluation['final_notes']); ?></span>
            </div>
            <?php endif; ?>
            <?php if ($evaluation['evaluated_date']): ?>
            <div class="info-item">
                <span class="info-label">Evaluated on</span>
                <span class="info-value"><?php echo date('M d, Y', strtotime($evaluation['evaluated_date'])); ?></span>
            </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- Toast Notifications -->
<?php if ($success_message): ?>
<script>
    showToast('<?php echo $success_message; ?>', 'success');
</script>
<?php elseif ($error_message): ?>
<script>
    showToast('<?php echo $error_message; ?>', 'error');
</script>
<?php endif; ?>

<script>
// Toast function (same as in my_trainings)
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

// Disable percentage input when checkbox checked
checkbox.addEventListener('change', function() {
    const percentInput = this.form['milestone[' + this.name.match(/\d+/)[0] + '][percentage]'];
    
    if (this.checked) {
        percentInput.value = 100;
        percentInput.disabled = true;
    } else {
        percentInput.disabled = false;
        percentInput.value = 0; // 🔥 هذا أهم سطر
    }
});

// Auto-dismiss any alerts after 4 seconds (if any)
setTimeout(() => {
    document.querySelectorAll('.alert-modern').forEach(el => {
        if (el) el.style.display = 'none';
    });
}, 4000);
</script>

<?php
$conn->close();
ob_end_flush();
?>