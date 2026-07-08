<?php
// Include the frame which handles session and database connection
require_once 'frame.php';



// ====================== FUNCTIONS FOR DEPARTMENTS ======================

// Function to get all departments with employee count
function getDepartmentsWithStats($conn) {
    $sql = "SELECT d.*, 
            COUNT(e.employee_id) as employee_count,
            GROUP_CONCAT(CONCAT(e.first_name, ' ', e.last_name) SEPARATOR '||') as employee_names,
            GROUP_CONCAT(e.position SEPARATOR '||') as employee_positions,
            (SELECT COUNT(*) FROM TRAINING_PROGRAM tp 
             WHERE tp.created_by IN (SELECT employee_id FROM EMPLOYEE WHERE department_id = d.department_id)) as department_trainings
            FROM DEPARTMENT d
            LEFT JOIN EMPLOYEE e ON d.department_id = e.department_id
            GROUP BY d.department_id
            ORDER BY d.department_name";
    return $conn->query($sql);
}

// Function to get single department details
function getDepartmentById($conn, $dept_id) {
    $sql = "SELECT d.*, 
            COUNT(e.employee_id) as employee_count
            FROM DEPARTMENT d
            LEFT JOIN EMPLOYEE e ON d.department_id = e.department_id
            WHERE d.department_id = ?
            GROUP BY d.department_id";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $dept_id);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc();
}

// Function to get employees by department
function getEmployeesByDepartment($conn, $dept_id) {
    $sql = "SELECT e.*, 
            (SELECT COUNT(*) FROM PROGRESS_TRACKING pt WHERE pt.employee_id = e.employee_id) as trainings_count,
            (SELECT COUNT(*) FROM CERTIFICATE c WHERE c.employee_id = e.employee_id) as certificates_count
            FROM EMPLOYEE e
            WHERE e.department_id = ?
            ORDER BY e.first_name, e.last_name";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $dept_id);
    $stmt->execute();
    return $stmt->get_result();
}

// Function to get department performance stats
function getDepartmentPerformance($conn, $dept_id) {
    $sql = "SELECT 
            AVG(pt.completion_percentage) as avg_completion,
            AVG(pt.score) as avg_score,
            COUNT(CASE WHEN pt.performance_status = 'excellent' THEN 1 END) as excellent_count,
            COUNT(CASE WHEN pt.performance_status = 'good' THEN 1 END) as good_count,
            COUNT(CASE WHEN pt.performance_status = 'average' THEN 1 END) as average_count,
            COUNT(CASE WHEN pt.performance_status = 'needs_improvement' THEN 1 END) as needs_improvement_count,
            COUNT(CASE WHEN pt.performance_status = 'poor' THEN 1 END) as poor_count
            FROM PROGRESS_TRACKING pt
            JOIN EMPLOYEE e ON pt.employee_id = e.employee_id
            WHERE e.department_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $dept_id);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc();
}

// Function to get department training stats
function getDepartmentTrainingStats($conn, $dept_id) {
    $sql = "SELECT 
            COUNT(DISTINCT e.employee_id) as trained_employees,
            COUNT(DISTINCT pt.training_id) as completed_trainings,
            SUM(pt.completion_percentage) / COUNT(pt.progress_id) as avg_progress
            FROM EMPLOYEE e
            LEFT JOIN PROGRESS_TRACKING pt ON e.employee_id = pt.employee_id
            WHERE e.department_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $dept_id);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc();
}

// Handle form submissions
$success_message = '';
$error_message = '';

// Add Department
if (isset($_POST['add_department'])) {
    $department_name = trim($_POST['department_name']);
    $description = trim($_POST['description']);
    
    // Check if department name already exists
    $check_sql = "SELECT department_id FROM DEPARTMENT WHERE department_name = ?";
    $check_stmt = $conn->prepare($check_sql);
    $check_stmt->bind_param("s", $department_name);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();
    
    if ($check_result->num_rows > 0) {
        $error_message = "Department name already exists!";
    } else {
        $insert_sql = "INSERT INTO DEPARTMENT (department_name, description) VALUES (?, ?)";
        $insert_stmt = $conn->prepare($insert_sql);
        $insert_stmt->bind_param("ss", $department_name, $description);

        // Create validation for admins
        
        if ($insert_stmt->execute()) {
            $success_message = "Department added successfully!";

        } else {
            $error_message = "Error adding department: " . $conn->error;
        }
    }
}

// Edit Department
if (isset($_POST['edit_department'])) {
    $department_id = $_POST['department_id'];
    $department_name = trim($_POST['department_name']);
    $description = trim($_POST['description']);
    
    // Check if department name already exists (excluding current)
    $check_sql = "SELECT department_id FROM DEPARTMENT WHERE department_name = ? AND department_id != ?";
    $check_stmt = $conn->prepare($check_sql);
    $check_stmt->bind_param("si", $department_name, $department_id);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();
    
    if ($check_result->num_rows > 0) {
        $error_message = "Department name already exists!";
    } else {
        $update_sql = "UPDATE DEPARTMENT SET department_name = ?, description = ? WHERE department_id = ?";
        $update_stmt = $conn->prepare($update_sql);
        $update_stmt->bind_param("ssi", $department_name, $description, $department_id);
        
        if ($update_stmt->execute()) {
            $success_message = "Department updated successfully!";
        } else {
            $error_message = "Error updating department: " . $conn->error;
        }
    }
}

// Delete Department
if (isset($_POST['delete_department'])) {
    $department_id = $_POST['department_id'];
    
    // Check if department has employees
    $check_emp_sql = "SELECT COUNT(*) as count FROM EMPLOYEE WHERE department_id = ?";
    $check_emp_stmt = $conn->prepare($check_emp_sql);
    $check_emp_stmt->bind_param("i", $department_id);
    $check_emp_stmt->execute();
    $emp_count = $check_emp_stmt->get_result()->fetch_assoc()['count'];
    
    if ($emp_count > 0) {
        $error_message = "Cannot delete department with existing employees. Please reassign or delete employees first.";
    } else {
        $delete_sql = "DELETE FROM DEPARTMENT WHERE department_id = ?";
        $delete_stmt = $conn->prepare($delete_sql);
        $delete_stmt->bind_param("i", $department_id);
        
        if ($delete_stmt->execute()) {
            $success_message = "Department deleted successfully!";
        } else {
            $error_message = "Error deleting department: " . $conn->error;
        }
    }
}

// Get view parameter (list or details)
$view = isset($_GET['view']) ? $_GET['view'] : 'list';
$department_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

// Get departments data
$departments = getDepartmentsWithStats($conn);

// Get department details if in view mode
$department_details = null;
$department_employees = null;
$department_performance = null;
$department_training_stats = null;

if ($view == 'details' && $department_id > 0) {
    $department_details = getDepartmentById($conn, $department_id);
    if ($department_details) {
        $department_employees = getEmployeesByDepartment($conn, $department_id);
        $department_performance = getDepartmentPerformance($conn, $department_id);
        $department_training_stats = getDepartmentTrainingStats($conn, $department_id);
    } else {
        $view = 'list';
        $error_message = "Department not found!";
    }
}

// Get statistics for cards
$total_departments = $departments ? $departments->num_rows : 0;
$total_employees_all = 0;
$total_trainings_all = 0;

if ($departments) {
    $departments->data_seek(0);
    while ($dept = $departments->fetch_assoc()) {
        $total_employees_all += $dept['employee_count'];
        $total_trainings_all += $dept['department_trainings'];
    }
    $departments->data_seek(0);
}

// Mark that this is departments page
$is_departments = true;
?>

<!-- ========== DEPARTMENTS HEADER ========== -->
<div class="dashboard-header">
    <div class="greeting">
        <h1>
            <?php if ($view == 'details' && $department_details): ?>
                <i class="fas fa-arrow-left" style="cursor: pointer; font-size: 2rem; margin-right: 15px;" onclick="window.location.href='department.php'"></i>
                Department: <?php echo htmlspecialchars($department_details['department_name']); ?>
            <?php else: ?>
                Departments Management
            <?php endif; ?>
            👋
        </h1>
        <p>
            <i class="fas fa-building" style="color: var(--accent);"></i> 
            <?php echo $view == 'details' ? 'Department overview & employee list' : 'Manage organizational structure and teams'; ?>
        </p>
    </div>
    <div class="date-badge">
        <i class="fas fa-sitemap" style="color: var(--accent);"></i> 
        <?php echo $total_departments; ?> Departments · <?php echo $total_employees_all; ?> Employees
    </div>
</div>

<?php if (!empty($success_message)): ?>
    <div class="alert-modern alert-success">
        <i class="fas fa-check-circle"></i>
        <?php echo $success_message; ?>
    </div>
<?php endif; ?>

<?php if (!empty($error_message)): ?>
    <div class="alert-modern alert-danger">
        <i class="fas fa-exclamation-circle"></i>
        <?php echo $error_message; ?>
    </div>
<?php endif; ?>



<!-- ========== STATS CARDS (only in list view) ========== -->
<?php if ($view == 'list'): ?>
<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-info">
            <h4>Total Departments</h4>
            <div class="stat-number"><?php echo $total_departments; ?></div>
            <span class="stat-unit">organizational units</span>
        </div>
        <div class="stat-icon"><i class="fas fa-building"></i></div>
    </div>
    <div class="stat-card">
        <div class="stat-info">
            <h4>Total Employees</h4>
            <div class="stat-number"><?php echo $total_employees_all; ?></div>
            <span class="stat-unit">across all depts</span>
        </div>
        <div class="stat-icon"><i class="fas fa-users"></i></div>
    </div>
    <div class="stat-card">
        <div class="stat-info">
            <h4>Department Trainings</h4>
            <div class="stat-number"><?php echo $total_trainings_all; ?></div>
            <span class="stat-unit">total programs</span>
        </div>
        <div class="stat-icon"><i class="fas fa-graduation-cap"></i></div>
    </div>
    <div class="stat-card">
        <div class="stat-info">
            <h4>Avg Employees/Dept</h4>
            <div class="stat-number">
                <?php echo $total_departments > 0 ? round($total_employees_all / $total_departments, 1) : 0; ?>
            </div>
            <span class="stat-unit">department size</span>
        </div>
        <div class="stat-icon"><i class="fas fa-chart-line"></i></div>
    </div>
</div>
<?php endif; ?>

<!-- ========== QUICK ACTIONS ========== -->
<div style="display: flex; gap: 1.2rem; margin: 2rem 0 2.5rem;">
    <?php if ($view == 'list'): ?>
        <button class="btn btn-primary" onclick="openQuickActionModal('addDepartment')">
            <i class="fas fa-plus-circle"></i> Add Department
        </button>
        <button class="btn btn-outline" onclick="window.location.href='employees.php'">
            <i class="fas fa-user-plus"></i> Manage Employees
        </button>

    <?php else: ?>
        <button class="btn btn-primary" onclick="openQuickActionModal('editDepartment')">
            <i class="fas fa-edit"></i> Edit Department
        </button>
        <button class="btn btn-outline" onclick="window.location.href='employees.php?department=<?php echo $department_id; ?>'">
            <i class="fas fa-users"></i> View All Employees
        </button>
        <button class="btn btn-outline" onclick="window.location.href='training.php?department=<?php echo $department_id; ?>'">
            <i class="fas fa-graduation-cap"></i> Department Trainings
        </button>
        <button class="btn btn-danger" onclick="openQuickActionModal('deleteDepartment')">
            <i class="fas fa-trash-alt"></i> Delete
        </button>
    <?php endif; ?>
</div>

<!-- ========== DEPARTMENTS LIST VIEW ========== -->
<?php if ($view == 'list'): ?>
    <div class="data-section">
        <div class="section-title">
            <h2><i class="fas fa-building" style="color: var(--accent);"></i> All Departments</h2>
            <div style="display: flex; gap: 1rem;">
                <input type="text" id="searchDepartment" class="form-control" placeholder="Search departments..." style="width: 250px; padding: 0.6rem 1.2rem;">
            </div>
        </div>
        
        <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(350px, 1fr)); gap: 1.8rem; margin-top: 1.5rem;">
            <?php if ($departments && $departments->num_rows > 0): ?>
                <?php while($dept = $departments->fetch_assoc()): 
                    // Parse employee names and positions
                    $employee_names = $dept['employee_names'] ? explode('||', $dept['employee_names']) : [];
                    $employee_positions = $dept['employee_positions'] ? explode('||', $dept['employee_positions']) : [];
                    $employee_list = array_map(function($name, $pos) {
                        return $name . ($pos ? ' - ' . $pos : '');
                    }, $employee_names, $employee_positions);
                ?>
                    <div class="department-card" onclick="window.location.href='department.php?view=details&id=<?php echo $dept['department_id']; ?>'" style="cursor: pointer;">
                        <div class="department-header">
                            <div class="department-icon">
                                <i class="fas fa-sitemap"></i>
                            </div>
                            <div class="department-actions" onclick="event.stopPropagation();">
                                <button class="icon-btn" onclick="openEditDepartmentModal(<?php echo htmlspecialchars(json_encode($dept)); ?>)">
                                    <i class="fas fa-edit"></i>
                                </button>
                                <button class="icon-btn text-danger" onclick="openDeleteDepartmentModal(<?php echo $dept['department_id']; ?>, '<?php echo htmlspecialchars($dept['department_name']); ?>')">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </div>
                        </div>
                        
                        <h3 class="department-name"><?php echo htmlspecialchars($dept['department_name']); ?></h3>
                        
                        <?php if (!empty($dept['description'])): ?>
                            <p class="department-description"><?php echo htmlspecialchars(substr($dept['description'], 0, 100)) . (strlen($dept['description']) > 100 ? '...' : ''); ?></p>
                        <?php endif; ?>
                        
                        <div class="department-stats">
                            <div class="stat-item">
                                <span class="stat-label">Employees</span>
                                <span class="stat-value"><?php echo $dept['employee_count']; ?></span>
                            </div>
                            <div class="stat-item">
                                <span class="stat-label">Trainings</span>
                                <span class="stat-value"><?php echo $dept['department_trainings']; ?></span>
                            </div>
                            <div class="stat-item">
                                <span class="stat-label">Created</span>
                                <span class="stat-value"><?php echo date('M Y', strtotime($dept['created_date'])); ?></span>
                            </div>
                        </div>
                        
                        <?php if (!empty($employee_list)): ?>
                            <div class="department-employees">
                                <div style="font-weight: 600; font-size: 0.8rem; color: var(--gray-500); margin-bottom: 8px;">
                                    <i class="fas fa-users" style="margin-right: 6px;"></i> Team Members:
                                </div>
                                <div class="employee-avatars">
                                    <?php 
                                    $display_count = min(5, count($employee_list));
                                    for ($i = 0; $i < $display_count; $i++): 
                                        $name_parts = explode(' ', $employee_names[$i] ?? '');
                                        $initial = strtoupper(substr($name_parts[0] ?? '', 0, 1) . substr($name_parts[1] ?? '', 0, 1));
                                    ?>
                                        <div class="avatar-small" title="<?php echo htmlspecialchars($employee_list[$i]); ?>">
                                            <?php echo $initial ?: '?'; ?>
                                        </div>
                                    <?php endfor; ?>
                                    <?php if (count($employee_list) > 5): ?>
                                        <div class="avatar-small more">+<?php echo count($employee_list) - 5; ?></div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endif; ?>
                        
                        <div class="department-footer">
                            <span class="badge badge-info">
                                <i class="fas fa-calendar"></i> Created <?php echo date('M d, Y', strtotime($dept['created_date'])); ?>
                            </span>
                        </div>
                    </div>
                <?php endwhile; ?>
            <?php else: ?>
                <div style="grid-column: 1/-1; text-align: center; padding: 4rem; background: var(--gray-50); border-radius: 48px;">
                    <i class="fas fa-building" style="font-size: 4rem; color: var(--gray-400); margin-bottom: 1rem;"></i>
                    <h3 style="color: var(--gray-600);">No Departments Found</h3>
                    <p style="color: var(--gray-500); margin: 1rem 0;">Get started by adding your first department</p>
                    <button class="btn btn-primary" onclick="openQuickActionModal('addDepartment')">
                        <i class="fas fa-plus-circle"></i> Add Department
                    </button>
                </div>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<!-- ========== DEPARTMENT DETAILS VIEW ========== -->
<?php if ($view == 'details' && $department_details): ?>
    <!-- Department Overview Cards -->
    <div class="stats-grid" style="margin-bottom: 2rem;">
        <div class="stat-card">
            <div class="stat-info">
                <h4>Total Employees</h4>
                <div class="stat-number"><?php echo $department_details['employee_count']; ?></div>
                <span class="stat-unit">team members</span>
            </div>
            <div class="stat-icon"><i class="fas fa-users"></i></div>
        </div>
        <div class="stat-card">
            <div class="stat-info">
                <h4>Completed Trainings</h4>
                <div class="stat-number"><?php echo $department_training_stats['completed_trainings'] ?? 0; ?></div>
                <span class="stat-unit">total programs</span>
            </div>
            <div class="stat-icon"><i class="fas fa-graduation-cap"></i></div>
        </div>
        <div class="stat-card">
            <div class="stat-info">
                <h4>Avg Completion</h4>
                <div class="stat-number"><?php echo round($department_performance['avg_completion'] ?? 0, 1); ?>%</div>
                <span class="stat-unit">training progress</span>
            </div>
            <div class="stat-icon"><i class="fas fa-chart-line"></i></div>
        </div>
        <div class="stat-card">
            <div class="stat-info">
                <h4>Avg Score</h4>
                <div class="stat-number"><?php echo round($department_performance['avg_score'] ?? 0, 1); ?>%</div>
                <span class="stat-unit">performance</span>
            </div>
            <div class="stat-icon"><i class="fas fa-star"></i></div>
        </div>
    </div>

    <!-- Department Info & Performance Charts -->
    <div class="charts-row">
        <div class="chart-panel">
            <div class="chart-header">
                <h3><i class="fas fa-info-circle" style="color: var(--accent);"></i> Department Information</h3>
                <span class="badge badge-info">details</span>
            </div>
            <div style="padding: 1rem;">
                <p style="color: var(--gray-700); line-height: 1.8; font-size: 1rem;">
                    <strong>Description:</strong><br>
                    <?php echo $department_details['description'] ? htmlspecialchars($department_details['description']) : 'No description provided.'; ?>
                </p>
                <p style="margin-top: 1.5rem; color: var(--gray-600);">
                    <i class="fas fa-calendar-alt" style="margin-right: 8px;"></i> 
                    Created on: <?php echo date('F j, Y', strtotime($department_details['created_date'])); ?>
                </p>
            </div>
        </div>
        
        <div class="chart-panel">
            <div class="chart-header">
                <h3><i class="fas fa-chart-pie" style="color: var(--purple);"></i> Performance Distribution</h3>
                <span class="badge badge-purple">ratings</span>
            </div>
            <div class="chart-container">
                <canvas id="deptPerformanceChart"></canvas>
            </div>
        </div>
    </div>

    <!-- Employees List -->
    <div class="data-section">
        <div class="section-title">
            <h2><i class="fas fa-users" style="color: var(--accent);"></i> Department Employees</h2>
            <div style="display: flex; gap: 1rem;">
                <input type="text" id="searchEmployee" class="form-control" placeholder="Search employees..." style="width: 250px; padding: 0.6rem 1.2rem;">
                <a href="employees.php?add=1&department=<?php echo $department_id; ?>" class="btn btn-primary">
                    <i class="fas fa-user-plus"></i> Add Employee
                </a>
            </div>
        </div>
        
        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>Employee</th>
                        <th>Position</th>
                        <th>Email</th>
                        <th>Phone</th>
                        <th>Trainings</th>
                        <th>Certificates</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($department_employees && $department_employees->num_rows > 0): ?>
                        <?php while($emp = $department_employees->fetch_assoc()): ?>
                            <tr>
                                <td>
                                    <div style="display: flex; align-items: center; gap: 10px;">
                                        <div class="avatar-small" style="background: var(--accent-gradient);">
                                            <?php echo strtoupper(substr($emp['first_name'], 0, 1) . substr($emp['last_name'], 0, 1)); ?>
                                        </div>
                                        <span style="font-weight: 600;"><?php echo htmlspecialchars($emp['first_name'] . ' ' . $emp['last_name']); ?></span>
                                    </div>
                                </td>
                                <td><?php echo htmlspecialchars($emp['position']); ?></td>
                                <td><?php echo htmlspecialchars($emp['email']); ?></td>
                                <td><?php echo htmlspecialchars($emp['phone'] ?: '-'); ?></td>
                                <td>
                                    <span class="badge badge-info"><?php echo $emp['trainings_count']; ?></span>
                                </td>
                                <td>
                                    <span class="badge badge-success"><?php echo $emp['certificates_count']; ?></span>
                                </td>
                                <td>
                                    <span class="badge badge-<?php echo $emp['role'] == 'admin' ? 'purple' : 'info'; ?>">
                                        <?php echo ucfirst($emp['role']); ?>
                                    </span>
                                </td>
                                <td>
                                    <div style="display: flex; gap: 6px;">
                                        <a href="employees.php?view=details&id=<?php echo $emp['employee_id']; ?>" class="btn btn-outline" style="padding: 0.4rem 1rem;">
                                            <i class="fas fa-eye"></i>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="8" style="text-align: center; color: var(--gray-500); padding: 3rem;">
                                <i class="fas fa-users" style="font-size: 2rem; margin-bottom: 1rem; display: block; color: var(--gray-400);"></i>
                                No employees in this department
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Department Training Progress -->
    <div class="data-section">
        <div class="section-title">
            <h2><i class="fas fa-graduation-cap" style="color: var(--warning);"></i> Training Progress</h2>
            <a href="training.php?department=<?php echo $department_id; ?>" class="btn btn-outline">View All Trainings</a>
        </div>
        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>Employee</th>
                        <th>Training Program</th>
                        <th>Progress</th>
                        <th>Score</th>
                        <th>Status</th>
                        <th>Last Updated</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $progress_sql = "SELECT 
                        CONCAT(e.first_name, ' ', e.last_name) as employee_name,
                        tp.program_name,
                        pt.completion_percentage,
                        pt.score,
                        pt.performance_status,
                        pt.last_updated
                        FROM PROGRESS_TRACKING pt
                        JOIN EMPLOYEE e ON pt.employee_id = e.employee_id
                        JOIN TRAINING_PROGRAM tp ON pt.training_id = tp.training_id
                        WHERE e.department_id = ?
                        ORDER BY pt.last_updated DESC LIMIT 10";
                    $progress_stmt = $conn->prepare($progress_sql);
                    $progress_stmt->bind_param("i", $department_id);
                    $progress_stmt->execute();
                    $progress_result = $progress_stmt->get_result();
                    
                    if ($progress_result && $progress_result->num_rows > 0):
                        while($progress = $progress_result->fetch_assoc()):
                    ?>
                    <tr>
                        <td><span style="font-weight: 600;"><?php echo htmlspecialchars($progress['employee_name']); ?></span></td>
                        <td><?php echo htmlspecialchars($progress['program_name']); ?></td>
                        <td>
                            <div style="display: flex; align-items: center; gap: 10px;">
                                <div style="flex: 1; height: 8px; background: var(--gray-200); border-radius: 10px; overflow: hidden;">
                                    <div style="width: <?php echo $progress['completion_percentage']; ?>%; height: 100%; background: var(--accent-gradient);"></div>
                                </div>
                                <span style="font-size: 0.85rem; font-weight: 600;"><?php echo $progress['completion_percentage']; ?>%</span>
                            </div>
                        </td>
                        <td><?php echo $progress['score'] ? $progress['score'] . '%' : '-'; ?></td>
                        <td>
                            <span class="badge badge-<?php 
                                echo $progress['performance_status'] == 'excellent' ? 'success' : 
                                    ($progress['performance_status'] == 'good' ? 'info' : 
                                    ($progress['performance_status'] == 'average' ? 'warning' : 'danger')); 
                            ?>">
                                <?php echo ucfirst(str_replace('_', ' ', $progress['performance_status'])); ?>
                            </span>
                        </td>
                        <td><?php echo date('M d, Y', strtotime($progress['last_updated'])); ?></td>
                    </tr>
                    <?php 
                        endwhile;
                    else:
                    ?>
                    <tr>
                        <td colspan="6" style="text-align: center; color: var(--gray-500);">No training progress data available</td>
                    </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    
<?php endif; ?>

<!-- ========== MODALS ========== -->

<!-- Add Department Modal -->
<div class="modal" id="addDepartmentModal">
    <div class="modal-card">
        <div class="modal-header" style="background: linear-gradient(145deg, #0f2b3c, #1e4a6b);">
            <h3><i class="fas fa-plus-circle"></i> Add New Department</h3>
            <button class="close-modal" onclick="closeModal('addDepartmentModal')">&times;</button>
        </div>
        <form method="POST" action="">
            <div class="modal-body">
                <div class="form-group">
                    <label style="font-weight: 600; font-size: 0.85rem;">Department Name <span style="color: var(--danger);">*</span></label>
                    <input type="text" name="department_name" class="form-control" required 
                           placeholder="e.g., Human Resources, IT, Finance">
                </div>
                <div class="form-group">
                    <label style="font-weight: 600; font-size: 0.85rem;">Description</label>
                    <textarea name="description" class="form-control" rows="4" 
                              placeholder="Describe the department's purpose and responsibilities..."></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('addDepartmentModal')">Cancel</button>
                <button type="submit" name="add_department" class="btn btn-primary">Create Department</button>
            </div>
        </form>
    </div>
</div>

<!-- Edit Department Modal -->
<div class="modal" id="editDepartmentModal">
    <div class="modal-card">
        <div class="modal-header" style="background: linear-gradient(145deg, #2c7da0, #1e5f8e);">
            <h3><i class="fas fa-edit"></i> Edit Department</h3>
            <button class="close-modal" onclick="closeModal('editDepartmentModal')">&times;</button>
        </div>
        <form method="POST" action="">
            <input type="hidden" name="department_id" id="edit_department_id">
            <div class="modal-body">
                <div class="form-group">
                    <label style="font-weight: 600; font-size: 0.85rem;">Department Name <span style="color: var(--danger);">*</span></label>
                    <input type="text" name="department_name" id="edit_department_name" class="form-control" required>
                </div>
                <div class="form-group">
                    <label style="font-weight: 600; font-size: 0.85rem;">Description</label>
                    <textarea name="description" id="edit_department_description" class="form-control" rows="4"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('editDepartmentModal')">Cancel</button>
                <button type="submit" name="edit_department" class="btn btn-primary">Update Department</button>
            </div>
        </form>
    </div>
</div>

<!-- Delete Department Modal -->
<div class="modal" id="deleteDepartmentModal">
    <div class="modal-card" style="max-width: 450px;">
        <div class="modal-header" style="background: linear-gradient(145deg, #c2413c, #a13e3e);">
            <h3><i class="fas fa-exclamation-triangle"></i> Delete Department</h3>
            <button class="close-modal" onclick="closeModal('deleteDepartmentModal')">&times;</button>
        </div>
        <form method="POST" action="">
            <input type="hidden" name="department_id" id="delete_department_id">
            <div class="modal-body" style="text-align: center;">
                <i class="fas fa-building" style="font-size: 4rem; color: var(--danger); margin-bottom: 1rem;"></i>
                <p style="font-size: 1.1rem; margin-bottom: 1rem;">Are you sure you want to delete</p>
                <p style="font-weight: 700; font-size: 1.3rem; color: var(--danger);" id="delete_department_name"></p>
                <p style="color: var(--gray-600); margin-top: 1rem;">
            </div>
            <div class="modal-footer" style="justify-content: center;">
                <button type="button" class="btn btn-outline" onclick="closeModal('deleteDepartmentModal')">Cancel</button>
                <button type="submit" name="delete_department" class="btn btn-danger">Delete Department</button>
            </div>
        </form>
    </div>
</div>



<style>
/* Department Cards */
.department-card {
    background: white;
    border-radius: 32px;
    padding: 1.8rem;
    box-shadow: var(--shadow);
    border: 1px solid var(--gray-200);
    transition: var(--transition);
    position: relative;
    overflow: hidden;
}

.department-card:hover {
    transform: translateY(-6px);
    box-shadow: var(--shadow-xl);
    border-color: white;
}

.department-card::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 6px;
    background: var(--accent-gradient);
}

.department-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 1.2rem;
}

.department-icon {
    width: 60px;
    height: 60px;
    background: var(--accent-soft);
    border-radius: 20px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: var(--accent);
    font-size: 1.8rem;
}

.department-actions {
    display: flex;
    gap: 8px;
}

.icon-btn {
    width: 40px;
    height: 40px;
    border-radius: 12px;
    border: 1px solid var(--gray-200);
    background: white;
    color: var(--gray-600);
    cursor: pointer;
    transition: var(--transition);
    display: flex;
    align-items: center;
    justify-content: center;
}

.icon-btn:hover {
    background: var(--accent);
    color: white;
    border-color: var(--accent);
    transform: scale(1.1);
}

.icon-btn.text-danger:hover {
    background: var(--danger);
    color: white;
    border-color: var(--danger);
}

.department-name {
    font-size: 1.5rem;
    font-weight: 700;
    color: var(--gray-800);
    margin-bottom: 0.8rem;
}

.department-description {
    color: var(--gray-600);
    font-size: 0.9rem;
    line-height: 1.6;
    margin-bottom: 1.5rem;
}

.department-stats {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 1rem;
    background: var(--gray-50);
    padding: 1.2rem;
    border-radius: 24px;
    margin-bottom: 1.5rem;
}

.stat-item {
    text-align: center;
}

.stat-label {
    display: block;
    font-size: 0.7rem;
    color: var(--gray-500);
    text-transform: uppercase;
    letter-spacing: 0.5px;
    margin-bottom: 4px;
}

.stat-value {
    font-size: 1.2rem;
    font-weight: 700;
    color: var(--gray-800);
}

.department-employees {
    margin-bottom: 1.5rem;
}

.employee-avatars {
    display: flex;
    gap: 6px;
    flex-wrap: wrap;
}

.avatar-small {
    width: 36px;
    height: 36px;
    background: var(--primary-soft);
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: var(--primary);
    font-weight: 700;
    font-size: 0.8rem;
    border: 2px solid white;
    box-shadow: 0 2px 8px rgba(0,0,0,0.1);
}

.avatar-small.more {
    background: var(--gray-200);
    color: var(--gray-600);
}

.department-footer {
    display: flex;
    justify-content: flex-end;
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

@keyframes modalSlideIn {
    from { opacity: 0; transform: translateY(-30px); }
    to { opacity: 1; transform: translateY(0); }
}

.modal-header {
    padding: 1.8rem 2rem;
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

/* Chart Container */
.chart-container {
    position: relative;
    width: 100%;
    height: 260px !important;
    max-height: 260px;
}

canvas {
    max-height: 260px !important;
    width: 100% !important;
}

/* Responsive */
@media (max-width: 768px) {
    .stats-grid {
        grid-template-columns: repeat(2, 1fr);
    }
    
    .charts-row {
        grid-template-columns: 1fr;
    }
    
    .dashboard-header {
        flex-direction: column;
        align-items: flex-start;
        gap: 1rem;
    }
}


/* ========== GLOBAL STYLES ========== */
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

:root {
    --primary: #0f2b3c;
    --primary-light: #1e4a6b;
    --primary-soft: #eef7fc;
    --accent: #00b4b3;
    --accent-gradient: linear-gradient(145deg, #00b4b3, #006a6a);
    --accent-soft: #cbf0f0;
    --secondary: #5f6c80;
    --success: #1f8b4c;
    --success-light: #e3f1e6;
    --warning: #e68a2e;
    --warning-light: #fff1dd;
    --danger: #c2413c;
    --danger-light: #ffe8e8;
    --info: #2c7da0;
    --info-light: #e1edfc;
    --purple: #7b4b9a;
    --purple-light: #f1e4fc;
    --gray-50: #fafcff;
    --gray-100: #f4f7fb;
    --gray-200: #e9ecf0;
    --gray-300: #dde1e6;
    --gray-400: #b0b7c2;
    --gray-500: #8a93a0;
    --gray-600: #6b7280;
    --gray-700: #4b5563;
    --gray-800: #1f2a41;
    --gray-900: #0b1a2a;
    --shadow-sm: 0 2px 8px rgba(0,0,0,0.02);
    --shadow: 0 8px 20px rgba(0,0,0,0.03);
    --shadow-lg: 0 20px 35px -8px rgba(0,180,179,0.1), 0 10px 15px -6px rgba(0,0,0,0.02);
    --shadow-xl: 0 30px 50px -15px rgba(0,106,106,0.15);
    --radius-md: 16px;
    --radius-lg: 24px;
    --radius-xl: 32px;
    --transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
}

body {
    font-family: 'Inter', sans-serif;
    background-color: #f6fafd;
    color: var(--gray-800);
    line-height: 1.5;
    min-height: 100vh;
}

/* ========== DASHBOARD HEADER ========== */
.dashboard-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 2.5rem;
    flex-wrap: wrap;
    gap: 1rem;
}

.greeting h1 {
    font-size: 2.2rem;
    font-weight: 700;
    color: var(--gray-900);
    letter-spacing: -0.02em;
    margin-bottom: 0.3rem;
    display: flex;
    align-items: center;
    gap: 15px;
}

.greeting h1 i {
    font-size: 2rem;
    color: var(--accent);
    transition: var(--transition);
}

.greeting h1 i:hover {
    transform: translateX(-5px);
}

.greeting p {
    color: var(--gray-600);
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 1rem;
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
    font-size: 0.95rem;
    color: var(--gray-700);
}

.date-badge i {
    color: var(--accent);
    font-size: 1.1rem;
}

/* ========== STATS CARDS ========== */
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
.stat-card:nth-child(4) .stat-icon { background: var(--info-light); color: var(--info); }

/* ========== QUICK ACTIONS ========== */
.quick-actions {
    display: flex;
    gap: 1.2rem;
    margin: 2rem 0 2.5rem;
    flex-wrap: wrap;
}

.btn {
    padding: 0.7rem 1.8rem;
    border-radius: 50px;
    font-weight: 600;
    font-size: 0.95rem;
    border: 1px solid transparent;
    transition: var(--transition);
    display: inline-flex;
    align-items: center;
    gap: 10px;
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

.btn-danger {
    background: white;
    border: 1px solid var(--danger);
    color: var(--danger);
}

.btn-danger:hover {
    background: var(--danger);
    color: white;
    transform: translateY(-2px);
    box-shadow: 0 10px 20px rgba(194,65,60,0.2);
}

/* ========== CHARTS ROW ========== */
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
    margin-bottom: 1.5rem;
    flex-wrap: wrap;
    gap: 1rem;
}

.chart-header h3 {
    font-weight: 700;
    font-size: 1.2rem;
    color: var(--gray-800);
    display: flex;
    align-items: center;
    gap: 10px;
    margin: 0;
}

.chart-container {
    position: relative;
    width: 100%;
    height: 260px;
}

/* ========== BADGES ========== */
.badge {
    padding: 0.4rem 1rem;
    border-radius: 30px;
    font-size: 0.75rem;
    font-weight: 700;
    display: inline-flex;
    align-items: center;
    gap: 5px;
    white-space: nowrap;
}

.badge-success { 
    background: var(--success-light); 
    color: #1f5e3e; 
    border: 1px solid rgba(31,139,76,0.2);
}

.badge-warning { 
    background: var(--warning-light); 
    color: #b45a1c;
    border: 1px solid rgba(230,138,46,0.2);
}

.badge-danger { 
    background: var(--danger-light); 
    color: #a13e3e;
    border: 1px solid rgba(194,65,60,0.2);
}

.badge-info { 
    background: var(--info-light); 
    color: #1e5f8e;
    border: 1px solid rgba(44,125,160,0.2);
}

.badge-purple { 
    background: var(--purple-light); 
    color: var(--purple);
    border: 1px solid rgba(123,75,154,0.2);
}

/* ========== DATA SECTIONS ========== */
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
    flex-wrap: wrap;
    gap: 1rem;
}

.section-title h2 {
    font-size: 1.6rem;
    font-weight: 700;
    color: var(--gray-800);
    display: flex;
    align-items: center;
    gap: 14px;
    margin: 0;
}

.section-title h2 i {
    font-size: 1.8rem;
}

/* ========== TABLES ========== */
.table-responsive {
    overflow-x: auto;
    border-radius: 24px;
    background: var(--gray-50);
    border: 1px solid var(--gray-200);
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 800px;
}

th {
    padding: 1.2rem 1.2rem;
    background: var(--gray-100);
    color: var(--gray-700);
    font-weight: 700;
    font-size: 0.8rem;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    text-align: left;
    border-bottom: 2px solid var(--gray-200);
}

td {
    padding: 1.2rem;
    border-bottom: 1px solid var(--gray-200);
    color: var(--gray-700);
    vertical-align: middle;
}

tr:last-child td {
    border-bottom: none;
}

tr:hover td {
    background-color: var(--accent-soft);
}

/* ========== AVATARS ========== */
.avatar-small {
    width: 40px;
    height: 40px;
    background: var(--accent-gradient);
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-weight: 700;
    font-size: 0.9rem;
    border: 2px solid white;
    box-shadow: 0 4px 8px rgba(0,0,0,0.1);
    flex-shrink: 0;
}

/* ========== DEPARTMENT CARDS ========== */
.departments-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
    gap: 1.8rem;
    margin-top: 1.5rem;
}

.department-card {
    background: white;
    border-radius: 32px;
    padding: 1.8rem;
    box-shadow: var(--shadow);
    border: 1px solid var(--gray-200);
    transition: var(--transition);
    position: relative;
    overflow: hidden;
    cursor: pointer;
    height: fit-content;
}

.department-card:hover {
    transform: translateY(-6px);
    box-shadow: var(--shadow-xl);
    border-color: white;
}

.department-card::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 6px;
    background: var(--accent-gradient);
}

.department-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 1.2rem;
}

.department-icon {
    width: 60px;
    height: 60px;
    background: var(--accent-soft);
    border-radius: 20px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: var(--accent);
    font-size: 1.8rem;
}

.department-actions {
    display: flex;
    gap: 8px;
    z-index: 2;
}

.icon-btn {
    width: 40px;
    height: 40px;
    border-radius: 12px;
    border: 1px solid var(--gray-200);
    background: white;
    color: var(--gray-600);
    cursor: pointer;
    transition: var(--transition);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1rem;
}

.icon-btn:hover {
    background: var(--accent);
    color: white;
    border-color: var(--accent);
    transform: scale(1.1);
}

.icon-btn.text-danger:hover {
    background: var(--danger);
    color: white;
    border-color: var(--danger);
}

.department-name {
    font-size: 1.5rem;
    font-weight: 700;
    color: var(--gray-800);
    margin-bottom: 0.8rem;
}

.department-description {
    color: var(--gray-600);
    font-size: 0.95rem;
    line-height: 1.6;
    margin-bottom: 1.5rem;
}

.department-stats {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 1rem;
    background: var(--gray-50);
    padding: 1.2rem;
    border-radius: 24px;
    margin-bottom: 1.5rem;
}

.stat-item {
    text-align: center;
}

.stat-label {
    display: block;
    font-size: 0.7rem;
    color: var(--gray-500);
    text-transform: uppercase;
    letter-spacing: 0.5px;
    margin-bottom: 4px;
}

.stat-value {
    font-size: 1.3rem;
    font-weight: 700;
    color: var(--gray-800);
}

.department-employees {
    margin-bottom: 1.5rem;
    background: var(--gray-50);
    padding: 1.2rem;
    border-radius: 24px;
}

.employee-avatars {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
    margin-top: 8px;
}

.employee-avatars .avatar-small {
    width: 36px;
    height: 36px;
    font-size: 0.8rem;
    background: var(--primary);
}

.employee-avatars .avatar-small.more {
    background: var(--gray-300);
    color: var(--gray-700);
}

.department-footer {
    display: flex;
    justify-content: flex-end;
    margin-top: 1rem;
    padding-top: 1rem;
    border-top: 1px solid var(--gray-200);
}

/* ========== FORMS ========== */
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
    background: white;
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
    padding-right: 2.5rem;
}

/* ========== MODALS ========== */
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
    margin: 0;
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
    border-top: 1px solid var(--gray-200);
}

/* ========== PROGRESS BAR ========== */
.progress-container {
    display: flex;
    align-items: center;
    gap: 10px;
}

.progress-bar {
    flex: 1;
    height: 8px;
    background: var(--gray-200);
    border-radius: 10px;
    overflow: hidden;
}

.progress-fill {
    height: 100%;
    background: var(--accent-gradient);
    border-radius: 10px;
    transition: width 0.3s ease;
}

.progress-text {
    font-size: 0.85rem;
    font-weight: 600;
    color: var(--gray-700);
    min-width: 45px;
}

/* ========== CHATBOT ========== */
.chatbot-float {
    position: fixed;
    bottom: 2rem;
    right: 2.5rem;
    z-index: 1050;
}

.chatbot-btn {
    width: 70px;
    height: 70px;
    background: var(--accent-gradient);
    border: none;
    border-radius: 50%;
    color: white;
    font-size: 2.2rem;
    box-shadow: 0 15px 30px rgba(0,180,179,0.4);
    cursor: pointer;
    transition: 0.3s;
    display: flex;
    align-items: center;
    justify-content: center;
    border: 2px solid white;
}

.chatbot-btn:hover { 
    transform: scale(1.1) rotate(5deg); 
    box-shadow: 0 20px 40px rgba(0,180,179,0.5);
}

.chat-window {
    position: fixed;
    bottom: 100px;
    right: 2.5rem;
    width: 380px;
    height: 550px;
    background: white;
    border-radius: 32px;
    box-shadow: var(--shadow-xl);
    display: none;
    flex-direction: column;
    overflow: hidden;
    border: 1px solid var(--gray-200);
    z-index: 1060;
}

.chat-window.open {
    display: flex;
    animation: slideUp 0.3s ease;
}

@keyframes slideUp {
    from { opacity: 0; transform: translateY(20px); }
    to { opacity: 1; transform: translateY(0); }
}

.chat-header {
    background: var(--accent-gradient);
    color: white;
    padding: 1.2rem 1.5rem;
    display: flex;
    align-items: center;
    justify-content: space-between;
}

.chat-header h3 {
    font-weight: 700;
    font-size: 1.1rem;
    display: flex;
    align-items: center;
    gap: 10px;
    margin: 0;
}

.chat-close {
    background: rgba(255,255,255,0.2);
    border: none;
    color: white;
    width: 36px;
    height: 36px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    font-size: 1.2rem;
    transition: 0.2s;
}

.chat-close:hover {
    background: rgba(255,255,255,0.3);
    transform: rotate(90deg);
}

.chat-messages {
    flex: 1;
    padding: 1.5rem;
    overflow-y: auto;
    background: var(--gray-50);
    display: flex;
    flex-direction: column;
    gap: 1rem;
}

.message {
    display: flex;
    flex-direction: column;
    max-width: 85%;
}

.message.user {
    align-self: flex-end;
}

.message.bot {
    align-self: flex-start;
}

.message-content {
    padding: 0.8rem 1.2rem;
    border-radius: 24px;
    font-size: 0.9rem;
    line-height: 1.5;
    word-wrap: break-word;
}

.message.user .message-content {
    background: var(--accent-gradient);
    color: white;
    border-bottom-right-radius: 4px;
}

.message.bot .message-content {
    background: white;
    border: 1px solid var(--gray-200);
    border-bottom-left-radius: 4px;
}

.message-time {
    font-size: 0.65rem;
    color: var(--gray-500);
    margin-top: 4px;
    margin-left: 8px;
}

.chat-input-area {
    padding: 1.2rem;
    background: white;
    border-top: 1px solid var(--gray-200);
    display: flex;
    gap: 0.8rem;
}

.chat-input {
    flex: 1;
    padding: 0.8rem 1.2rem;
    border: 1.5px solid var(--gray-200);
    border-radius: 40px;
    font-size: 0.9rem;
    transition: var(--transition);
    font-family: 'Inter', sans-serif;
}

.chat-input:focus {
    border-color: var(--accent);
    outline: none;
    box-shadow: 0 0 0 3px rgba(0,180,179,0.1);
}

.chat-send {
    width: 46px;
    height: 46px;
    background: var(--accent-gradient);
    border: none;
    border-radius: 50%;
    color: white;
    font-size: 1.2rem;
    cursor: pointer;
    transition: 0.2s;
    display: flex;
    align-items: center;
    justify-content: center;
}

.chat-send:hover {
    transform: scale(1.1);
}

/* ========== ALERTS ========== */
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

.alert-success { 
    border-left-color: var(--success); 
    background: var(--success-light); 
    color: #0a3622; 
}

.alert-danger { 
    border-left-color: var(--danger); 
    background: var(--danger-light); 
    color: #5f1f1f; 
}

.alert-info { 
    border-left-color: var(--info); 
    background: var(--info-light); 
    color: #1e5f8e; 
}

.alert-warning { 
    border-left-color: var(--warning); 
    background: var(--warning-light); 
    color: #b45a1c; 
}

/* ========== EMPTY STATES ========== */
.empty-state {
    text-align: center;
    padding: 4rem;
    background: var(--gray-50);
    border-radius: 48px;
}

.empty-state i {
    font-size: 4rem;
    color: var(--gray-400);
    margin-bottom: 1rem;
}

.empty-state h3 {
    color: var(--gray-600);
    font-size: 1.3rem;
    margin-bottom: 1rem;
}

.empty-state p {
    color: var(--gray-500);
    margin: 1rem 0;
}

/* ========== ANIMATIONS ========== */
@keyframes bounce {
    0%, 60%, 100% { transform: translateY(0); }
    30% { transform: translateY(-6px); }
}

/* ========== RESPONSIVE DESIGN ========== */
@media (max-width: 1200px) {
    .stats-grid {
        grid-template-columns: repeat(2, 1fr);
    }
    
    .charts-row {
        grid-template-columns: 1fr;
    }
    
    .greeting h1 {
        font-size: 1.8rem;
    }
}

@media (max-width: 768px) {
    .dashboard-header {
        flex-direction: column;
        align-items: flex-start;
    }
    
    .stats-grid {
        grid-template-columns: 1fr;
    }
    
    .quick-actions {
        flex-direction: column;
    }
    
    .btn {
        width: 100%;
        justify-content: center;
    }
    
    .section-title {
        flex-direction: column;
        align-items: flex-start;
    }
    
    .data-section {
        padding: 1.5rem;
    }
    
    .chat-window {
        width: 90%;
        right: 5%;
        left: 5%;
        height: 500px;
    }
    
    .chatbot-float {
        right: 1.5rem;
        bottom: 1.5rem;
    }
    
    .modal-card {
        width: 95%;
        border-radius: 32px;
    }
    
    .modal-header {
        padding: 1.2rem 1.5rem;
    }
    
    .modal-header h3 {
        font-size: 1.2rem;
    }
    
    .modal-body {
        padding: 1.5rem;
    }
    
    .modal-footer {
        padding: 1.2rem 1.5rem;
        flex-direction: column;
    }
    
    .modal-footer .btn {
        width: 100%;
    }
}

@media (max-width: 480px) {
    .departments-grid {
        grid-template-columns: 1fr;
    }
    
    .greeting h1 {
        font-size: 1.5rem;
    }
    
    .date-badge {
        width: 100%;
        justify-content: center;
    }
    
    .stat-card {
        padding: 1.5rem;
    }
    
    .stat-number {
        font-size: 2.5rem;
    }
}

/* ========== PRINT STYLES ========== */
@media print {
    .top-nav,
    .quick-actions,
    .chatbot-float,
    .btn,
    .modal {
        display: none !important;
    }
    
    body {
        background: white;
    }
    
    .data-section,
    .chart-panel,
    .stat-card {
        box-shadow: none;
        border: 1px solid #ddd;
        break-inside: avoid;
    }
}
</style>

<script>
// ========== DEPARTMENT PERFORMANCE CHART ==========
document.addEventListener('DOMContentLoaded', function() {
    <?php if ($view == 'details' && $department_details): ?>
    // Department Performance Chart
    const perfCtx = document.getElementById('deptPerformanceChart')?.getContext('2d');
    if (perfCtx) {
        new Chart(perfCtx, {
            type: 'doughnut',
            data: {
                labels: ['Excellent', 'Good', 'Average', 'Needs Improvement', 'Poor'],
                datasets: [{
                    data: [
                        <?php echo $department_performance['excellent_count'] ?? 0; ?>,
                        <?php echo $department_performance['good_count'] ?? 0; ?>,
                        <?php echo $department_performance['average_count'] ?? 0; ?>,
                        <?php echo $department_performance['needs_improvement_count'] ?? 0; ?>,
                        <?php echo $department_performance['poor_count'] ?? 0; ?>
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
    <?php endif; ?>
});

// ========== MODAL FUNCTIONS ==========
function openQuickActionModal(modalName) {
    let modalId = '';
    switch(modalName) {
        case 'addDepartment':
            modalId = 'addDepartmentModal';
            break;
        case 'editDepartment':
            modalId = 'editDepartmentModal';
            break;
        case 'deleteDepartment':
            modalId = 'deleteDepartmentModal';
            break;
    }
    
    if (modalId) {
        document.getElementById(modalId).style.display = 'flex';
    }
}

function openEditDepartmentModal(dept) {
    document.getElementById('edit_department_id').value = dept.department_id;
    document.getElementById('edit_department_name').value = dept.department_name;
    document.getElementById('edit_department_description').value = dept.description || '';
    document.getElementById('editDepartmentModal').style.display = 'flex';
}

function openDeleteDepartmentModal(id, name) {
    document.getElementById('delete_department_id').value = id;
    document.getElementById('delete_department_name').textContent = name;
    document.getElementById('deleteDepartmentModal').style.display = 'flex';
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

// ========== SEARCH FUNCTIONALITY ==========
document.addEventListener('DOMContentLoaded', function() {
    // Search departments
    const searchInput = document.getElementById('searchDepartment');
    if (searchInput) {
        searchInput.addEventListener('keyup', function() {
            const searchTerm = this.value.toLowerCase();
            const cards = document.querySelectorAll('.department-card');
            
            cards.forEach(card => {
                const name = card.querySelector('.department-name')?.textContent.toLowerCase() || '';
                const description = card.querySelector('.department-description')?.textContent.toLowerCase() || '';
                
                if (name.includes(searchTerm) || description.includes(searchTerm)) {
                    card.style.display = 'block';
                } else {
                    card.style.display = 'none';
                }
            });
        });
    }
    
    // Search employees in department view
    const searchEmployee = document.getElementById('searchEmployee');
    if (searchEmployee) {
        searchEmployee.addEventListener('keyup', function() {
            const searchTerm = this.value.toLowerCase();
            const rows = document.querySelectorAll('table tbody tr');
            
            rows.forEach(row => {
                const text = row.textContent.toLowerCase();
                if (text.includes(searchTerm)) {
                    row.style.display = '';
                } else {
                    row.style.display = 'none';
                }
            });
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
        
        // Simulate bot response
        setTimeout(() => {
            removeTypingIndicator(typingId);
            simulateBotResponse(message);
        }, 1000);
    }
    
    // Simulate bot response
    function simulateBotResponse(message) {
        let response = "I understand you're asking about: \"" + message + "\". ";
        
        if (message.toLowerCase().includes('department') || message.toLowerCase().includes('قسم')) {
            response += "Currently we have <?php echo $total_departments; ?> departments with <?php echo $total_employees_all; ?> employees. ";
            response += "Would you like to see detailed department reports?";
        } else if (message.toLowerCase().includes('employee') || message.toLowerCase().includes('موظف')) {
            response += "There are <?php echo $total_employees_all; ?> employees distributed across <?php echo $total_departments; ?> departments. ";
            response += "The average department size is <?php echo $total_departments > 0 ? round($total_employees_all / $total_departments, 1) : 0; ?> employees.";
        } else if (message.toLowerCase().includes('training') || message.toLowerCase().includes('تدريب')) {
            response += "Total training programs across departments: <?php echo $total_trainings_all; ?>. ";
            response += "I can help you check department-specific training progress.";
        } else if (message.toLowerCase().includes('performance') || message.toLowerCase().includes('اداء')) {
            response += "I can show you performance distribution for any department. Which department would you like to check?";
        } else {
            response += "I'm here to help you manage departments. You can ask me about department statistics, employees, trainings, or performance.";
        }
        
        addMessage(response, 'bot');
        
        // Add quick reply suggestions
        addSuggestions(['Department list', 'Employee distribution', 'Training stats', 'Performance report']);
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