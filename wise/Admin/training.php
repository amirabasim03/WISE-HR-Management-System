<?php
// ====================== CSV EXPORT HANDLER (MUST BE FIRST) ======================
$admin_id = isset($_SESSION['admin_id']) ? $_SESSION['admin_id'] : 0;  // إذا لم يكن موجودًا، استخدم 0

if (isset($_GET['export_training']) && is_numeric($_GET['export_training'])) {
    // Clean all output buffers
    while (ob_get_level()) ob_end_clean();
    
    // Start session if needed (for admin check, but we'll rely on direct check)
    session_start();
    
    // Verify admin (simple check, adjust if your session vars differ)
    if (!isset($_SESSION['loggedin']) || $_SESSION['role'] !== 'admin') {
        header('Content-Type: text/plain');
        echo "Unauthorized access.";
        exit;
    }
    
    $training_id = (int)$_GET['export_training'];
    
    // Database connection (independent)
    $conn = new mysqli("localhost", "root", "", "WISE");
    if ($conn->connect_error) {
        header('Content-Type: text/plain');
        echo "Database connection failed.";
        exit;
    }
    
    // Get training name
    $training_info = $conn->prepare("SELECT program_name FROM TRAINING_PROGRAM WHERE training_id = ?");
    if (!$training_info) {
        echo "Error preparing query.";
        exit;
    }
    $training_info->bind_param("i", $training_id);
    $training_info->execute();
    $training_result = $training_info->get_result();
    $training = $training_result->fetch_assoc();
    $training_info->close();
    
    if (!$training) {
        echo "Training not found.";
        exit;
    }
    
    // Set CSV headers
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="training_progress_' . $training_id . '_' . date('Y-m-d') . '.csv"');
    
    $output = fopen('php://output', 'w');
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF)); // UTF-8 BOM
    
    // Prepare headers
    $headers = [
        'Employee ID', 'Employee Name', 'Email', 'Department',
        'Enrollment Date', 'Enrollment Status', 'Overall Progress (%)',
        'Completed Milestones', 'Total Milestones', 'Final Rating (1-5)',
        'Final Score (%)', 'Final Performance Status', 'Evaluation Date', 'Final Notes'
    ];
    
    // Get milestones for dynamic columns
    $milestones = [];
    $milestones_stmt = $conn->prepare("SELECT milestone_id, milestone_title FROM TRAINING_MILESTONES WHERE training_id = ? ORDER BY milestone_order");
    if ($milestones_stmt) {
        $milestones_stmt->bind_param("i", $training_id);
        $milestones_stmt->execute();
        $milestones_res = $milestones_stmt->get_result();
        while ($m = $milestones_res->fetch_assoc()) {
            $milestones[] = $m;
            $headers[] = 'Milestone: ' . $m['milestone_title'] . ' (%)';
        }
        $milestones_stmt->close();
    }
    
    fputcsv($output, $headers);
    
    // Get enrolled employees
    $enrolled_sql = "SELECT 
                        e.employee_id,
                        e.first_name,
                        e.last_name,
                        e.email,
                        d.department_name,
                        en.enrollment_date,
                        en.status as enrollment_status,
                        en.final_rating,
                        en.final_score,
                        en.final_status,
                        en.final_notes,
                        en.evaluated_date,
                        AVG(pt.completion_percentage) as avg_completion,
                        COUNT(CASE WHEN pt.completion_percentage = 100 THEN 1 END) as completed_milestones,
                        COUNT(pt.progress_id) as total_milestones
                    FROM ENROLLMENT en
                    JOIN EMPLOYEE e ON en.employee_id = e.employee_id
                    LEFT JOIN DEPARTMENT d ON e.department_id = d.department_id
                    LEFT JOIN PROGRESS_TRACKING pt ON en.employee_id = pt.employee_id AND en.training_id = pt.training_id
                    WHERE en.training_id = ? AND en.status IN ('approved', 'completed')
                    GROUP BY e.employee_id, en.enrollment_id
                    ORDER BY e.last_name, e.first_name";
    
    $enrolled_stmt = $conn->prepare($enrolled_sql);
    if (!$enrolled_stmt) {
        fclose($output);
        exit;
    }
    $enrolled_stmt->bind_param("i", $training_id);
    $enrolled_stmt->execute();
    $enrolled_res = $enrolled_stmt->get_result();
    
    while ($emp = $enrolled_res->fetch_assoc()) {
        $row = [
            $emp['employee_id'],
            $emp['first_name'] . ' ' . $emp['last_name'],
            $emp['email'],
            $emp['department_name'] ?? 'N/A',
            date('Y-m-d', strtotime($emp['enrollment_date'])),
            ucfirst($emp['enrollment_status']),
            round($emp['avg_completion'] ?? 0, 2),
            $emp['completed_milestones'] ?? 0,
            $emp['total_milestones'] ?? 0,
            $emp['final_rating'] ?? '',
            $emp['final_score'] ?? '',
            $emp['final_status'] ?? '',
            !empty($emp['evaluated_date']) ? date('Y-m-d', strtotime($emp['evaluated_date'])) : '',
            $emp['final_notes'] ?? ''
        ];
        
        // Fetch per-milestone completion
        if (!empty($milestones)) {
            $progress_map = [];
            $prog_stmt = $conn->prepare("SELECT milestone_id, completion_percentage FROM PROGRESS_TRACKING WHERE employee_id = ? AND training_id = ?");
            if ($prog_stmt) {
                $prog_stmt->bind_param("ii", $emp['employee_id'], $training_id);
                $prog_stmt->execute();
                $prog_res = $prog_stmt->get_result();
                while ($p = $prog_res->fetch_assoc()) {
                    $progress_map[$p['milestone_id']] = $p['completion_percentage'];
                }
                $prog_stmt->close();
            }
            foreach ($milestones as $milestone) {
                $row[] = $progress_map[$milestone['milestone_id']] ?? 0;
            }
        }
        
        fputcsv($output, $row);
    }
    
    $enrolled_stmt->close();
    fclose($output);
    $conn->close();
    exit;
}

// ====================== NORMAL PAGE CODE ======================
require_once 'frame.php';

// ====================== FUNCTIONS ======================

/**
 * Creates progress tracking records for all milestones of a training for a specific employee
 */
function createEmployeeMilestones($conn, $employee_id, $training_id) {
    // Get all milestones for this training
    $milestones_sql = "SELECT milestone_id, milestone_title FROM TRAINING_MILESTONES WHERE training_id = ?";
    $stmt = $conn->prepare($milestones_sql);
    if (!$stmt) {
        error_log("Error preparing milestones query: " . $conn->error);
        return false;
    }
    $stmt->bind_param("i", $training_id);
    $stmt->execute();
    $milestones = $stmt->get_result();
    
    while ($milestone = $milestones->fetch_assoc()) {
        // Check if progress record already exists for this milestone
        $check_sql = "SELECT progress_id FROM PROGRESS_TRACKING WHERE employee_id = ? AND training_id = ? AND milestone_id = ?";
        $check = $conn->prepare($check_sql);
        if ($check) {
            $check->bind_param("iii", $employee_id, $training_id, $milestone['milestone_id']);
            $check->execute();
            $check->store_result();
            
            if ($check->num_rows == 0) {
                // Create new progress record for this milestone
                $insert = $conn->prepare("INSERT INTO PROGRESS_TRACKING (employee_id, training_id, milestone_id, milestone_title, completion_percentage, score, performance_status) VALUES (?, ?, ?, ?, 0, NULL, 'average')");
                if ($insert) {
                    $insert->bind_param("iiis", $employee_id, $training_id, $milestone['milestone_id'], $milestone['milestone_title']);
                    $insert->execute();
                    $insert->close();
                }
            }
            $check->close();
        }
    }
    $stmt->close();
    return true;
}

/**
 * Calculate final rating for an employee based on milestone progress and scores
 */
function calculateFinalRatingFromMilestones($conn, $employee_id, $training_id) {
    // Get all milestone progress for this employee in this training
    $sql = "SELECT 
                AVG(completion_percentage) as avg_completion,
                AVG(score) as avg_score,
                COUNT(CASE WHEN completion_percentage = 100 THEN 1 END) as completed_count,
                COUNT(*) as total_count
            FROM PROGRESS_TRACKING 
            WHERE employee_id = ? AND training_id = ?";
    
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return [
            'final_rating' => null,
            'final_score' => null,
            'final_status' => 'average'
        ];
    }
    
    $stmt->bind_param("ii", $employee_id, $training_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $data = $result->fetch_assoc();
    $stmt->close();
    
    if (!$data || $data['total_count'] == 0) {
        return [
            'final_rating' => null,
            'final_score' => null,
            'final_status' => 'average'
        ];
    }
    
    // Calculate average score (use avg_score if available, otherwise use completion percentage)
    $avg_score = $data['avg_score'] !== null ? $data['avg_score'] : $data['avg_completion'];
    
    // Determine final status based on avg_score or completion rate
    $final_status = 'average';
    if ($avg_score >= 90) $final_status = 'excellent';
    elseif ($avg_score >= 75) $final_status = 'good';
    elseif ($avg_score >= 50) $final_status = 'average';
    elseif ($avg_score >= 25) $final_status = 'needs_improvement';
    else $final_status = 'poor';
    
    // Calculate star rating (1-5)
    $final_rating = round($avg_score / 20); // 0-100 -> 0-5, round to nearest integer
    $final_rating = max(1, min(5, $final_rating)); // Clamp between 1 and 5
    
    return [
        'final_rating' => $final_rating,
        'final_score' => round($avg_score, 2),
        'final_status' => $final_status
    ];
}

// ====================== HANDLE FORM SUBMISSIONS ======================

// --- Add New Training Program ---
if (isset($_POST['add_training'])) {
    $program_name = trim($_POST['program_name']);
    $description = trim($_POST['description']);
    $start_date = $_POST['start_date'];
    $end_date = $_POST['end_date'];
    $capacity = (int)$_POST['capacity'];
    $prerequisites = trim($_POST['prerequisites']);
    $status = $_POST['status'];
    $created_by = $admin_id;

    $errors = [];
    if (empty($program_name)) $errors[] = "Program name is required.";
    if (empty($start_date)) $errors[] = "Start date is required.";
    if (empty($end_date)) $errors[] = "End date is required.";
    if ($end_date < $start_date) $errors[] = "End date cannot be before start date.";
    if ($capacity <= 0) $errors[] = "Capacity must be a positive number.";

    if (empty($errors)) {
        $conn->begin_transaction();
        try {
            // Insert training program
            $stmt = $conn->prepare("INSERT INTO TRAINING_PROGRAM (program_name, description, start_date, end_date, capacity, prerequisites, status, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            if (!$stmt) throw new Exception("Error preparing statement: " . $conn->error);
            
            $stmt->bind_param("ssssissi", $program_name, $description, $start_date, $end_date, $capacity, $prerequisites, $status, $created_by);
            $stmt->execute();
            $training_id = $conn->insert_id;
            $stmt->close();
            
            // Add milestones if provided
            if (isset($_POST['milestones']) && is_array($_POST['milestones'])) {
                $milestone_stmt = $conn->prepare("INSERT INTO TRAINING_MILESTONES (training_id, milestone_title, milestone_order, is_required) VALUES (?, ?, ?, ?)");
                if ($milestone_stmt) {
                    $order = 1;
                    foreach ($_POST['milestones'] as $milestone) {
                        if (!empty(trim($milestone['title']))) {
                            $title = trim($milestone['title']);
                            $is_required = isset($milestone['is_required']) ? 1 : 0;
                            $milestone_stmt->bind_param("isii", $training_id, $title, $order, $is_required);
                            $milestone_stmt->execute();
                            $order++;
                        }
                    }
                    $milestone_stmt->close();
                }
            }
            
            $conn->commit();
            
            // ✅ Send notifications to all employees about new training
            $notif_title = "New Training Available: " . $program_name;
            $notif_message = "A new training program '" . $program_name . "' has been created. Starts on " . date('M d, Y', strtotime($start_date)) . ". Check it out and enroll now!";
            
            // Get all employees (except admins)
            $emp_sql = "SELECT employee_id FROM EMPLOYEE WHERE role = 'employee'";
            $emp_result = $conn->query($emp_sql);
            
            if ($emp_result && $emp_result->num_rows > 0) {
                $notif_stmt = $conn->prepare("INSERT INTO NOTIFICATION (employee_id, title, message, type, related_entity, related_entity_id) VALUES (?, ?, ?, 'info', 'training', ?)");
                if ($notif_stmt) {
                    while ($emp = $emp_result->fetch_assoc()) {
                        $notif_stmt->bind_param("issi", $emp['employee_id'], $notif_title, $notif_message, $training_id);
                        $notif_stmt->execute();
                    }
                    $notif_stmt->close();
                }
            }
            
            $success_message = "Training program '{$program_name}' created successfully with milestones! Notifications sent to all employees.";
        } catch (Exception $e) {
            $conn->rollback();
            $error_message = "Error creating program: " . $e->getMessage();
        }
    } else {
        $error_message = implode(" ", $errors);
    }
}

// --- Edit Training Program ---
if (isset($_POST['edit_training'])) {
    $training_id = (int)$_POST['training_id'];
    $program_name = trim($_POST['program_name']);
    $description = trim($_POST['description']);
    $start_date = $_POST['start_date'];
    $end_date = $_POST['end_date'];
    $capacity = (int)$_POST['capacity'];
    $prerequisites = trim($_POST['prerequisites']);
    $status = $_POST['status'];

    $errors = [];
    if (empty($program_name)) $errors[] = "Program name is required.";
    if (empty($start_date)) $errors[] = "Start date is required.";
    if (empty($end_date)) $errors[] = "End date is required.";
    if ($end_date < $start_date) $errors[] = "End date cannot be before start date.";
    if ($capacity <= 0) $errors[] = "Capacity must be a positive number.";

    if (empty($errors)) {
        $stmt = $conn->prepare("UPDATE TRAINING_PROGRAM SET program_name=?, description=?, start_date=?, end_date=?, capacity=?, prerequisites=?, status=? WHERE training_id=?");
        if (!$stmt) {
            $error_message = "Error preparing statement: " . $conn->error;
        } else {
            $stmt->bind_param("ssssissi", $program_name, $description, $start_date, $end_date, $capacity, $prerequisites, $status, $training_id);
            if ($stmt->execute()) {
                $success_message = "Training program updated successfully!";
            } else {
                $error_message = "Error updating program: " . $conn->error;
            }
            $stmt->close();
        }
    } else {
        $error_message = implode(" ", $errors);
    }
}

// --- Add Milestone to Existing Training ---
if (isset($_POST['add_milestone'])) {
    $training_id = (int)$_POST['training_id'];
    $milestone_title = trim($_POST['milestone_title']);
    $is_required = isset($_POST['is_required']) ? 1 : 0;

    if (!empty($milestone_title)) {

        // Get max order
        $order_sql = "SELECT MAX(milestone_order) as max_order 
                      FROM TRAINING_MILESTONES 
                      WHERE training_id = ?";

        $order_stmt = $conn->prepare($order_sql);

        if (!$order_stmt) {

            $error_message = "Error preparing order query: " . $conn->error;

        } else {

            $order_stmt->bind_param("i", $training_id);
            $order_stmt->execute();

            $order_result = $order_stmt->get_result();
            $order_row = $order_result->fetch_assoc();

            $next_order = ($order_row['max_order'] ?? 0) + 1;

            $order_stmt->close();

            // Prevent duplicate milestone
            $check_dup = $conn->prepare("
                SELECT milestone_id 
                FROM TRAINING_MILESTONES 
                WHERE training_id = ? 
                AND milestone_title = ?
            ");

            $check_dup->bind_param("is", $training_id, $milestone_title);
            $check_dup->execute();
            $check_dup->store_result();

            if ($check_dup->num_rows > 0) {

                $check_dup->close();

                echo "<script>
                        window.location.href='training.php?training_id=$training_id';
                      </script>";
                exit;
            }

            $check_dup->close();

            // Insert milestone
            $stmt = $conn->prepare("
                INSERT INTO TRAINING_MILESTONES 
                (training_id, milestone_title, milestone_order, is_required) 
                VALUES (?, ?, ?, ?)
            ");

            if (!$stmt) {

                $error_message = "Error preparing insert statement: " . $conn->error;

            } else {

                $stmt->bind_param(
                    "isii",
                    $training_id,
                    $milestone_title,
                    $next_order,
                    $is_required
                );

                if ($stmt->execute()) {

                    $milestone_id = $conn->insert_id;

                    // Create milestone for enrolled employees
                    $enrolled_sql = "
                        SELECT employee_id 
                        FROM ENROLLMENT 
                        WHERE training_id = ? 
                        AND status IN ('approved', 'pending')
                    ";

                    $enrolled_stmt = $conn->prepare($enrolled_sql);

                    if ($enrolled_stmt) {

                        $enrolled_stmt->bind_param("i", $training_id);
                        $enrolled_stmt->execute();

                        $enrolled = $enrolled_stmt->get_result();

                        while ($emp = $enrolled->fetch_assoc()) {

                            $progress_stmt = $conn->prepare("
                                INSERT INTO PROGRESS_TRACKING
                                (
                                    employee_id,
                                    training_id,
                                    milestone_id,
                                    milestone_title,
                                    completion_percentage,
                                    score,
                                    performance_status
                                )
                                VALUES (?, ?, ?, ?, 0, NULL, 'average')
                            ");

                            if ($progress_stmt) {

                                $progress_stmt->bind_param(
                                    "iiis",
                                    $emp['employee_id'],
                                    $training_id,
                                    $milestone_id,
                                    $milestone_title
                                );

                                $progress_stmt->execute();
                                $progress_stmt->close();
                            }
                        }

                        $enrolled_stmt->close();
                    }

                    echo "<script>
                            window.location.href='training.php?training_id=$training_id';
                          </script>";
                    exit;

                } else {

                    $error_message = "Error adding milestone: " . $conn->error;
                }

                $stmt->close();
            }
        }

    } else {

        $error_message = "Milestone title is required.";
    }
}


// --- Update Progress Tracking (individual) ---
if (isset($_POST['update_progress'])) {
    $progress_id = (int)$_POST['progress_id'];
    $completion_percentage = (float)$_POST['completion_percentage'];
    $score = !empty($_POST['score']) ? (float)$_POST['score'] : null;
    $performance_status = $_POST['performance_status'];
    $notes = trim($_POST['notes']);
    $evaluator_id = $admin_id;

    if ($completion_percentage >= 0 && $completion_percentage <= 100) {
        $update_sql = "UPDATE PROGRESS_TRACKING SET completion_percentage = ?, score = ?, performance_status = ?, notes = ?, evaluator_id = ?, evaluation_date = CURDATE() WHERE progress_id = ?";
        $stmt = $conn->prepare($update_sql);
        if (!$stmt) {
            $error_message = "Error preparing update: " . $conn->error;
        } else {
            $stmt->bind_param("ddssii", $completion_percentage, $score, $performance_status, $notes, $evaluator_id, $progress_id);
            
            if ($stmt->execute()) {
                $success_message = "Progress updated successfully!";
            } else {
                $error_message = "Error updating progress: " . $conn->error;
            }
            $stmt->close();
        }
    } else {
        $error_message = "Completion percentage must be between 0 and 100.";
    }
}

// --- Bulk Update Milestone Status ---
if (isset($_POST['bulk_update_milestones'])) {
    $training_id = (int)$_POST['training_id'];
    $employee_id = (int)$_POST['bulk_employee_id'];
    $updates = $_POST['milestone_status'] ?? [];
    
    $conn->begin_transaction();
    try {
        foreach ($updates as $progress_id => $status) {
            $percentage = ($status == 'completed') ? 100 : (($status == 'in_progress') ? 50 : 0);
            $update = $conn->prepare("UPDATE PROGRESS_TRACKING SET completion_percentage = ? WHERE progress_id = ?");
            if ($update) {
                $update->bind_param("di", $percentage, $progress_id);
                $update->execute();
                $update->close();
            }
        }
        $conn->commit();
        $success_message = "Milestone statuses updated successfully!";
    } catch (Exception $e) {
        $conn->rollback();
        $error_message = "Error updating milestones: " . $e->getMessage();
    }
}

// --- Enroll Employee in Training ---
if (isset($_POST['enroll_employee'])) {
    $employee_id = (int)$_POST['employee_id'];
    $training_id = (int)$_POST['training_id'];

    // Check if already enrolled
    $check = $conn->prepare("SELECT enrollment_id FROM ENROLLMENT WHERE employee_id = ? AND training_id = ?");
    if (!$check) {
        $error_message = "Error preparing check query: " . $conn->error;
    } else {
        $check->bind_param("ii", $employee_id, $training_id);
        $check->execute();
        $check->store_result();

        if ($check->num_rows == 0) {
            $check->close();
            
            $conn->begin_transaction();
            try {
                // Create enrollment
                $enroll_stmt = $conn->prepare("INSERT INTO ENROLLMENT (employee_id, training_id, status) VALUES (?, ?, 'approved')");
                if (!$enroll_stmt) throw new Exception("Error preparing enrollment: " . $conn->error);
                
                $enroll_stmt->bind_param("ii", $employee_id, $training_id);
                $enroll_stmt->execute();
                $enrollment_id = $conn->insert_id;
                $enroll_stmt->close();
                
                // Update enrolled_count
                $conn->query("UPDATE TRAINING_PROGRAM SET enrolled_count = enrolled_count + 1 WHERE training_id = $training_id");
                
                // Create progress records for all milestones
                createEmployeeMilestones($conn, $employee_id, $training_id);
                
                $conn->commit();
                
                // Send notification to the employee
                $training_info = $conn->query("SELECT program_name FROM TRAINING_PROGRAM WHERE training_id = $training_id");
                if ($training_info && $training_info->num_rows > 0) {
                    $training_data = $training_info->fetch_assoc();
                    
                    $notif_title = "Enrollment Approved";
                    $notif_message = "You have been successfully enrolled in the training program: " . $training_data['program_name'];
                    $notif_stmt = $conn->prepare("INSERT INTO NOTIFICATION (employee_id, title, message, type, related_entity, related_entity_id)
                     VALUES (?, ?, ?, 'success', 'enrollment', ?)");
                    if ($notif_stmt) {
                        $notif_stmt->bind_param("issi", $employee_id, $notif_title, $notif_message, $enrollment_id);
                        $notif_stmt->execute();
                        $notif_stmt->close();
                    }
                }
                
                $success_message = "Employee enrolled successfully with all milestones!";
            } catch (Exception $e) {
                $conn->rollback();
                $error_message = "Error enrolling employee: " . $e->getMessage();
            }
        } else {
            $error_message = "Employee is already enrolled in this program.";
            $check->close();
        }
    }
}

// Handle enrollment requests from employees (pending status)
if (isset($_POST['request_enrollment'])) {
    $employee_id = (int)$_POST['employee_id'];
    $training_id = (int)$_POST['training_id'];

    // Check if already enrolled or pending
    $check = $conn->prepare("SELECT enrollment_id, status FROM ENROLLMENT WHERE employee_id = ? AND training_id = ?");
    if (!$check) {
        $error_message = "Error preparing check query: " . $conn->error;
    } else {
        $check->bind_param("ii", $employee_id, $training_id);
        $check->execute();
        $check->store_result();

        if ($check->num_rows > 0) {
            $check->bind_result($existing_id, $existing_status);
            $check->fetch();
            if ($existing_status == 'pending') {
                $error_message = "You already have a pending enrollment request for this training.";
            } else {
                $error_message = "You are already enrolled in this training.";
            }
            $check->close();
        } else {
            $check->close();
            
            // Insert pending enrollment
            $insert = $conn->prepare("INSERT INTO ENROLLMENT (employee_id, training_id, status) VALUES (?, ?, 'pending')");
            if (!$insert) {
                $error_message = "Error preparing insert: " . $conn->error;
            } else {
                $insert->bind_param("ii", $employee_id, $training_id);
                
                if ($insert->execute()) {
                    $enrollment_id = $conn->insert_id;
                    
                    // Get training and employee info for notification
                    $training_info = $conn->query("SELECT program_name FROM TRAINING_PROGRAM WHERE training_id = $training_id");
                    $employee_info = $conn->query("SELECT first_name, last_name FROM EMPLOYEE WHERE employee_id = $employee_id");
                    
                    $training_data = $training_info ? $training_info->fetch_assoc() : ['program_name' => 'Unknown'];
                    $employee_data = $employee_info ? $employee_info->fetch_assoc() : ['first_name' => 'Unknown', 'last_name' => ''];
                    
                    // Send notification to all admins
                    $notif_title = "New Enrollment Request";
                    $notif_message = $employee_data['first_name'] . " " . $employee_data['last_name'] . " has requested enrollment in: " . $training_data['program_name'];
                    
                    $admin_sql = "SELECT employee_id FROM EMPLOYEE WHERE role = 'admin'";
                    $admin_result = $conn->query($admin_sql);
                    
                    if ($admin_result && $admin_result->num_rows > 0) {
                        $notif_stmt = $conn->prepare("INSERT INTO NOTIFICATION (employee_id, title, message, type, related_entity, related_entity_id) VALUES (?, ?, ?, 'warning', 'enrollment', ?)");
                        if ($notif_stmt) {
                            while ($admin = $admin_result->fetch_assoc()) {
                                $notif_stmt->bind_param("issi", $admin['employee_id'], $notif_title, $notif_message, $enrollment_id);
                                $notif_stmt->execute();
                            }
                            $notif_stmt->close();
                        }
                    }
                    
                    $success_message = "Enrollment request submitted successfully! Waiting for admin approval.";
                } else {
                    $error_message = "Error submitting enrollment request.";
                }
                $insert->close();
            }
        }
    }
}

// Approve/Reject enrollment request (admin action)
if (isset($_POST['process_enrollment'])) {
    $enrollment_id = (int)$_POST['enrollment_id'];
    $action = $_POST['action']; // 'approve' or 'reject'
    $admin_id = $admin_id;
    
    $conn->begin_transaction();
    try {
        // Get enrollment details first
        $enroll_info = $conn->prepare("SELECT e.employee_id, e.training_id, t.program_name, t.capacity, t.enrolled_count 
                                      FROM ENROLLMENT e 
                                      JOIN TRAINING_PROGRAM t ON e.training_id = t.training_id 
                                      WHERE e.enrollment_id = ?");
        if (!$enroll_info) throw new Exception("Error preparing info query: " . $conn->error);
        
        $enroll_info->bind_param("i", $enrollment_id);
        $enroll_info->execute();
        $enroll_data = $enroll_info->get_result()->fetch_assoc();
        $enroll_info->close();
        
        if (!$enroll_data) throw new Exception("Enrollment not found");
        
        if ($action == 'approve') {
            // Check capacity
            if ($enroll_data['enrolled_count'] >= $enroll_data['capacity']) {
                throw new Exception("Training has reached maximum capacity.");
            }
            
            // Update enrollment status
            $update = $conn->prepare("UPDATE ENROLLMENT SET status = 'approved', 
            approved_by = ?, approval_date = CURDATE() WHERE enrollment_id = ?");
            if (!$update) throw new Exception("Error preparing update: " . $conn->error);
            
            $update->bind_param("ii", $admin_id, $enrollment_id);
            $update->execute();
            $update->close();
            
            // Increment enrolled count
            $conn->query("UPDATE TRAINING_PROGRAM SET enrolled_count = enrolled_count + 1 WHERE training_id = " . $enroll_data['training_id']);
            
            // Create milestones for this employee
            createEmployeeMilestones($conn, $enroll_data['employee_id'], $enroll_data['training_id']);
            
            $status_text = "approved";
            $notif_type = "success";
        } else {
            // Reject
            $update = $conn->prepare("UPDATE ENROLLMENT SET status = 'rejected', approved_by = ?, approval_date = CURDATE() WHERE enrollment_id = ?");
            if (!$update) throw new Exception("Error preparing update: " . $conn->error);
            
            $update->bind_param("ii", $admin_id, $enrollment_id);
            $update->execute();
            $update->close();
            
            $status_text = "rejected";
            $notif_type = "error";
        }
        
        $conn->commit();
        
        // Send notification to the employee
        $notif_title = "Enrollment Request " . ucfirst($status_text);
        $notif_message = "Your enrollment request for '" . $enroll_data['program_name'] . "' has been " . $status_text . ".";
        
        $notif_stmt = $conn->prepare("INSERT INTO NOTIFICATION (employee_id, title, message, type, related_entity, related_entity_id) VALUES (?, ?, ?, ?, 'enrollment', ?)");
        if ($notif_stmt) {
            $notif_stmt->bind_param("isssi", $enroll_data['employee_id'], $notif_title, $notif_message, $notif_type, $enrollment_id);
            $notif_stmt->execute();
            $notif_stmt->close();
        }
        
        $success_message = "Enrollment request " . $status_text . " successfully!";
        
    } catch (Exception $e) {
        $conn->rollback();
        $error_message = "Error processing enrollment: " . $e->getMessage();
    }
}

// --- Evaluate Employee (Final Rating) ---
if (isset($_POST['evaluate_employee'])) {
    $enrollment_id = (int)$_POST['enrollment_id'];
    $employee_id = (int)$_POST['employee_id'];
    $training_id = (int)$_POST['training_id'];
    $final_rating = (int)$_POST['final_rating'];
    $final_score = !empty($_POST['final_score']) ? (float)$_POST['final_score'] : null;
    $final_status = $_POST['final_status'];
    $final_notes = trim($_POST['final_notes']);
    $evaluated_by = $admin_id;
    $evaluated_date = date('Y-m-d');

    // Validate rating
    if ($final_rating < 1 || $final_rating > 5) {
        $error_message = "Rating must be between 1 and 5 stars.";
    } else {
        $update_sql = "UPDATE ENROLLMENT SET 
                        final_rating = ?, 
                        final_score = ?, 
                        final_status = ?, 
                        final_notes = ?, 
                        evaluated_by = ?, 
                        evaluated_date = ?,
                        status = 'completed'
                      WHERE enrollment_id = ? AND employee_id = ? AND training_id = ?";
        
        $stmt = $conn->prepare($update_sql);
        if (!$stmt) {
            $error_message = "Error preparing evaluation: " . $conn->error;
        } else {
            $stmt->bind_param("idssisiii", $final_rating, $final_score, $final_status, $final_notes, $evaluated_by, $evaluated_date, $enrollment_id, $employee_id, $training_id);
            
            if ($stmt->execute()) {
                // Send notification to employee about completion
                $training_info = $conn->query("SELECT program_name FROM TRAINING_PROGRAM WHERE training_id = $training_id");
                $training_data = $training_info ? $training_info->fetch_assoc() : ['program_name' => 'Training'];
                
                $notif_title = "Training Completed!";
                $notif_message = "Congratulations! You have successfully completed '" . $training_data['program_name'] . "' with a rating of " . $final_rating . "/5 stars.";
                
                $notif_stmt = $conn->prepare("INSERT INTO NOTIFICATION (employee_id, title, message, type, related_entity, related_entity_id) VALUES (?, ?, ?, 'success', 'enrollment', ?)");
                if ($notif_stmt) {
                    $notif_stmt->bind_param("issi", $employee_id, $notif_title, $notif_message, $enrollment_id);
                    $notif_stmt->execute();
                    $notif_stmt->close();
                }
                
                $success_message = "Employee evaluation saved successfully! Training marked as completed.";
            } else {
                $error_message = "Error saving evaluation: " . $conn->error;
            }
            $stmt->close();
        }
    }
}

// ====================== GET DATA FOR DISPLAY ======================

// Get all training programs
$trainings_sql = "SELECT t.*, 
                   (SELECT COUNT(*) FROM ENROLLMENT WHERE training_id = t.training_id AND status IN ('approved', 'pending', 'completed')) as enrolled,
                   (SELECT COUNT(*) FROM TRAINING_MILESTONES WHERE training_id = t.training_id) as total_milestones
                  FROM TRAINING_PROGRAM t
                  ORDER BY 
                    CASE 
                        WHEN t.status = 'ongoing' THEN 1
                        WHEN t.status = 'upcoming' THEN 2
                        WHEN t.status = 'completed' THEN 3
                        ELSE 4
                    END,
                    t.start_date ASC";
$trainings_result = $conn->query($trainings_sql);
if (!$trainings_result) {
    die("Error loading trainings: " . $conn->error);
}

// Get employees for dropdown
$employees_sql = "SELECT employee_id, first_name, last_name, email FROM EMPLOYEE ORDER BY first_name";
$employees_result = $conn->query($employees_sql);
if (!$employees_result) {
    $employees_result = null;
}

// Get selected training for detailed view
$selected_training_id = isset($_GET['training_id']) ? (int)$_GET['training_id'] : 0;
$selected_training = null;
$milestones_list = null;
$enrolled_employees = null;
$pending_enrollments = null;

if ($selected_training_id > 0) {
    // Get training details
    $training_info = $conn->prepare("SELECT * FROM TRAINING_PROGRAM WHERE training_id = ?");
    if ($training_info) {
        $training_info->bind_param("i", $selected_training_id);
        $training_info->execute();
        $selected_training = $training_info->get_result()->fetch_assoc();
        $training_info->close();
    }
    
    if ($selected_training) {
        // Get all milestones for this training
        $milestones_sql = "SELECT * FROM TRAINING_MILESTONES WHERE training_id = ? ORDER BY milestone_order";
        $milestones_stmt = $conn->prepare($milestones_sql);
        if ($milestones_stmt) {
            $milestones_stmt->bind_param("i", $selected_training_id);
            $milestones_stmt->execute();
            $milestones_list = $milestones_stmt->get_result();
        }
        
        // Get pending enrollment requests
        $pending_sql = "SELECT 
                            e.employee_id,
                            e.first_name,
                            e.last_name,
                            e.email,
                            d.department_name,
                            en.enrollment_id,
                            en.enrollment_date
                        FROM ENROLLMENT en
                        JOIN EMPLOYEE e ON en.employee_id = e.employee_id
                        LEFT JOIN DEPARTMENT d ON e.department_id = d.department_id
                        WHERE en.training_id = ? AND en.status = 'pending'
                        ORDER BY en.enrollment_date DESC";
        $pending_stmt = $conn->prepare($pending_sql);
        if ($pending_stmt) {
            $pending_stmt->bind_param("i", $selected_training_id);
            $pending_stmt->execute();
            $pending_enrollments = $pending_stmt->get_result();
        }
        
        // Get enrolled employees with their progress and evaluation data
        $enrolled_sql = "SELECT 
                            e.employee_id,
                            e.first_name,
                            e.last_name,
                            e.email,
                            d.department_name,
                            en.enrollment_id,
                            en.status as enrollment_status,
                            en.final_rating,
                            en.final_score,
                            en.final_status,
                            en.final_notes,
                            en.evaluated_date,
                            AVG(pt.completion_percentage) as avg_completion,
                            COUNT(CASE WHEN pt.completion_percentage = 100 THEN 1 END) as completed_milestones,
                            COUNT(pt.progress_id) as total_milestones
                        FROM ENROLLMENT en
                        JOIN EMPLOYEE e ON en.employee_id = e.employee_id
                        LEFT JOIN DEPARTMENT d ON e.department_id = d.department_id
                        LEFT JOIN PROGRESS_TRACKING pt ON en.employee_id = pt.employee_id AND en.training_id = pt.training_id
                        WHERE en.training_id = ? AND en.status IN ('approved', 'completed')
                        GROUP BY e.employee_id, en.enrollment_id
                        ORDER BY e.last_name, e.first_name";
        $enrolled_stmt = $conn->prepare($enrolled_sql);
        if ($enrolled_stmt) {
            $enrolled_stmt->bind_param("i", $selected_training_id);
            $enrolled_stmt->execute();
            $enrolled_employees = $enrolled_stmt->get_result();
        }
    }
}

// Get selected employee for milestone tracking
$selected_employee_id = isset($_GET['employee_id']) ? (int)$_GET['employee_id'] : 0;
$selected_training_id_for_employee = isset($_GET['track_employee']) ? (int)$_GET['track_employee'] : 0;
$employee_milestones = null;
$employee_info = null;
$enrollment_id_for_tracking = null;
$enrollment_for_employee = null;

if ($selected_employee_id > 0 && $selected_training_id_for_employee > 0) {
    // Get employee info
    $emp_info = $conn->prepare("SELECT first_name, last_name, email FROM EMPLOYEE WHERE employee_id = ?");
    if ($emp_info) {
        $emp_info->bind_param("i", $selected_employee_id);
        $emp_info->execute();
        $employee_info = $emp_info->get_result()->fetch_assoc();
        $emp_info->close();
    }
    
    // Get enrollment id for this employee/training
    $enroll_info = $conn->prepare("SELECT enrollment_id, status, final_rating, final_score, final_status FROM ENROLLMENT WHERE employee_id = ? AND training_id = ?");
    if ($enroll_info) {
        $enroll_info->bind_param("ii", $selected_employee_id, $selected_training_id_for_employee);
        $enroll_info->execute();
        $enrollment_for_employee = $enroll_info->get_result()->fetch_assoc();
        $enrollment_id_for_tracking = $enrollment_for_employee ? $enrollment_for_employee['enrollment_id'] : null;
        $enroll_info->close();
    }
    
    // Get all milestones progress for this employee in this training
    $milestones_progress_sql = "SELECT 
                                    pt.*,
                                    tm.milestone_order,
                                    tm.is_required
                                FROM PROGRESS_TRACKING pt
                                JOIN TRAINING_MILESTONES tm ON pt.milestone_id = tm.milestone_id
                                WHERE pt.employee_id = ? AND pt.training_id = ?
                                ORDER BY tm.milestone_order";
    $milestones_progress_stmt = $conn->prepare($milestones_progress_sql);
    if ($milestones_progress_stmt) {
        $milestones_progress_stmt->bind_param("ii", $selected_employee_id, $selected_training_id_for_employee);
        $milestones_progress_stmt->execute();
        $employee_milestones = $milestones_progress_stmt->get_result();
    }
}

// --- Edit Milestone ---
if (isset($_POST['edit_milestone'])) {
    $milestone_id = (int)$_POST['milestone_id'];
    $training_id  = (int)$_POST['training_id'];
    $milestone_title = trim($_POST['milestone_title']);
    $is_required  = isset($_POST['is_required']) ? 1 : 0;
    $milestone_order = (int)($_POST['milestone_order'] ?? 1);

    if ($milestone_id > 0 && $training_id > 0 && $milestone_title !== '' && $milestone_order > 0) {
        $conn->begin_transaction();
        try {
            // Update milestone table
            $stmt = $conn->prepare("UPDATE TRAINING_MILESTONES
                                    SET milestone_title = ?, milestone_order = ?, is_required = ?
                                    WHERE milestone_id = ? AND training_id = ?");
            if (!$stmt) throw new Exception("Error preparing update: " . $conn->error);
            
            $stmt->bind_param("siiii", $milestone_title, $milestone_order, $is_required, $milestone_id, $training_id);
            $stmt->execute();
            $stmt->close();

            // Keep progress titles synced
            $stmt2 = $conn->prepare("UPDATE PROGRESS_TRACKING
                                     SET milestone_title = ?
                                     WHERE training_id = ? AND milestone_id = ?");
            if ($stmt2) {
                $stmt2->bind_param("sii", $milestone_title, $training_id, $milestone_id);
                $stmt2->execute();
                $stmt2->close();
            }

            $conn->commit();
            $success_message = "Milestone updated successfully!";
        } catch (Exception $e) {
            $conn->rollback();
            $error_message = "Error updating milestone: " . $e->getMessage();
        }
    } else {
        $error_message = "Milestone title and order are required.";
    }
}

// --- Delete Milestone (Hard Delete) ---
if (isset($_POST['delete_milestone'])) {
    $milestone_id = (int)$_POST['milestone_id'];
    $training_id  = (int)$_POST['training_id'];

    if ($milestone_id > 0 && $training_id > 0) {
        $conn->begin_transaction();
        try {
            // 1) delete related progress first to avoid FK errors
            $delP = $conn->prepare("DELETE FROM PROGRESS_TRACKING WHERE training_id = ? AND milestone_id = ?");
            if (!$delP) throw new Exception("Error preparing delete progress: " . $conn->error);
            $delP->bind_param("ii", $training_id, $milestone_id);
            $delP->execute();
            $delP->close();

            // 2) delete milestone
            $delM = $conn->prepare("DELETE FROM TRAINING_MILESTONES WHERE training_id = ? AND milestone_id = ?");
            if (!$delM) throw new Exception("Error preparing delete milestone: " . $conn->error);
            $delM->bind_param("ii", $training_id, $milestone_id);
            $delM->execute();
            $delM->close();

            // 3) re-order remaining milestones
            $sel = $conn->prepare("SELECT milestone_id FROM TRAINING_MILESTONES WHERE training_id = ? ORDER BY milestone_order, milestone_id");
            if (!$sel) throw new Exception("Error preparing select: " . $conn->error);
            $sel->bind_param("i", $training_id);
            $sel->execute();
            $res = $sel->get_result();

            $order = 1;
            $upd = $conn->prepare("UPDATE TRAINING_MILESTONES SET milestone_order = ? WHERE milestone_id = ?");
            if ($upd) {
                while ($row = $res->fetch_assoc()) {
                    $upd->bind_param("ii", $order, $row['milestone_id']);
                    $upd->execute();
                    $order++;
                }
                $upd->close();
            }
            $sel->close();

            $conn->commit();
            echo "<script>
window.location.href='training.php?training_id=$training_id';
</script>";
exit;
        } catch (Exception $e) {
            $conn->rollback();
            $error_message = "Error deleting milestone: " . $e->getMessage();
        }
    } else {
        $error_message = "Invalid milestone.";
    }
}

// ====================== START OUTPUT ======================
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Training Management - WISE</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        /* ========== GLOBAL STYLES ========== */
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

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', sans-serif;
            background-color: #f6fafd;
            color: var(--gray-800);
            line-height: 1.5;
            min-height: 100vh;
            padding: 0;
        }

        /* ========== DASHBOARD HEADER ========== */
        .dashboard-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 2.5rem;
            padding: 0.5rem 0;
        }

        .greeting h1 {
            font-size: 2.2rem;
            font-weight: 700;
            color: var(--gray-900);
            letter-spacing: -0.02em;
            margin-bottom: 0.3rem;
            display: flex;
            align-items: center;
            gap: 12px;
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

        /* ========== BUTTONS ========== */
        .btn {
            padding: 0.7rem 1.8rem;
            border-radius: 50px;
            font-weight: 600;
            font-size: 0.9rem;
            border: 1px solid transparent;
            transition: var(--transition);
            display: inline-flex;
            align-items: center;
            gap: 10px;
            cursor: pointer;
            text-decoration: none;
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

        .btn-success {
            background: var(--success);
            color: white;
        }

        .btn-success:hover {
            background: #1a6b3a;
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
            text-transform: capitalize;
        }

        .badge-success { background: var(--success-light); color: #1f5e3e; }
        .badge-warning { background: var(--warning-light); color: #b45a1c; }
        .badge-danger { background: var(--danger-light); color: #a13e3e; }
        .badge-info { background: var(--info-light); color: #1e5f8e; }
        .badge-purple { background: var(--purple-light); color: var(--purple); }

        /* ========== DATA SECTIONS ========== */
        .data-section {
            background: white;
            border-radius: 36px;
            padding: 2.2rem;
            margin-top: 2.2rem;
            box-shadow: var(--shadow);
            border: 1px solid var(--gray-200);
            transition: var(--transition);
        }

        .data-section:hover {
            box-shadow: var(--shadow-lg);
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
        }

        /* ========== PENDING ENROLLMENTS CARD ========== */
        .pending-card {
            background: var(--warning-light);
            border-radius: 24px;
            padding: 1.5rem;
            margin-bottom: 2rem;
            border-left: 5px solid var(--warning);
        }

        .pending-header {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 1rem;
        }

        .pending-header i {
            font-size: 1.5rem;
            color: var(--warning);
        }

        .pending-header h3 {
            font-size: 1.2rem;
            color: var(--warning);
        }

        .pending-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 1rem;
            background: white;
            border-radius: 16px;
            margin-bottom: 0.5rem;
        }

        .pending-item:last-child {
            margin-bottom: 0;
        }

        .pending-info {
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .pending-avatar {
            width: 40px;
            height: 40px;
            background: var(--warning);
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 700;
        }

        .pending-actions {
            display: flex;
            gap: 0.5rem;
        }

        /* ========== TABLES ========== */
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
            text-align: left;
        }

        td {
            padding: 1.2rem;
            border-bottom: 1px solid var(--gray-200);
            color: var(--gray-700);
        }

        tr:hover td {
            background-color: var(--accent-soft);
            transition: var(--transition);
        }

        tr:last-child td {
            border-bottom: none;
        }

        /* ========== FORM CONTROLS ========== */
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
            padding-right: 3rem;
        }

        /* ========== FILTER CONTROLS ========== */
        #statusFilter, #searchInput {
            border-radius: 40px;
            background: white;
            min-width: 200px;
        }

        #statusFilter {
            cursor: pointer;
        }

        /* ========== MODAL STYLES ========== */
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

        /* ========== TABS ========== */
        .tab-btn {
            padding: 0.8rem 1.5rem;
            background: none;
            border: none;
            border-bottom: 3px solid transparent;
            font-weight: 600;
            color: var(--gray-600);
            cursor: pointer;
            transition: var(--transition);
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .tab-btn.active {
            color: var(--accent);
            border-bottom-color: var(--accent);
        }

        .tab-btn:hover {
            color: var(--accent);
        }

        .tab-content {
            display: none;
        }

        .tab-content.active {
            display: block;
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

        @keyframes slideIn {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .alert-success { border-left-color: var(--success); background: var(--success-light); color: #0a3622; }
        .alert-danger { border-left-color: var(--danger); background: var(--danger-light); color: #5f1f1f; }
        .alert-info { border-left-color: var(--info); background: var(--info-light); color: #1e5f8e; }
        .alert-warning { border-left-color: var(--warning); background: var(--warning-light); color: #b45a1c; }

        /* ========== UTILITIES ========== */
        .mt-1 { margin-top: 0.5rem; }
        .mt-2 { margin-top: 1rem; }
        .mt-3 { margin-top: 1.5rem; }
        .mt-4 { margin-top: 2rem; }
        .mt-5 { margin-top: 2.5rem; }
        
        .flex { display: flex; }
        .flex-between { display: flex; align-items: center; justify-content: space-between; }
        .gap-1 { gap: 0.5rem; }
        .gap-2 { gap: 1rem; }
        .gap-3 { gap: 1.5rem; }

        /* ========== STAR RATING ========== */
        .rating-stars i {
            font-size: 2rem;
            color: #ccc;
            cursor: pointer;
            transition: color 0.2s, transform 0.2s;
        }
        .rating-stars i:hover {
            transform: scale(1.2);
        }
        .rating-stars i.active {
            color: #FFD700;
        }
    </style>
</head>
<body>

<?php
// Display messages
if (isset($success_message) && $success_message): ?>
    <div class="alert-modern alert-success">
        <i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($success_message); ?>
    </div>
<?php endif; ?>

<?php if (isset($error_message) && $error_message): ?>
    <div class="alert-modern alert-danger">
        <i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error_message); ?>
    </div>
<?php endif; ?>

<!-- ========== PAGE HEADER ========== -->
<div class="dashboard-header">
    <div class="greeting">
        <h1><i class="fas fa-chalkboard-teacher" style="color: var(--accent);"></i> Training Management</h1>
        <p>
            <i class="fas fa-shield-alt" style="color: var(--accent);"></i> 
            Create training programs with milestones, track progress, and evaluate employees
        </p>
    </div>
    <div class="date-badge">
        <i class="fas fa-calendar-day" style="color: var(--accent);"></i> 
        <?php echo date('l, F j, Y'); ?>
    </div>
</div>

<!-- ========== QUICK ACTIONS ========== -->
<div style="display: flex; gap: 1.2rem; margin: 2rem 0 2.5rem; flex-wrap: wrap;">
    <button class="btn btn-primary" onclick="openModal('addTrainingModal')">
        <i class="fas fa-plus-circle"></i> New Training Program
    </button>
    <button class="btn btn-outline" onclick="openModal('enrollEmployeeModal')">
        <i class="fas fa-user-plus"></i> Enroll Employee
    </button>
    <?php if ($selected_training_id > 0): ?>
    <button class="btn btn-outline" onclick="openModal('addMilestoneModal')">
        <i class="fas fa-tasks"></i> Add Milestone
    </button>
    <button class="btn btn-outline" onclick="openModal('editTrainingModal')">
        <i class="fas fa-edit"></i> Edit Program
    </button>
    <?php endif; ?>
</div>

<!-- ========== TRAINING PROGRAMS TABLE ========== -->
<div class="data-section">
    <div class="section-title">
        <h2><i class="fas fa-list-alt" style="color: var(--purple);"></i> Training Programs</h2>
        <div style="display: flex; gap: 10px;">
            <select id="statusFilter" class="form-control" style="width: auto;" onchange="filterTable()">
                <option value="all">All Status</option>
                <option value="upcoming">Upcoming</option>
                <option value="ongoing">Ongoing</option>
                <option value="completed">Completed</option>
            </select>
            <input type="text" id="searchInput" class="form-control" placeholder="Search programs..." style="width: 250px;" onkeyup="filterTable()">
        </div>
    </div>
    <div class="table-responsive">
        <table id="trainingTable">
            <thead>
                <tr>
                    <th>Program Name</th>
                    <th>Duration</th>
                    <th>Milestones</th>
                    <th>Enrolled</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($trainings_result && $trainings_result->num_rows > 0): ?>
                    <?php while($training = $trainings_result->fetch_assoc()): ?>
                        <?php
                        $status_class = 'info';
                        if ($training['status'] == 'ongoing') $status_class = 'success';
                        elseif ($training['status'] == 'completed') $status_class = 'purple';
                        ?>
                        <tr>
                            <td>
                                <span style="font-weight: 600;"><?php echo htmlspecialchars($training['program_name']); ?></span>
                                <div style="font-size: 0.75rem; color: var(--gray-500);"><?php echo substr(htmlspecialchars($training['description']), 0, 60) . '...'; ?></div>
                            </td>
                            <td>
                                <?php echo date('M d', strtotime($training['start_date'])); ?> - 
                                <?php echo date('M d, Y', strtotime($training['end_date'])); ?>
                            </td>
                            <td>
                                <span class="badge badge-info"><?php echo $training['total_milestones']; ?> tasks</span>
                            </td>
                            <td>
                                <span style="font-weight: 600;"><?php echo $training['enrolled']; ?></span>
                                <span style="color: var(--gray-500);">/ <?php echo $training['capacity']; ?></span>
                            </td>
                            <td>
                                <span class="badge badge-<?php echo $status_class; ?>">
                                    <?php echo ucfirst($training['status']); ?>
                                </span>
                            </td>
                            <td>
                                <div style="display: flex; gap: 8px;">
                                    <a href="?training_id=<?php echo $training['training_id']; ?>" class="btn btn-outline" style="padding: 0.4rem 1rem;" title="Manage Training">
                                        <i class="fas fa-cog"></i> Manage
                                    </a>
                                </div>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="6" style="text-align: center; color: var(--gray-500); padding: 3rem;">No training programs found. Click "New Training Program" to create one.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- ========== TRAINING DETAILS SECTION ========== -->
<?php if ($selected_training && is_array($selected_training)): ?>
<div class="data-section" style="margin-top: 2rem; border-left: 5px solid var(--accent);">
    <div class="section-title">
        <h2><i class="fas fa-info-circle" style="color: var(--accent);"></i> <?php echo htmlspecialchars($selected_training['program_name'] ?? 'Training Details'); ?></h2>
        <div style="display: flex; gap: 0.8rem;">
            <a href="?export_training=<?php echo $selected_training_id; ?>" class="btn btn-success">
                <i class="fas fa-download"></i> Export CSV
            </a>
            <a href="training.php" class="btn btn-outline"><i class="fas fa-times"></i> Close</a>
        </div>
    </div>
    
    <!-- Training Info Cards -->
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; margin-bottom: 2rem;">
        <div style="background: var(--gray-50); padding: 1rem; border-radius: 16px;">
            <div style="color: var(--gray-500); font-size: 0.8rem;">Duration</div>
            <div style="font-weight: 600;"><?php echo date('M d, Y', strtotime($selected_training['start_date'] ?? '')); ?> - <?php echo date('M d, Y', strtotime($selected_training['end_date'] ?? '')); ?></div>
        </div>
        <div style="background: var(--gray-50); padding: 1rem; border-radius: 16px;">
            <div style="color: var(--gray-500); font-size: 0.8rem;">Capacity</div>
            <div style="font-weight: 600;"><?php echo ($selected_training['enrolled_count'] ?? 0); ?>/<?php echo ($selected_training['capacity'] ?? 0); ?> enrolled</div>
        </div>
        <div style="background: var(--gray-50); padding: 1rem; border-radius: 16px;">
            <div style="color: var(--gray-500); font-size: 0.8rem;">Status</div>
            <div><span class="badge badge-<?php echo ($selected_training['status'] ?? '') == 'ongoing' ? 'success' : 'info'; ?>"><?php echo ucfirst($selected_training['status'] ?? 'N/A'); ?></span></div>
        </div>
    </div>

    <!-- Pending Enrollment Requests Section -->
    <?php if ($pending_enrollments && $pending_enrollments->num_rows > 0): ?>
    <div class="pending-card">
        <div class="pending-header">
            <i class="fas fa-clock"></i>
            <h3>Pending Enrollment Requests (<?php echo $pending_enrollments->num_rows; ?>)</h3>
        </div>
        <?php while($pending = $pending_enrollments->fetch_assoc()): 
            $avatar = strtoupper(substr($pending['first_name'] ?? '', 0, 1) . substr($pending['last_name'] ?? '', 0, 1));
        ?>
        <div class="pending-item">
            <div class="pending-info">
                <div class="pending-avatar"><?php echo $avatar ?: '?'; ?></div>
                <div>
                    <div style="font-weight: 600;"><?php echo htmlspecialchars(($pending['first_name'] ?? '') . ' ' . ($pending['last_name'] ?? '')); ?></div>
                    <div style="font-size: 0.8rem; color: var(--gray-500);"><?php echo htmlspecialchars($pending['email'] ?? ''); ?> • <?php echo htmlspecialchars($pending['department_name'] ?? 'No Dept'); ?></div>
                    <div style="font-size: 0.75rem; color: var(--gray-500);">Requested: <?php echo isset($pending['enrollment_date']) ? date('M d, Y', strtotime($pending['enrollment_date'])) : 'N/A'; ?></div>
                </div>
            </div>
            <div class="pending-actions">
                <form method="POST" style="display: inline;" onsubmit="return confirm('Approve this enrollment request?')">
                    <input type="hidden" name="enrollment_id" value="<?php echo $pending['enrollment_id'] ?? 0; ?>">
                    <input type="hidden" name="action" value="approve">
                    <button type="submit" name="process_enrollment" class="btn btn-success" style="padding: 0.4rem 1rem;">
                        <i class="fas fa-check"></i> Approve
                    </button>
                </form>
                <form method="POST" style="display: inline;" onsubmit="return confirm('Reject this enrollment request?')">
                    <input type="hidden" name="enrollment_id" value="<?php echo $pending['enrollment_id'] ?? 0; ?>">
                    <input type="hidden" name="action" value="reject">
                    <button type="submit" name="process_enrollment" class="btn btn-danger" style="padding: 0.4rem 1rem;">
                        <i class="fas fa-times"></i> Reject
                    </button>
                </form>
            </div>
        </div>
        <?php endwhile; ?>
    </div>
    <?php endif; ?>
    
    <!-- Tabs: Milestones, Enrolled Employees, Evaluations -->
    <div style="display: flex; gap: 1rem; border-bottom: 2px solid var(--gray-200); margin-bottom: 2rem; flex-wrap: wrap;">
        <button class="tab-btn active" onclick="switchTab('milestones')" id="tab-milestones-btn">
            <i class="fas fa-tasks"></i> Milestones (<?php echo $milestones_list ? $milestones_list->num_rows : 0; ?>)
        </button>
        <button class="tab-btn" onclick="switchTab('employees')" id="tab-employees-btn">
            <i class="fas fa-users"></i> Enrolled Employees
        </button>
        <button class="tab-btn" onclick="switchTab('evaluations')" id="tab-evaluations-btn">
            <i class="fas fa-star"></i> Evaluations
        </button>
    </div>
    
    <!-- Milestones Tab -->
    <div id="milestones-tab" class="tab-content" style="display: block;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.5rem;">
            <h3 style="font-size: 1.2rem;">Training Milestones</h3>
            <button class="btn btn-primary" onclick="openModal('addMilestoneModal')">
                <i class="fas fa-plus"></i> Add Milestone
            </button>
        </div>
        
        <?php if ($milestones_list && $milestones_list->num_rows > 0): ?>
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>Order</th>
                            <th>Milestone Title</th>
                            <th>Required</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while($milestone = $milestones_list->fetch_assoc()): ?>
                        <tr>
                            <td>#<?php echo $milestone['milestone_order'] ?? 0; ?></td>
                            <td>
                                <span style="font-weight: 600;"><?php echo htmlspecialchars($milestone['milestone_title'] ?? ''); ?></span>
                            </td>
                            <td>
                                <?php if (!empty($milestone['is_required'])): ?>
                                    <span class="badge badge-success">Required</span>
                                <?php else: ?>
                                    <span class="badge badge-info">Optional</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div style="display:flex; gap:8px; flex-wrap:wrap;">
                                    <button type="button"
                                        class="btn btn-outline"
                                        style="padding: 0.3rem 0.8rem;"
                                        onclick="openEditMilestoneModal(<?php echo htmlspecialchars(json_encode($milestone)); ?>)">
                                        <i class="fas fa-edit"></i> Edit
                                    </button>

                                    <form method="POST"
                                          style="display:inline;"
                                          onsubmit="return confirm('Delete this milestone? This will delete its progress records too.');">
                                        
                                        <input type="hidden" name="training_id" value="<?php echo $selected_training_id; ?>">
                                        <input type="hidden" name="milestone_id" value="<?php echo $milestone['milestone_id'] ?? 0; ?>">
                                        
                                        <button type="submit"
                                                name="delete_milestone"
                                                class="btn btn-outline"
                                                style="padding: 0.3rem 0.8rem; border-color: var(--danger); color: var(--danger);">
                                            <i class="fas fa-trash"></i> Delete
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div style="text-align: center; padding: 3rem; background: var(--gray-50); border-radius: 24px;">
                <i class="fas fa-tasks" style="font-size: 3rem; color: var(--gray-400); margin-bottom: 1rem;"></i>
                <p>No milestones defined for this training yet.</p>
                <p style="color: var(--gray-500); font-size: 0.9rem; margin-top: 0.5rem;">Add milestones to track employee progress effectively.</p>
            </div>
        <?php endif; ?>
    </div>

    <!-- Employees Tab (Enrolled) -->
    <div id="employees-tab" class="tab-content" style="display: none;">
        <h3 style="font-size: 1.2rem; margin-bottom: 1.5rem;">Enrolled Employees</h3>
        
        <?php if ($enrolled_employees && $enrolled_employees->num_rows > 0): ?>
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>Employee</th>
                            <th>Department</th>
                            <th>Progress</th>
                            <th>Completed</th>
                            <th>Status</th>
                            <th>Evaluation</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while($emp = $enrolled_employees->fetch_assoc()): 
                            $has_evaluation = isset($emp['final_rating']) && $emp['final_rating'] !== null;
                        ?>
                        <tr>
                            <td>
                                <span style="font-weight: 600;"><?php echo htmlspecialchars(($emp['first_name'] ?? '') . ' ' . ($emp['last_name'] ?? '')); ?></span>
                                <div style="font-size: 0.75rem; color: var(--gray-500);"><?php echo htmlspecialchars($emp['email'] ?? ''); ?></div>
                            </td>
                            <td><?php echo htmlspecialchars($emp['department_name'] ?? 'N/A'); ?></td>
                            <td>
                                <div style="display: flex; align-items: center; gap: 8px;">
                                    <div style="width: 100px; height: 8px; background: var(--gray-200); border-radius: 10px; overflow: hidden;">
                                        <div style="width: <?php echo $emp['avg_completion'] ?? 0; ?>%; height: 100%; background: var(--accent);"></div>
                                    </div>
                                    <span><?php echo round($emp['avg_completion'] ?? 0); ?>%</span>
                                </div>
                            </td>
                            <td>
                                <span style="font-weight: 600;"><?php echo $emp['completed_milestones'] ?? 0; ?></span>
                                <span style="color: var(--gray-500);">/ <?php echo $emp['total_milestones'] ?? 0; ?></span>
                            </td>
                            <td>
                                <span class="badge badge-<?php echo ($emp['enrollment_status'] ?? '') == 'approved' ? 'success' : 'purple'; ?>">
                                    <?php echo ucfirst($emp['enrollment_status'] ?? 'N/A'); ?>
                                </span>
                            </td>
                            <td>
                                <?php if ($has_evaluation): ?>
                                    <span class="badge badge-success">
                                        <i class="fas fa-star"></i> <?php echo $emp['final_rating']; ?>/5
                                    </span>
                                <?php else: ?>
                                    <span class="badge badge-warning">Not evaluated</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                                    <a href="?track_employee=<?php echo $selected_training_id; ?>&employee_id=<?php echo $emp['employee_id'] ?? 0; ?>" class="btn btn-outline" style="padding: 0.4rem 1rem;">
                                        <i class="fas fa-chart-line"></i> Track
                                    </a>
                                    <?php if (!$has_evaluation): ?>
                                        <button class="btn btn-primary" style="padding: 0.4rem 1rem;" onclick="openEvaluationModal(<?php echo htmlspecialchars(json_encode($emp)); ?>, <?php echo $selected_training_id; ?>)">
                                            <i class="fas fa-star"></i> Evaluate
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div style="text-align: center; padding: 3rem; background: var(--gray-50); border-radius: 24px;">
                <i class="fas fa-user-slash" style="font-size: 3rem; color: var(--gray-400); margin-bottom: 1rem;"></i>
                <p>No employees enrolled in this training yet.</p>
                <button class="btn btn-primary" style="margin-top: 1rem;" onclick="openModal('enrollEmployeeModal')">
                    <i class="fas fa-user-plus"></i> Enroll Employees
                </button>
            </div>
        <?php endif; ?>
    </div>
    
    <!-- Evaluations Tab -->
    <div id="evaluations-tab" class="tab-content" style="display: none;">
        <h3 style="font-size: 1.2rem; margin-bottom: 1.5rem;">Employee Evaluations</h3>
        
        <?php if ($enrolled_employees && $enrolled_employees->num_rows > 0): 
            $enrolled_employees->data_seek(0);
            $has_any_evaluation = false;
        ?>
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>Employee</th>
                            <th>Rating</th>
                            <th>Score</th>
                            <th>Status</th>
                            <th>Evaluated Date</th>
                            <th>Notes</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while($emp = $enrolled_employees->fetch_assoc()): 
                            if (!empty($emp['final_rating'])) {
                                $has_any_evaluation = true;
                                $status_class = 'info';
                                if (($emp['final_status'] ?? '') == 'excellent') $status_class = 'success';
                                elseif (($emp['final_status'] ?? '') == 'good') $status_class = 'info';
                                elseif (($emp['final_status'] ?? '') == 'average') $status_class = 'warning';
                                elseif (($emp['final_status'] ?? '') == 'poor' || ($emp['final_status'] ?? '') == 'needs_improvement') $status_class = 'danger';
                        ?>
                        <tr>
                            <td>
                                <span style="font-weight: 600;"><?php echo htmlspecialchars(($emp['first_name'] ?? '') . ' ' . ($emp['last_name'] ?? '')); ?></span>
                            </td>
                            <td>
                                <?php for ($i = 1; $i <= 5; $i++): ?>
                                    <i class="fas fa-star" style="color: <?php echo $i <= ($emp['final_rating'] ?? 0) ? '#FFD700' : '#ccc'; ?>;"></i>
                                <?php endfor; ?>
                            </td>
                            <td><?php echo isset($emp['final_score']) ? $emp['final_score'] . '%' : '-'; ?></td>
                            <td>
                                <span class="badge badge-<?php echo $status_class; ?>">
                                    <?php echo ucfirst(str_replace('_', ' ', $emp['final_status'] ?? 'N/A')); ?>
                                </span>
                            </td>
                            <td><?php echo !empty($emp['evaluated_date']) ? date('M d, Y', strtotime($emp['evaluated_date'])) : '-'; ?></td>
                            <td><?php echo htmlspecialchars(substr($emp['final_notes'] ?? '', 0, 50)) . (strlen($emp['final_notes'] ?? '') > 50 ? '...' : ''); ?></td>
                        </tr>
                        <?php 
                            }
                        endwhile; 
                        ?>
                        <?php if (!$has_any_evaluation): ?>
                        <tr>
                            <td colspan="6" style="text-align: center; padding: 2rem;">No evaluations completed yet.</td>
                        </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div style="text-align: center; padding: 3rem; background: var(--gray-50); border-radius: 24px;">
                <i class="fas fa-star" style="font-size: 3rem; color: var(--gray-400); margin-bottom: 1rem;"></i>
                <p>No enrolled employees to evaluate.</p>
            </div>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<!-- ========== EMPLOYEE MILESTONE TRACKING ========== -->
<?php if ($employee_milestones && $employee_milestones->num_rows > 0 && $employee_info): ?>
<div class="data-section" style="margin-top: 2rem; border-left: 5px solid var(--success);">
    <div class="section-title">
        <h2><i class="fas fa-user-graduate" style="color: var(--success);"></i> Tracking: <?php echo htmlspecialchars(($employee_info['first_name'] ?? '') . ' ' . ($employee_info['last_name'] ?? '')); ?></h2>
        <div>
            <a href="?training_id=<?php echo $selected_training_id_for_employee; ?>" class="btn btn-outline"><i class="fas fa-arrow-left"></i> Back to Training</a>
        </div>
    </div>
    
    <!-- Employee Summary Card -->
    <div style="background: var(--gray-50); padding: 1.5rem; border-radius: 24px; margin-bottom: 2rem;">
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem;">
            <div>
                <div style="color: var(--gray-500); font-size: 0.8rem;">Email</div>
                <div style="font-weight: 500;"><?php echo htmlspecialchars($employee_info['email'] ?? ''); ?></div>
            </div>
            <div>
                <div style="color: var(--gray-500); font-size: 0.8rem;">Overall Progress</div>
                <?php
                $total_percentage = 0;
                $count = 0;
                $employee_milestones->data_seek(0);
                while($m = $employee_milestones->fetch_assoc()) {
                    $total_percentage += $m['completion_percentage'] ?? 0;
                    $count++;
                }
                $avg_percentage = $count > 0 ? round($total_percentage / $count) : 0;
                $employee_milestones->data_seek(0);
                ?>
                <div style="display: flex; align-items: center; gap: 10px;">
                    <div style="width: 150px; height: 10px; background: var(--gray-200); border-radius: 10px; overflow: hidden;">
                        <div style="width: <?php echo $avg_percentage; ?>%; height: 100%; background: <?php echo $avg_percentage == 100 ? 'var(--success)' : 'var(--accent)'; ?>;"></div>
                    </div>
                    <span style="font-weight: 700;"><?php echo $avg_percentage; ?>%</span>
                </div>
            </div>
            <?php if ($enrollment_for_employee && !empty($enrollment_for_employee['final_rating'])): ?>
            <div>
                <div style="color: var(--gray-500); font-size: 0.8rem;">Final Evaluation</div>
                <div style="display: flex; align-items: center; gap: 8px;">
                    <?php for ($i = 1; $i <= 5; $i++): ?>
                        <i class="fas fa-star" style="color: <?php echo $i <= ($enrollment_for_employee['final_rating'] ?? 0) ? '#FFD700' : '#ccc'; ?>;"></i>
                    <?php endfor; ?>
                    <span class="badge badge-success"><?php echo ($enrollment_for_employee['final_score'] ?? '') . '%'; ?></span>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>
    
    <h3 style="font-size: 1.2rem; margin-bottom: 1.5rem;">Milestone Progress</h3>
    
    <form method="POST" id="bulkUpdateForm">
        <input type="hidden" name="training_id" value="<?php echo $selected_training_id_for_employee; ?>">
        <input type="hidden" name="bulk_employee_id" value="<?php echo $selected_employee_id; ?>">
        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Milestone</th>
                        <th>Status</th>
                        <th>Completion %</th>
                        <th>Score</th>
                        <th>Performance</th>
                        <th>Last Updated</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while($milestone = $employee_milestones->fetch_assoc()): 
                        $status_class = 'warning';
                        $status_text = 'Not Started';
                        if (($milestone['completion_percentage'] ?? 0) == 100) {
                            $status_class = 'success';
                            $status_text = 'Completed';
                        } elseif (($milestone['completion_percentage'] ?? 0) > 0) {
                            $status_class = 'info';
                            $status_text = 'In Progress';
                        }
                        
                        $perf_class = 'info';
                        if (($milestone['performance_status'] ?? '') == 'excellent') $perf_class = 'success';
                        elseif (($milestone['performance_status'] ?? '') == 'good') $perf_class = 'info';
                        elseif (($milestone['performance_status'] ?? '') == 'average') $perf_class = 'warning';
                        elseif (($milestone['performance_status'] ?? '') == 'needs_improvement' || ($milestone['performance_status'] ?? '') == 'poor') $perf_class = 'danger';
                    ?>
                    <tr>
                        <td>#<?php echo $milestone['milestone_order'] ?? 0; ?></td>
                        <td>
                            <span style="font-weight: 600;"><?php echo htmlspecialchars($milestone['milestone_title'] ?? ''); ?></span>
                            <?php if (!empty($milestone['is_required'])): ?>
                                <span class="badge badge-success" style="margin-left: 8px;">Required</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <span class="badge badge-<?php echo $status_class; ?>"><?php echo $status_text; ?></span>
                        </td>
                        <td>
                            <div style="display: flex; align-items: center; gap: 8px;">
                                <div style="width: 60px; height: 6px; background: var(--gray-200); border-radius: 10px; overflow: hidden;">
                                    <div style="width: <?php echo $milestone['completion_percentage'] ?? 0; ?>%; height: 100%; background: <?php echo ($milestone['completion_percentage'] ?? 0) == 100 ? 'var(--success)' : 'var(--accent)'; ?>;"></div>
                                </div>
                                <span><?php echo $milestone['completion_percentage'] ?? 0; ?>%</span>
                            </div>
                        </td>
                        <td><?php echo isset($milestone['score']) && $milestone['score'] !== null ? $milestone['score'] : '-'; ?></td>
                        <td>
                            <?php if (!empty($milestone['performance_status'])): ?>
                                <span class="badge badge-<?php echo $perf_class; ?>">
                                    <?php echo ucfirst(str_replace('_', ' ', $milestone['performance_status'])); ?>
                                </span>
                            <?php else: ?>
                                <span class="badge badge-info">Not Rated</span>
                            <?php endif; ?>
                        </td>
                        <td><?php echo !empty($milestone['last_updated']) ? date('M d, H:i', strtotime($milestone['last_updated'])) : '-'; ?></td>
                        <td>
                            <button type="button" class="btn btn-outline" style="padding: 0.4rem 1rem;" onclick="openProgressModal(<?php echo htmlspecialchars(json_encode($milestone)); ?>)">
                                <i class="fas fa-edit"></i> Update
                            </button>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </form>
</div>
<?php endif; ?>

<!-- ========== MODALS ========== -->

<!-- Add Training Modal -->
<div class="modal" id="addTrainingModal">
    <div class="modal-card" style="max-width: 700px;">
        <div class="modal-header" style="background: linear-gradient(145deg, #7b4b9a, #5a3a72);">
            <h3><i class="fas fa-plus-circle"></i> New Training Program</h3>
            <button class="close-modal" onclick="closeModal('addTrainingModal')">&times;</button>
        </div>
        <form method="POST" id="trainingForm">
            <div class="modal-body">
                <div class="form-group">
                    <label>Program Name <span style="color: var(--danger);">*</span></label>
                    <input type="text" name="program_name" class="form-control" required>
                </div>
                <div class="form-group">
                    <label>Description</label>
                    <textarea name="description" class="form-control" rows="3"></textarea>
                </div>
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem;">
                    <div class="form-group">
                        <label>Start Date <span style="color: var(--danger);">*</span></label>
                        <input type="date" name="start_date" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label>End Date <span style="color: var(--danger);">*</span></label>
                        <input type="date" name="end_date" class="form-control" required>
                    </div>
                </div>
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem;">
                    <div class="form-group">
                        <label>Capacity <span style="color: var(--danger);">*</span></label>
                        <input type="number" name="capacity" class="form-control" min="1" required>
                    </div>
                    <div class="form-group">
                        <label>Status</label>
                        <select name="status" class="form-control">
                            <option value="upcoming">Upcoming</option>
                            <option value="ongoing">Ongoing</option>
                            <option value="completed">Completed</option>
                        </select>
                    </div>
                </div>
                <div class="form-group">
                    <label>Prerequisites</label>
                    <textarea name="prerequisites" class="form-control" rows="2" placeholder="List any prerequisites..."></textarea>
                </div>
                
                <!-- Milestones Section -->
                <div style="margin-top: 2rem;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem;">
                        <label style="font-weight: 600; font-size: 1rem;">Training Milestones</label>
                        <button type="button" class="btn btn-outline" onclick="addMilestoneField()">
                            <i class="fas fa-plus"></i> Add Milestone
                        </button>
                    </div>
                    <div id="milestones-container">
                        <div class="milestone-row" style="display: flex; gap: 10px; margin-bottom: 10px;">
                            <input type="text" name="milestones[0][title]" class="form-control" placeholder="e.g., Complete Module 1" style="flex: 1;">
                            <label style="display: flex; align-items: center; gap: 5px;">
                                <input type="checkbox" name="milestones[0][is_required]" value="1" checked> Required
                            </label>
                        </div>
                    </div>
                    <small style="color: var(--gray-500);">Define the key milestones/tasks for this training program</small>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('addTrainingModal')">Cancel</button>
                <button type="submit" name="add_training" class="btn btn-primary">Create Program</button>
            </div>
        </form>
    </div>
</div>

<!-- Edit Milestone Modal -->
<div class="modal" id="editMilestoneModal">
    <div class="modal-card">
        <div class="modal-header" style="background: linear-gradient(145deg, #2c7da0, #1e5f8e);">
            <h3><i class="fas fa-edit"></i> Edit Milestone</h3>
            <button class="close-modal" onclick="closeModal('editMilestoneModal')">&times;</button>
        </div>

        <form method="POST" id="editMilestoneForm">
            <input type="hidden" name="training_id" value="<?php echo $selected_training_id; ?>">
            <input type="hidden" name="milestone_id" id="edit_milestone_id">

            <div class="modal-body">
                <div class="form-group">
                    <label>Milestone Title</label>
                    <input type="text" name="milestone_title" id="edit_milestone_title" class="form-control" required>
                </div>

                <div class="form-group">
                    <label>Order</label>
                    <input type="number" name="milestone_order" id="edit_milestone_order" class="form-control" min="1" required>
                </div>

                <div class="form-group">
                    <label style="display:flex; align-items:center; gap:10px;">
                        <input type="checkbox" name="is_required" id="edit_is_required" value="1">
                        Required
                    </label>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('editMilestoneModal')">Cancel</button>
                <button type="submit" name="edit_milestone" class="btn btn-primary">Save</button>
            </div>
        </form>
    </div>
</div>

<!-- Edit Training Modal -->
<div class="modal" id="editTrainingModal">
    <div class="modal-card" style="max-width: 700px;">
        <div class="modal-header" style="background: linear-gradient(145deg, #2c7da0, #1e5f8e);">
            <h3><i class="fas fa-edit"></i> Edit Training Program</h3>
            <button class="close-modal" onclick="closeModal('editTrainingModal')">&times;</button>
        </div>
        <form method="POST">
            <input type="hidden" name="training_id" value="<?php echo $selected_training_id; ?>">
            <div class="modal-body">
                <div class="form-group">
                    <label>Program Name <span style="color: var(--danger);">*</span></label>
                    <input type="text" name="program_name" class="form-control" required value="<?php echo htmlspecialchars($selected_training['program_name'] ?? ''); ?>">
                </div>
                <div class="form-group">
                    <label>Description</label>
                    <textarea name="description" class="form-control" rows="3"><?php echo htmlspecialchars($selected_training['description'] ?? ''); ?></textarea>
                </div>
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem;">
                    <div class="form-group">
                        <label>Start Date <span style="color: var(--danger);">*</span></label>
                        <input type="date" name="start_date" class="form-control" required value="<?php echo htmlspecialchars($selected_training['start_date'] ?? ''); ?>">
                    </div>
                    <div class="form-group">
                        <label>End Date <span style="color: var(--danger);">*</span></label>
                        <input type="date" name="end_date" class="form-control" required value="<?php echo htmlspecialchars($selected_training['end_date'] ?? ''); ?>">
                    </div>
                </div>
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem;">
                    <div class="form-group">
                        <label>Capacity <span style="color: var(--danger);">*</span></label>
                        <input type="number" name="capacity" class="form-control" min="1" required value="<?php echo htmlspecialchars($selected_training['capacity'] ?? ''); ?>">
                    </div>
                    <div class="form-group">
                        <label>Status</label>
                        <select name="status" class="form-control">
                            <option value="upcoming" <?php echo ($selected_training['status'] ?? '') == 'upcoming' ? 'selected' : ''; ?>>Upcoming</option>
                            <option value="ongoing" <?php echo ($selected_training['status'] ?? '') == 'ongoing' ? 'selected' : ''; ?>>Ongoing</option>
                            <option value="completed" <?php echo ($selected_training['status'] ?? '') == 'completed' ? 'selected' : ''; ?>>Completed</option>
                        </select>
                    </div>
                </div>
                <div class="form-group">
                    <label>Prerequisites</label>
                    <textarea name="prerequisites" class="form-control" rows="2"><?php echo htmlspecialchars($selected_training['prerequisites'] ?? ''); ?></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('editTrainingModal')">Cancel</button>
                <button type="submit" name="edit_training" class="btn btn-primary">Update Program</button>
            </div>
        </form>
    </div>
</div>

<!-- Add Milestone Modal -->
<div class="modal" id="addMilestoneModal">
    <div class="modal-card">
        <div class="modal-header" style="background: linear-gradient(145deg, #2c7da0, #1e5f8e);">
            <h3><i class="fas fa-tasks"></i> Add Milestone</h3>
            <button class="close-modal" onclick="closeModal('addMilestoneModal')">&times;</button>
        </div>
        <form method="POST">
            <input type="hidden" name="training_id" value="<?php echo $selected_training_id; ?>">
            <div class="modal-body">
                <div class="form-group">
                    <label>Milestone Title <span style="color: var(--danger);">*</span></label>
                    <input type="text" name="milestone_title" class="form-control" placeholder="e.g., Complete Final Project" required>
                </div>
                <div class="form-group">
                    <label style="display: flex; align-items: center; gap: 10px;">
                        <input type="checkbox" name="is_required" value="1" checked> This milestone is required
                    </label>
                </div>
                <div class="alert-info" style="background: var(--info-light); padding: 1rem; border-radius: 16px;">
                    <i class="fas fa-info-circle"></i> 
                    This milestone will be automatically assigned to all enrolled employees.
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('addMilestoneModal')">Cancel</button>
                <button type="submit" name="add_milestone" class="btn btn-primary">Add Milestone</button>
            </div>
        </form>
    </div>
</div>

<!-- Enroll Employee Modal -->
<div class="modal" id="enrollEmployeeModal">
    <div class="modal-card">
        <div class="modal-header" style="background: linear-gradient(145deg, #1f8b4c, #0f5e31);">
            <h3><i class="fas fa-user-plus"></i> Enroll Employee</h3>
            <button class="close-modal" onclick="closeModal('enrollEmployeeModal')">&times;</button>
        </div>
        <form method="POST">
            <div class="modal-body">
                <div class="form-group">
                    <label>Select Employee</label>
                    <select name="employee_id" class="form-control" required>
                        <option value="">-- Choose Employee --</option>
                        <?php 
                        if ($employees_result && $employees_result->num_rows > 0) {
                            $employees_result->data_seek(0);
                            while($emp = $employees_result->fetch_assoc()): 
                        ?>
                            <option value="<?php echo $emp['employee_id']; ?>">
                                <?php echo htmlspecialchars($emp['first_name'] . ' ' . $emp['last_name'] . ' - ' . $emp['email']); ?>
                            </option>
                        <?php 
                            endwhile;
                        } 
                        ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Select Training Program</label>
                    <select name="training_id" class="form-control" required>
                        <option value="">-- Choose Training --</option>
                        <?php 
                        $trainings_for_enroll = $conn->query("SELECT training_id, program_name, status, capacity, enrolled_count FROM TRAINING_PROGRAM WHERE status IN ('upcoming', 'ongoing') ORDER BY start_date");
                        if ($trainings_for_enroll && $trainings_for_enroll->num_rows > 0) {
                            while($tr = $trainings_for_enroll->fetch_assoc()): 
                                $spots_left = $tr['capacity'] - $tr['enrolled_count'];
                        ?>
                            <option value="<?php echo $tr['training_id']; ?>" <?php echo ($spots_left <= 0) ? 'disabled' : ''; ?>>
                                <?php echo htmlspecialchars($tr['program_name']); ?> 
                                (<?php echo ucfirst($tr['status']); ?> | <?php echo $spots_left; ?> spots left)
                            </option>
                        <?php 
                            endwhile;
                        } 
                        ?>
                    </select>
                </div>
                <div class="alert-info" style="background: var(--info-light); padding: 1rem; border-radius: 16px;">
                    <i class="fas fa-info-circle"></i> 
                    All milestones for this training will be automatically assigned to the employee.
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('enrollEmployeeModal')">Cancel</button>
                <button type="submit" name="enroll_employee" class="btn btn-primary">Enroll Employee</button>
            </div>
        </form>
    </div>
</div>

<!-- Update Progress Modal -->
<div class="modal" id="updateProgressModal">
    <div class="modal-card">
        <div class="modal-header" style="background: linear-gradient(145deg, #e68a2e, #b45a1c);">
            <h3><i class="fas fa-edit"></i> Update Milestone Progress</h3>
            <button class="close-modal" onclick="closeModal('updateProgressModal')">&times;</button>
        </div>
        <form method="POST" id="progressForm">
            <div class="modal-body">
                <input type="hidden" name="progress_id" id="progress_id">
                
                <div style="background: var(--gray-50); padding: 1rem; border-radius: 16px; margin-bottom: 1.5rem;">
                    <div style="font-weight: 700; font-size: 1.1rem;" id="milestone_title_display"></div>
                </div>

                <div class="form-group">
                    <label>Completion Percentage <span style="color: var(--danger);">*</span></label>
                    <input type="range" name="completion_percentage" id="completion_percentage_range" class="form-control" min="0" max="100" step="5" value="0" oninput="updatePercentageValue(this.value)">
                    <div style="display: flex; justify-content: space-between; margin-top: 5px;">
                        <span>0%</span>
                        <input type="number" name="completion_percentage_input" id="completion_percentage_input" class="form-control" style="width: 80px; text-align: center;" min="0" max="100" step="1" value="0" oninput="updatePercentageRange(this.value)">
                        <span>100%</span>
                    </div>
                </div>

                <div class="form-group">
                    <label>Score (0-100)</label>
                    <input type="number" name="score" id="score" class="form-control" min="0" max="100" step="0.1">
                </div>

                <div class="form-group">
                    <label>Performance Status</label>
                    <select name="performance_status" id="performance_status" class="form-control">
                        <option value="average">Average</option>
                        <option value="good">Good</option>
                        <option value="excellent">Excellent</option>
                        <option value="needs_improvement">Needs Improvement</option>
                        <option value="poor">Poor</option>
                    </select>
                </div>

                <div class="form-group">
                    <label>Notes / Feedback</label>
                    <textarea name="notes" id="notes" class="form-control" rows="3" placeholder="Add any feedback or notes about this milestone..."></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('updateProgressModal')">Cancel</button>
                <button type="submit" name="update_progress" class="btn btn-primary">Update Progress</button>
            </div>
        </form>
    </div>
</div>

<!-- Evaluate Employee Modal -->
<div class="modal" id="evaluateEmployeeModal">
    <div class="modal-card">
        <div class="modal-header" style="background: linear-gradient(145deg, #1f8b4c, #0f5e31);">
            <h3><i class="fas fa-star"></i> Evaluate Employee</h3>
            <button class="close-modal" onclick="closeModal('evaluateEmployeeModal')">&times;</button>
        </div>
        <form method="POST" id="evaluateForm">
            <input type="hidden" name="enrollment_id" id="eval_enrollment_id">
            <input type="hidden" name="employee_id" id="eval_employee_id">
            <input type="hidden" name="training_id" id="eval_training_id">
            <div class="modal-body">
                <div style="background: var(--gray-50); padding: 1.5rem; border-radius: 24px; margin-bottom: 1.5rem;">
                    <div style="font-size: 1.2rem; font-weight: 700;" id="eval_employee_name"></div>
                    <div style="color: var(--gray-500);" id="eval_training_name"><?php echo $selected_training ? htmlspecialchars($selected_training['program_name'] ?? '') : ''; ?></div>
                </div>

                <div class="form-group">
                    <label>Rating (1-5 Stars)</label>
                    <div class="rating-stars" style="display: flex; gap: 10px; font-size: 2rem; margin-bottom: 0.5rem;">
                        <i class="fas fa-star" onclick="setRating(1)" id="star1"></i>
                        <i class="fas fa-star" onclick="setRating(2)" id="star2"></i>
                        <i class="fas fa-star" onclick="setRating(3)" id="star3"></i>
                        <i class="fas fa-star" onclick="setRating(4)" id="star4"></i>
                        <i class="fas fa-star" onclick="setRating(5)" id="star5"></i>
                    </div>
                    <input type="hidden" name="final_rating" id="final_rating" value="3">
                </div>

                <div class="form-group">
                    <label>Final Score (%)</label>
                    <input type="number" name="final_score" id="final_score" class="form-control" min="0" max="100" step="0.1">
                </div>

                <div class="form-group">
                    <label>Performance Status</label>
                    <select name="final_status" id="final_status" class="form-control">
                        <option value="excellent">Excellent</option>
                        <option value="good">Good</option>
                        <option value="average" selected>Average</option>
                        <option value="needs_improvement">Needs Improvement</option>
                        <option value="poor">Poor</option>
                    </select>
                </div>

                <div class="form-group">
                    <label>Notes / Feedback</label>
                    <textarea name="final_notes" id="final_notes" class="form-control" rows="3" placeholder="Provide final feedback..."></textarea>
                </div>

                <div class="alert-info" style="background: var(--info-light); padding: 1rem; border-radius: 16px;">
                    <i class="fas fa-info-circle"></i> 
                    This will mark the training as completed for this employee.
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('evaluateEmployeeModal')">Cancel</button>
                <button type="submit" name="evaluate_employee" class="btn btn-primary">Save Evaluation</button>
            </div>
        </form>
    </div>
</div>

<!-- ========== JAVASCRIPT ========== -->
<script>
let milestoneCounter = 1;

function addMilestoneField() {
    const container = document.getElementById('milestones-container');
    const newRow = document.createElement('div');
    newRow.className = 'milestone-row';
    newRow.style.display = 'flex';
    newRow.style.gap = '10px';
    newRow.style.marginBottom = '10px';
    newRow.innerHTML = `
        <input type="text" name="milestones[${milestoneCounter}][title]" class="form-control" placeholder="e.g., Complete Module ${milestoneCounter + 1}" style="flex: 1;">
        <label style="display: flex; align-items: center; gap: 5px;">
            <input type="checkbox" name="milestones[${milestoneCounter}][is_required]" value="1" checked> Required
        </label>
        <button type="button" class="btn btn-outline" style="padding: 0.5rem 1rem;" onclick="this.parentElement.remove()">
            <i class="fas fa-times"></i>
        </button>
    `;
    container.appendChild(newRow);
    milestoneCounter++;
}

// Tab switching
function switchTab(tabName) {
    const tabs = document.querySelectorAll('.tab-content');
    const buttons = document.querySelectorAll('.tab-btn');
    
    tabs.forEach(tab => tab.style.display = 'none');
    buttons.forEach(btn => btn.classList.remove('active'));
    
    document.getElementById(tabName + '-tab').style.display = 'block';
    document.getElementById('tab-' + tabName + '-btn').classList.add('active');
}

// Modal functions
function openModal(modalId) {
    document.getElementById(modalId).style.display = 'flex';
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

// Progress modal
function openProgressModal(milestoneData) {
    document.getElementById('progress_id').value = milestoneData.progress_id || '';
    document.getElementById('milestone_title_display').innerText = milestoneData.milestone_title || 'Update Milestone';
    document.getElementById('completion_percentage_range').value = milestoneData.completion_percentage || 0;
    document.getElementById('completion_percentage_input').value = milestoneData.completion_percentage || 0;
    document.getElementById('score').value = milestoneData.score || '';
    document.getElementById('performance_status').value = milestoneData.performance_status || 'average';
    document.getElementById('notes').value = milestoneData.notes || '';
    
    openModal('updateProgressModal');
}

function updatePercentageValue(val) {
    document.getElementById('completion_percentage_input').value = val;
}

function updatePercentageRange(val) {
    document.getElementById('completion_percentage_range').value = val;
}

// Evaluation modal
function openEvaluationModal(employee, trainingId) {
    document.getElementById('eval_enrollment_id').value = employee.enrollment_id || '';
    document.getElementById('eval_employee_id').value = employee.employee_id || '';
    document.getElementById('eval_training_id').value = trainingId || '';
    document.getElementById('eval_employee_name').innerText = (employee.first_name || '') + ' ' + (employee.last_name || '');
    
    // Reset rating stars
    setRating(3);
    document.getElementById('final_score').value = employee.avg_completion || '';
    
    openModal('evaluateEmployeeModal');
}

function setRating(rating) {
    document.getElementById('final_rating').value = rating;
    for (let i = 1; i <= 5; i++) {
        const star = document.getElementById('star' + i);
        if (star) {
            if (i <= rating) {
                star.style.color = '#FFD700';
                star.classList.add('active');
            } else {
                star.style.color = '#ccc';
                star.classList.remove('active');
            }
        }
    }
}

// Table filtering
function filterTable() {
    const statusFilter = document.getElementById('statusFilter').value.toLowerCase();
    const searchInput = document.getElementById('searchInput').value.toLowerCase();
    const table = document.getElementById('trainingTable');
    const rows = table.getElementsByTagName('tbody')[0].getElementsByTagName('tr');
    
    for (let row of rows) {
        let showRow = true;
        
        if (statusFilter !== 'all') {
            const statusCell = row.getElementsByTagName('td')[4];
            if (statusCell) {
                const statusText = statusCell.innerText.toLowerCase();
                if (!statusText.includes(statusFilter)) {
                    showRow = false;
                }
            }
        }
        
        if (showRow && searchInput !== '') {
            const programNameCell = row.getElementsByTagName('td')[0];
            if (programNameCell) {
                const programText = programNameCell.innerText.toLowerCase();
                if (!programText.includes(searchInput)) {
                    showRow = false;
                }
            }
        }
        
        row.style.display = showRow ? '' : 'none';
    }
}

// Auto dismiss alerts
setTimeout(() => {
    document.querySelectorAll('.alert-modern').forEach(el => {
        if (el) {
            el.style.transition = 'opacity 0.5s';
            el.style.opacity = '0';
            setTimeout(() => {
                if (el) el.style.display = 'none';
            }, 500);
        }
    });
}, 4000);

// Initialize star rating
document.addEventListener('DOMContentLoaded', function() {
     const params = new URLSearchParams(window.location.search);
    if (params.get('openAddTraining') === '1') {
        openModal('addTrainingModal');
    }
    setRating(3);
});

function openEditMilestoneModal(m) {
    document.getElementById('edit_milestone_id').value = m.milestone_id || '';
    document.getElementById('edit_milestone_title').value = m.milestone_title || '';
    document.getElementById('edit_milestone_order').value = m.milestone_order || 1;
    document.getElementById('edit_is_required').checked = (m.is_required == 1);

    openModal('editMilestoneModal');
}

// Add submit handler for edit milestone form
document.addEventListener('DOMContentLoaded', function() {
    const editForm = document.getElementById('editMilestoneForm');
    if (editForm) {
        editForm.addEventListener('submit', function(e) {
            e.preventDefault();
            
            const formData = new FormData(this);
            formData.append('edit_milestone', '1');

            fetch('training.php', {
                method: 'POST',
                body: formData
            })
            .then(res => res.text())
            .then(() => {
                closeModal('editMilestoneModal');
                location.reload();
            })
            .catch(err => {
                alert("Error updating milestone");
                console.error(err);
            });
        });
    }
});
</script>

</body>
</html>
<?php $conn->close(); ?>