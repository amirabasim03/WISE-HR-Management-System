<?php
// employee/my_certificates.php - Employee Certificates Management (with ability to upload external certificates)
require_once 'frame.php';

// Set current page for active state
$current_page = 'my_certificates.php';

// ========== HANDLE ADD CERTIFICATE ACTION (Employee uploads their own) ==========
$success_message = '';
$error_message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_add_certificate'])) {
    $employee_id = $_SESSION['employee_id'];
    $training_id = null;  // Employee certificates are NOT linked to any training
    $certificate_name = trim($_POST['certificate_name']);
    $issuing_organization = trim($_POST['issuing_organization']);
    $issue_date = $_POST['issue_date'];
    $expiry_date = !empty($_POST['expiry_date']) ? $_POST['expiry_date'] : null;
    
    // Handle file upload
    $file_path = null;
    if (isset($_FILES['certificate_file']) && $_FILES['certificate_file']['error'] === UPLOAD_ERR_OK) {
        $upload_dir = __DIR__ . '/../uploads/certificates/';
        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }
        $file_ext = pathinfo($_FILES['certificate_file']['name'], PATHINFO_EXTENSION);
        $file_name = 'cert_' . uniqid() . '.' . $file_ext;
        $full_path = $upload_dir . $file_name;
        if (move_uploaded_file($_FILES['certificate_file']['tmp_name'], $full_path)) {
            $file_path = '/wise/uploads/certificates/' . $file_name;
        } else {
            $error_message = "Failed to upload file.";
        }
    }
    
    // Generate unique verification code (not verified by default)
    $verification_code = 'CERT-' . strtoupper(uniqid());
    
    if (empty($error_message)) {
        $insert_sql = "INSERT INTO CERTIFICATE (employee_id, training_id, certificate_name, issuing_organization, issue_date, expiry_date, file_path, verification_code) 
                       VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
        $insert_stmt = $conn->prepare($insert_sql);
        $insert_stmt->bind_param("iissssss", $employee_id, $training_id, $certificate_name, $issuing_organization, $issue_date, $expiry_date, $file_path, $verification_code);
        if ($insert_stmt->execute()) {
            $success_message = "Certificate added successfully. It will be visible after admin verification.";
        } else {
            $error_message = "Error adding certificate: " . $conn->error;
        }
        $insert_stmt->close();
    }
}

// ========== FETCH CERTIFICATES DATA ==========
$employee_id = $_SESSION['employee_id'];

// Statistics query (all certificates, including those without training)
$stats_query = "SELECT 
                    COUNT(*) as total_certificates,
                    COUNT(CASE WHEN expiry_date IS NOT NULL AND expiry_date < CURDATE() THEN 1 END) as expired,
                    COUNT(CASE WHEN expiry_date IS NOT NULL AND expiry_date >= CURDATE() THEN 1 END) as valid,
                    COUNT(CASE WHEN expiry_date IS NULL THEN 1 END) as never_expires
                FROM CERTIFICATE
                WHERE employee_id = ?";
$stats_stmt = $conn->prepare($stats_query);
$stats_stmt->bind_param("i", $employee_id);
$stats_stmt->execute();
$stats_result = $stats_stmt->get_result();
$stats = $stats_result->fetch_assoc();

// Defaults
$stats['total_certificates'] = $stats['total_certificates'] ?? 0;
$stats['expired'] = $stats['expired'] ?? 0;
$stats['valid'] = $stats['valid'] ?? 0;
$stats['never_expires'] = $stats['never_expires'] ?? 0;

// Main certificates query with training info (LEFT JOIN to include external certs)
$certificates_query = "SELECT 
                        c.certificate_id,
                        c.certificate_name,
                        c.issuing_organization,
                        c.issue_date,
                        c.expiry_date,
                        c.verification_code,
                        c.file_path,
                        t.program_name,
                        t.training_id,
                        DATEDIFF(c.expiry_date, CURDATE()) as days_until_expiry
                    FROM CERTIFICATE c
                    LEFT JOIN TRAINING_PROGRAM t ON c.training_id = t.training_id
                    WHERE c.employee_id = ?
                    ORDER BY c.issue_date DESC";
$certificates_stmt = $conn->prepare($certificates_query);
$certificates_stmt->bind_param("i", $employee_id);
$certificates_stmt->execute();
$certificates = $certificates_stmt->get_result();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>WISE · My Certificates</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<style>
    /* ========== CERTIFICATES SPECIFIC STYLES ========== */
    .certificates-dashboard {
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
        content: '🏆';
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

    /* Filter Bar */
    .filter-bar {
        grid-column: span 12;
        background: white;
        border-radius: 60px;
        padding: 0.8rem 1.5rem;
        display: flex;
        gap: 1rem;
        flex-wrap: wrap;
        align-items: center;
        border: 1px solid var(--gray-200);
        box-shadow: var(--shadow);
        margin-bottom: 0.5rem;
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

    /* Certificate Grid */
    .certificate-grid {
        grid-column: span 12;
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
        gap: 1.5rem;
        margin-top: 1rem;
    }

    /* Certificate Card */
    .certificate-card {
        background: white;
        border-radius: var(--radius-lg);
        padding: 1.5rem;
        box-shadow: var(--shadow);
        border: 1px solid var(--gray-200);
        transition: all 0.3s ease;
        position: relative;
        overflow: hidden;
        display: flex;
        flex-direction: column;
    }
    .certificate-card:hover {
        transform: translateY(-5px);
        box-shadow: var(--shadow-lg);
        border-color: var(--accent);
    }
    .certificate-card::before {
        content: '';
        position: absolute;
        top: 0;
        left: 0;
        right: 0;
        height: 8px;
        background: linear-gradient(90deg, var(--accent), var(--primary));
    }
    .certificate-icon {
        font-size: 3rem;
        color: var(--accent);
        margin-bottom: 1rem;
        text-align: center;
    }
    .certificate-title {
        font-size: 1.2rem;
        font-weight: 700;
        color: var(--gray-800);
        margin-bottom: 0.5rem;
        text-align: center;
    }
    .certificate-program {
        font-size: 0.9rem;
        color: var(--gray-600);
        text-align: center;
        margin-bottom: 1rem;
        padding-bottom: 0.5rem;
        border-bottom: 1px dashed var(--gray-200);
    }
    .certificate-detail {
        display: flex;
        align-items: center;
        gap: 8px;
        font-size: 0.85rem;
        color: var(--gray-700);
        margin-bottom: 0.5rem;
    }
    .certificate-detail i {
        width: 18px;
        color: var(--accent);
    }
    .certificate-badge {
        display: inline-block;
        padding: 0.2rem 0.8rem;
        border-radius: 30px;
        font-size: 0.7rem;
        font-weight: 600;
        margin-top: 0.5rem;
    }
    .badge-valid {
        background: var(--success-light);
        color: var(--success);
    }
    .badge-expired {
        background: var(--danger-light);
        color: var(--danger);
    }
    .badge-warning {
        background: var(--warning-light);
        color: var(--warning);
    }
    .verification-code {
        font-family: monospace;
        background: var(--gray-100);
        padding: 0.3rem 0.5rem;
        border-radius: 30px;
        font-size: 0.75rem;
        letter-spacing: 1px;
    }

    /* Card Actions */
    .card-actions {
        margin-top: auto;
        display: flex;
        gap: 0.5rem;
        justify-content: center;
        margin-top: 1rem;
    }
    .btn-icon {
        width: 36px;
        height: 36px;
        border-radius: 50%;
        border: none;
        background: var(--gray-100);
        color: var(--gray-700);
        display: flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        transition: all 0.2s;
    }
    .btn-icon:hover {
        background: var(--accent-soft);
        color: var(--accent);
        transform: scale(1.1);
    }

    /* Modal Styles (for adding external certificate) */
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
    width: 95%;
    max-width: 900px;
    max-height: 90vh;
    overflow-y: auto;
    animation: modalSlideIn 0.3s ease;
}


.certificate-preview-box {
    margin-top: 1.2rem;
    background: var(--gray-50);
    border: 1px solid var(--gray-200);
    border-radius: 20px;
    padding: 1rem;
}

.certificate-preview-box iframe {
    width: 100%;
    height: 420px;
    border: none;
    border-radius: 14px;
    background: white;
}

.certificate-preview-box img {
    width: 100%;
    max-height: 420px;
    object-fit: contain;
    border-radius: 14px;
    background: white;
}

.preview-title {
    font-weight: 700;
    color: var(--gray-800);
    margin-bottom: 0.8rem;
}


@keyframes modalSlideIn {
        from { opacity: 0; transform: translateY(-30px); }
        to { opacity: 1; transform: translateY(0); }
    }
    .modal-header {
        padding: 1.5rem 2rem;
        background: linear-gradient(145deg, var(--primary), var(--primary-light));
        color: white;
        border-radius: 30px 30px 0 0;
        display: flex;
        justify-content: space-between;
        align-items: center;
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
    .form-group {
        margin-bottom: 1.2rem;
    }
    .form-group label {
        display: block;
        font-weight: 600;
        margin-bottom: 0.4rem;
        color: var(--gray-700);
    }
    .form-control {
        width: 100%;
        padding: 0.8rem 1.2rem;
        border: 1px solid var(--gray-300);
        border-radius: 16px;
        font-size: 0.95rem;
        font-family: 'Inter', sans-serif;
    }
    .form-control:focus {
        border-color: var(--accent);
        outline: none;
    }
    .text-muted {
        font-size: 0.8rem;
        color: var(--gray-500);
        margin-top: 0.5rem;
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

    /* Empty State */
    .empty-state {
        grid-column: span 12;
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

    /* Responsive */
    @media (max-width: 1200px) {
        .stat-card-modern { grid-column: span 6; }
    }
    @media (max-width: 768px) {
        .stat-card-modern { grid-column: span 12; }
        .welcome-card { flex-direction: column; text-align: center; gap: 1.5rem; }
        .welcome-stats { flex-wrap: wrap; justify-content: center; width: 100%; }
        .filter-bar { flex-direction: column; align-items: stretch; border-radius: 30px; }
        .filter-group { min-width: 100%; }
        .certificate-grid { grid-template-columns: 1fr; }
    }
</style>
</head>
<body>

<div class="main-wrapper">
    <!-- Alert Messages -->
    <?php if ($success_message): ?>
        <div class="alert-modern alert-success"><i class="fas fa-check-circle"></i> <?php echo $success_message; ?></div>
    <?php endif; ?>
    <?php if ($error_message): ?>
        <div class="alert-modern alert-danger"><i class="fas fa-exclamation-triangle"></i> <?php echo $error_message; ?></div>
    <?php endif; ?>

    <div class="certificates-dashboard">
        <!-- Welcome Card -->
        <div class="welcome-card">
            <div class="welcome-content">
                <h1>My Certificates</h1>
                <p>All your earned certificates – plus you can upload external ones</p>
            </div>
            <div class="welcome-stats">
                <div class="welcome-stat-item"><div class="welcome-stat-value"><?php echo $stats['total_certificates']; ?></div><div class="welcome-stat-label">Total</div></div>
                <div class="welcome-stat-item"><div class="welcome-stat-value"><?php echo $stats['valid']; ?></div><div class="welcome-stat-label">Valid</div></div>
                <div class="welcome-stat-item"><div class="welcome-stat-value"><?php echo $stats['expired']; ?></div><div class="welcome-stat-label">Expired</div></div>
            </div>
        </div>

        <!-- Stats Cards -->
        <div class="stat-card-modern"><div class="stat-icon-modern" style="background:#E8F0FE; color:var(--primary);"><i class="fas fa-certificate"></i></div><div class="stat-value-modern"><?php echo $stats['total_certificates']; ?></div><div class="stat-label-modern">Certificates Earned</div></div>
        <div class="stat-card-modern"><div class="stat-icon-modern" style="background:#E6F7EC; color:var(--success);"><i class="fas fa-check-circle"></i></div><div class="stat-value-modern"><?php echo $stats['valid']; ?></div><div class="stat-label-modern">Valid</div></div>
        <div class="stat-card-modern"><div class="stat-icon-modern" style="background:#FEF2E0; color:var(--warning);"><i class="fas fa-hourglass-half"></i></div><div class="stat-value-modern"><?php echo $stats['never_expires']; ?></div><div class="stat-label-modern">Lifetime</div></div>
        <div class="stat-card-modern"><div class="stat-icon-modern" style="background:#FFE6E6; color:var(--danger);"><i class="fas fa-exclamation-triangle"></i></div><div class="stat-value-modern"><?php echo $stats['expired']; ?></div><div class="stat-label-modern">Expired</div></div>

        <!-- Filter Bar -->
        <div class="filter-bar">
            <div class="filter-group"><i class="fas fa-search"></i><input type="text" id="searchCertificates" class="filter-input" placeholder="Search by name, issuer..." onkeyup="filterCertificates()"></div>
            <div class="filter-group"><i class="fas fa-filter"></i><select id="statusFilter" class="filter-select" onchange="filterCertificates()"><option value="all">All Certificates</option><option value="valid">Valid</option><option value="expired">Expired</option><option value="lifetime">Lifetime</option></select></div>
            <div><button class="btn btn-primary" onclick="openAddCertificateModal()"><i class="fas fa-plus"></i> Add External Certificate</button></div>
        </div>

        <!-- Certificate Grid -->
        <?php if ($certificates && $certificates->num_rows > 0): ?>
            <div class="certificate-grid" id="certificateGrid">
                <?php while($cert = $certificates->fetch_assoc()): 
                    $is_expired = ($cert['expiry_date'] && strtotime($cert['expiry_date']) < time());
                    $is_expiring_soon = ($cert['days_until_expiry'] !== null && $cert['days_until_expiry'] <= 30 && $cert['days_until_expiry'] > 0);
                    $badge_class = $is_expired ? 'badge-expired' : ($is_expiring_soon ? 'badge-warning' : 'badge-valid');
                    $badge_text = $is_expired ? 'Expired' : ($is_expiring_soon ? 'Expires soon' : ($cert['expiry_date'] ? 'Valid' : 'Lifetime'));
                    $program_display = $cert['program_name'] ? htmlspecialchars($cert['program_name']) : '<span style="color:var(--purple);"><i class="fas fa-external-link-alt"></i> External Certificate</span>';
                ?>
                <div class="certificate-card" data-title="<?php echo strtolower($cert['certificate_name'] . ' ' . ($cert['issuing_organization'] ?? '')); ?>" data-status="<?php echo $is_expired ? 'expired' : ($cert['expiry_date'] ? 'valid' : 'lifetime'); ?>">
                    <div class="certificate-icon"><i class="fas fa-certificate"></i></div>
                    <div class="certificate-title"><?php echo htmlspecialchars($cert['certificate_name']); ?></div>
                    <div class="certificate-program"><?php echo $program_display; ?></div>
                    <div class="certificate-detail"><i class="fas fa-building"></i> <?php echo htmlspecialchars($cert['issuing_organization'] ?: 'WISE Platform'); ?></div>
                    <div class="certificate-detail"><i class="far fa-calendar-alt"></i> Issued: <?php echo date('M d, Y', strtotime($cert['issue_date'])); ?></div>
                    <?php if ($cert['expiry_date']): ?>
                        <div class="certificate-detail"><i class="far fa-calendar-times"></i> Expires: <?php echo date('M d, Y', strtotime($cert['expiry_date'])); ?></div>
                    <?php else: ?>
                        <div class="certificate-detail"><i class="fas fa-infinity"></i> No expiration</div>
                    <?php endif; ?>
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 0.5rem;">
                        <span class="certificate-badge <?php echo $badge_class; ?>"><?php echo $badge_text; ?></span>
                        <span class="verification-code"><?php echo htmlspecialchars($cert['verification_code']); ?></span>
                    </div>
                    <div class="card-actions">
                        <button class="btn-icon" onclick="viewCertificate(<?php echo $cert['certificate_id']; ?>)" title="Details"><i class="fas fa-eye"></i></button>
                        <?php if ($cert['file_path']): ?>
                            <a href="<?php echo htmlspecialchars($cert['file_path']); ?>" class="btn-icon" target="_blank" title="Download"><i class="fas fa-download"></i></a>
                        <?php endif; ?>
                        <button class="btn-icon" onclick="shareCertificate('<?php echo $cert['verification_code']; ?>')" title="Share"><i class="fas fa-share-alt"></i></button>
                    </div>
                </div>
                <?php endwhile; ?>
            </div>
        <?php else: ?>
            <div class="empty-state">
                <i class="fas fa-certificate" style="font-size: 4rem; opacity: 0.3;"></i>
                <h4>No Certificates Yet</h4>
                <p>Complete training programs or upload your external certificates.</p>
                <button class="btn btn-primary" onclick="openAddCertificateModal()"><i class="fas fa-plus"></i> Upload External Certificate</button>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Modal for Adding External Certificate (Employee) -->
<div id="addCertificateModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3><i class="fas fa-upload"></i> Upload External Certificate</h3>
            <button class="close-modal" onclick="closeAddCertificateModal()">&times;</button>
        </div>
        <form method="POST" enctype="multipart/form-data">
            <input type="hidden" name="action_add_certificate" value="1">
            <div class="modal-body">
                <div class="form-group">
                    <label>Certificate Name *</label>
                    <input type="text" name="certificate_name" class="form-control" required placeholder="e.g., Advanced Python Programming">
                </div>
                <div class="form-group">
                    <label>Issuing Organization *</label>
                    <input type="text" name="issuing_organization" class="form-control" required placeholder="e.g., Google, Microsoft, Coursera">
                </div>
                <div class="form-group">
                    <label>Issue Date *</label>
                    <input type="date" name="issue_date" class="form-control" required>
                </div>
                <div class="form-group">
                    <label>Expiry Date (optional)</label>
                    <input type="date" name="expiry_date" class="form-control">
                </div>
                <div class="form-group">
                    <label>Certificate File (PDF/Image)</label>
                    <input type="file" name="certificate_file" class="form-control" accept=".pdf,.jpg,.png">
                </div>
                <p class="text-muted" style="font-size: 0.8rem; color: var(--gray-500);">This certificate will be pending admin verification. Once verified, it will appear as validated.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeAddCertificateModal()">Cancel</button>
                <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Upload Certificate</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal for Certificate Details -->
<div id="certificateModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3><i class="fas fa-certificate"></i> Certificate Details</h3>
            <button class="close-modal" onclick="closeModal('certificateModal')">&times;</button>
        </div>
        <div class="modal-body" id="certificateDetailsContent"></div>
        <div class="modal-footer">
            <button class="btn btn-primary" id="downloadCertBtn" style="display: none;"><i class="fas fa-download"></i> Download</button>
            <button class="btn btn-outline" onclick="closeModal('certificateModal')">Close</button>
        </div>
    </div>
</div>

<script>
// Filter certificates
function filterCertificates() {
    const searchTerm = document.getElementById('searchCertificates').value.toLowerCase();
    const status = document.getElementById('statusFilter').value;
    const cards = document.querySelectorAll('#certificateGrid .certificate-card');
    cards.forEach(card => {
        const title = card.dataset.title;
        const cardStatus = card.dataset.status;
        let show = true;
        if (searchTerm && !title.includes(searchTerm)) show = false;
        if (status !== 'all' && cardStatus !== status) show = false;
        card.style.display = show ? 'flex' : 'none';
    });
}

// Certificate data from PHP
var certificatesData = {};
<?php
$certificates->data_seek(0);
$cert_data_js = [];
while ($row = $certificates->fetch_assoc()) {
    $cert_data_js[$row['certificate_id']] = [
        'certificate_name' => $row['certificate_name'],
        'program_name' => $row['program_name'] ?? 'External Certificate',
        'issuing_organization' => $row['issuing_organization'],
        'issue_date' => $row['issue_date'],
        'expiry_date' => $row['expiry_date'],
        'verification_code' => $row['verification_code'],
        'file_path' => $row['file_path']
    ];
}
echo "certificatesData = " . json_encode($cert_data_js) . ";\n";
?>

function viewCertificate(id) {
    let cert = certificatesData[id];
    if (!cert) {
        alert('Details not found');
        return;
    }

    let expiryHtml = cert.expiry_date
        ? `<p><i class="far fa-calendar-times"></i> <strong>Expires:</strong> ${formatDate(cert.expiry_date)}</p>`
        : `<p><i class="fas fa-infinity"></i> <strong>Expiration:</strong> Lifetime</p>`;

    let downloadBtn = document.getElementById('downloadCertBtn');
    let previewHtml = '';

    if (cert.file_path) {
        downloadBtn.style.display = 'inline-flex';
        downloadBtn.onclick = () => window.open(cert.file_path, '_blank');

        const lowerPath = cert.file_path.toLowerCase();

        if (lowerPath.endsWith('.pdf')) {
            previewHtml = `
                <div class="certificate-preview-box">
                    <div class="preview-title">
                        <i class="fas fa-file-pdf" style="color:#e63946; margin-right:8px;"></i>
                        Certificate Preview
                    </div>
                    <iframe src="${cert.file_path}"></iframe>
                </div>
            `;
        } else if (
            lowerPath.endsWith('.jpg') ||
            lowerPath.endsWith('.jpeg') ||
            lowerPath.endsWith('.png') ||
            lowerPath.endsWith('.webp')
        ) {
            previewHtml = `
                <div class="certificate-preview-box">
                    <div class="preview-title">
                        <i class="fas fa-file-image" style="color:var(--accent); margin-right:8px;"></i>
                        Certificate Preview
                    </div>
                    <img src="${cert.file_path}" alt="Certificate Preview">
                </div>
            `;
        } else {
            previewHtml = `
                <div class="certificate-preview-box">
                    <div class="preview-title">
                        <i class="fas fa-paperclip" style="margin-right:8px;"></i>
                        Attached File
                    </div>
                    <a href="${cert.file_path}" target="_blank" class="btn btn-outline">
                        <i class="fas fa-download"></i> Open Attachment
                    </a>
                </div>
            `;
        }
    } else {
        downloadBtn.style.display = 'none';
    }

    let content = `
        <div style="text-align:center; margin-bottom:1rem;">
            <i class="fas fa-certificate" style="font-size:4rem; color:var(--accent);"></i>
        </div>

        <h2 style="font-size:1.5rem; text-align:center;">${cert.certificate_name}</h2>
        <p style="text-align:center; color:var(--gray-600); margin-bottom:1rem;">${cert.program_name}</p>

        <div style="background:var(--gray-50); padding:1rem; border-radius:16px;">
            <p><i class="fas fa-building"></i> <strong>Issuer:</strong> ${cert.issuing_organization || 'WISE'}</p>
            <p><i class="far fa-calendar-alt"></i> <strong>Issue Date:</strong> ${formatDate(cert.issue_date)}</p>
            ${expiryHtml}
            <p><i class="fas fa-code"></i> <strong>Verification Code:</strong> <span style="font-family:monospace;">${cert.verification_code}</span></p>
        </div>

        ${previewHtml}

        <p style="font-size:0.85rem; color:var(--gray-500); text-align:center; margin-top:1rem;">
            This certificate can be verified online using the code above.
        </p>
    `;

    document.getElementById('certificateDetailsContent').innerHTML = content;
    openModal('certificateModal');
}



function shareCertificate(code) {
    navigator.clipboard.writeText(`Verify certificate with code: ${code}`).then(() => alert('Verification code copied!')).catch(() => alert('Press Ctrl+C to copy: ' + code));
}

function formatDate(dateStr) { return new Date(dateStr).toLocaleDateString(undefined, { year:'numeric', month:'short', day:'numeric' }); }
function openModal(id) { document.getElementById(id).style.display = 'flex'; }
function closeModal(id) { document.getElementById(id).style.display = 'none'; }
function openAddCertificateModal() { openModal('addCertificateModal'); }
function closeAddCertificateModal() { closeModal('addCertificateModal'); }
window.onclick = function(e) { if (e.target.classList.contains('modal')) e.target.style.display = 'none'; }
</script>

<?php $conn->close(); ?>
</body>
</html>