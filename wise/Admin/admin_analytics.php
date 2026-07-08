<?php
require_once 'frame.php';

if (!isset($_SESSION['loggedin']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit();
}

$servername = "localhost";
$username   = "root";
$password   = "";
$dbname     = "WISE";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) die("Connection failed: " . $conn->connect_error);

$admin_id      = $_SESSION['employee_id'];
$admin_name    = $_SESSION['first_name'] . " " . $_SESSION['last_name'];
$admin_initial = strtoupper(substr($_SESSION['first_name'], 0, 1));

/* ─── KPI Cards ─── */
$notif_stmt = $conn->prepare("SELECT COUNT(*) as count FROM NOTIFICATION WHERE employee_id=? AND is_read=FALSE");
$notif_stmt->bind_param("i", $admin_id);
$notif_stmt->execute();
$notification_count = $notif_stmt->get_result()->fetch_assoc()['count'];

$pending_leaves  = $conn->query("SELECT COUNT(*) as c FROM LEAVE_REQUEST WHERE status='pending'")->fetch_assoc()['c'];
$total_employees = $conn->query("SELECT COUNT(*) as c FROM EMPLOYEE")->fetch_assoc()['c'];
$total_depts     = $conn->query("SELECT COUNT(*) as c FROM DEPARTMENT")->fetch_assoc()['c'];
$certificates_issued = $conn->query("SELECT COUNT(*) as c FROM CERTIFICATE")->fetch_assoc()['c'];
$active_trainings    = $conn->query("SELECT COUNT(*) as c FROM TRAINING_PROGRAM WHERE status IN ('upcoming','ongoing')")->fetch_assoc()['c'];

$approved_leaves_this_month = $conn->query(
    "SELECT COUNT(*) as c FROM LEAVE_REQUEST WHERE status='approved'
     AND MONTH(start_date)=MONTH(CURDATE()) AND YEAR(start_date)=YEAR(CURDATE())"
)->fetch_assoc()['c'];

$total_approved_leaves = $conn->query("SELECT COUNT(*) as c FROM LEAVE_REQUEST WHERE status='approved'")->fetch_assoc()['c'];

/* ─── prev 6m vs prev prev 6m for KPI deltas ─── */
$enroll_prev6 = $conn->query("SELECT COUNT(*) as c FROM ENROLLMENT WHERE enrollment_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)")->fetch_assoc()['c'];
$enroll_prev12 = $conn->query("SELECT COUNT(*) as c FROM ENROLLMENT WHERE enrollment_date BETWEEN DATE_SUB(CURDATE(), INTERVAL 12 MONTH) AND DATE_SUB(CURDATE(), INTERVAL 6 MONTH)")->fetch_assoc()['c'];
$enroll_growth = $enroll_prev12 > 0 ? round((($enroll_prev6 - $enroll_prev12) / $enroll_prev12) * 100, 1) : 0;

$avg_completion = round($conn->query("SELECT AVG(completion_percentage) as a FROM PROGRESS_TRACKING")->fetch_assoc()['a'] ?? 0, 1);
$avg_comp_prev  = round($conn->query("SELECT AVG(completion_percentage) as a FROM PROGRESS_TRACKING WHERE last_updated < DATE_SUB(CURDATE(), INTERVAL 6 MONTH)")->fetch_assoc()['a'] ?? 0, 1);
$comp_delta = $avg_completion - $avg_comp_prev;

/* ─── Leave Trends 6 months ─── */
$leave_months = []; $leave_counts = []; $leave_prev_counts = [];
for ($i = 5; $i >= 0; $i--) {
    $start = date('Y-m-01', strtotime("-$i months"));
    $end   = date('Y-m-t', strtotime("-$i months"));
    $label = date('M Y', strtotime("-$i months"));
    $s = $conn->prepare("SELECT COUNT(*) as c FROM LEAVE_REQUEST WHERE status='approved' AND start_date BETWEEN ? AND ?");
    $s->bind_param("ss", $start, $end);
    $s->execute();
    $leave_counts[] = (int)$s->get_result()->fetch_assoc()['c'];
    $leave_months[] = $label;
}

/* ─── Leave Type Distribution ─── */
$leave_types_labels = ['Annual', 'Sick', 'Unpaid', 'Maternity', 'Paternity', 'Other'];
$leave_types_keys   = ['annual', 'sick', 'unpaid', 'maternity', 'paternity', 'other'];
$leave_type_counts  = [];
$leave_total = 0;
foreach ($leave_types_keys as $type) {
    $s = $conn->prepare("SELECT COUNT(*) as c FROM LEAVE_REQUEST WHERE leave_type=?");
    $s->bind_param("s", $type);
    $s->execute();
    $cnt = (int)$s->get_result()->fetch_assoc()['c'];
    $leave_type_counts[] = $cnt;
    $leave_total += $cnt;
}

/* ─── Enrollment Trends 6 months ─── */
$enroll_months = []; $enroll_counts = [];
for ($i = 5; $i >= 0; $i--) {
    $start = date('Y-m-01', strtotime("-$i months"));
    $end   = date('Y-m-t', strtotime("-$i months"));
    $s = $conn->prepare("SELECT COUNT(*) as c FROM ENROLLMENT WHERE enrollment_date BETWEEN ? AND ?");
    $s->bind_param("ss", $start, $end);
    $s->execute();
    $enroll_counts[] = (int)$s->get_result()->fetch_assoc()['c'];
    $enroll_months[] = date('M Y', strtotime("-$i months"));
}

/* ─── Performance Ratings ─── */
$rating_labels   = ['Excellent', 'Good', 'Average', 'Needs Imp.', 'Poor'];
$rating_keys     = ['excellent', 'good', 'average', 'needs_improvement', 'poor'];
$rating_counts   = [];
foreach ($rating_keys as $r) {
    $s = $conn->prepare("SELECT COUNT(*) as c FROM ENROLLMENT WHERE final_status=?");
    $s->bind_param("s", $r);
    $s->execute();
    $rating_counts[] = (int)$s->get_result()->fetch_assoc()['c'];
}

/* ─── Top 5 Trainings ─── */
$top_trainings = [];
$res = $conn->query(
    "SELECT tp.program_name, COUNT(e.enrollment_id) as enrolled,
            ROUND(AVG(CASE WHEN e.status='completed' THEN 100 ELSE e.attendance_rate END),0) as comp_rate
     FROM TRAINING_PROGRAM tp
     LEFT JOIN ENROLLMENT e ON tp.training_id = e.training_id
     GROUP BY tp.training_id
     ORDER BY enrolled DESC LIMIT 5"
);
while ($row = $res->fetch_assoc()) {
    $top_trainings[] = [
        'name'      => $row['program_name'],
        'count'     => (int)$row['enrolled'],
        'comp_rate' => (int)($row['comp_rate'] ?? 0)
    ];
}

/* ─── Department-wise leave distribution ─── */
$dept_leave_labels = []; $dept_leave_data = [];
$res = $conn->query(
    "SELECT d.department_name, COUNT(l.leave_id) as cnt
     FROM DEPARTMENT d
     LEFT JOIN EMPLOYEE e ON e.department_id = d.department_id
     LEFT JOIN LEAVE_REQUEST l ON l.employee_id = e.employee_id AND l.status='approved'
     GROUP BY d.department_id ORDER BY cnt DESC LIMIT 6"
);
while ($row = $res->fetch_assoc()) {
    $dept_leave_labels[] = $row['department_name'];
    $dept_leave_data[]   = (int)$row['cnt'];
}

/* ─── AI Insights ─── */
$recent_leaves = array_slice($leave_counts, -2);
$leave_insight_val   = (count($recent_leaves)==2) ? ($recent_leaves[1] - $recent_leaves[0]) : 0;
$leave_insight_dir   = $leave_insight_val > 0 ? 'up' : ($leave_insight_val < 0 ? 'down' : 'stable');
$leave_insight_text  = $leave_insight_val != 0 ? abs($leave_insight_val)." vs last month" : "Stable this month";

$recent_enroll = array_slice($enroll_counts, -2);
$enroll_delta  = (count($recent_enroll)==2) ? ($recent_enroll[1] - $recent_enroll[0]) : 0;

$severity = ($pending_leaves > 5 || $avg_completion < 40) ? "high" : (($pending_leaves > 2 || $avg_completion < 65) ? "medium" : "low");

$ai_recommendation = "";
// Find training with lowest enrollment to suggest
$low_enroll = $conn->query(
    "SELECT program_name FROM TRAINING_PROGRAM tp
     LEFT JOIN ENROLLMENT e ON tp.training_id=e.training_id
     WHERE tp.status IN ('upcoming','ongoing')
     GROUP BY tp.training_id ORDER BY COUNT(e.enrollment_id) ASC LIMIT 1"
)->fetch_assoc();
if ($low_enroll) {
    $ai_recommendation = "Consider encouraging enrollment in <strong>\"".htmlspecialchars($low_enroll['program_name'])."\"</strong> training to balance skill development across the team.";
} else {
    $ai_recommendation = "Analyze department-wise training coverage to ensure balanced skill growth.";
}

/* ─── Latest Notification ─── */
$latest_stmt = $conn->prepare("SELECT notification_id, title, message FROM NOTIFICATION WHERE employee_id=? AND is_read=FALSE ORDER BY created_date DESC LIMIT 1");
$latest_stmt->bind_param("i", $admin_id);
$latest_stmt->execute();
$latest_notification = $latest_stmt->get_result()->fetch_assoc();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>WISE · AI Analytics</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<style>
/* ═══════════════════════════════════════════════════════════════
   RESET & GLOBAL – clean spacing, consistent baseline
═══════════════════════════════════════════════════════════════ */
*, *::before, *::after { margin:0; padding:0; box-sizing:border-box; }

:root {
    --teal:      #00bfb3;
    --teal-d:    #008f86;
    --teal-ll:   #e0f7f6;
    --navy:      #0c2340;
    --navy-m:    #163558;
    --navy-l:    #1e4a72;
    --slate:     #f0f4f9;
    --white:     #ffffff;
    --text:      #1a2b40;
    --text-m:    #4a6078;
    --text-l:    #8a9db5;
    --border:    #dce6f0;
    --red:       #e84040;
    --amber:     #f0942a;
    --green:     #1aab6d;
    --purple:    #7c5cbf;
    --card-shadow: 0 8px 24px rgba(12,35,64,0.08);
    --card-hover:  0 16px 32px rgba(12,35,64,0.12);
    --r:         16px;
    --r-lg:      24px;
}

html { scroll-behavior: smooth; background: var(--slate); }
body {
    font-family: 'Plus Jakarta Sans', sans-serif;
    background: var(--slate);
    color: var(--text);
    line-height: 1.5;
    -webkit-font-smoothing: antialiased;
}

/* ═══════════════════════════════════════════════════════════════
   TOP NAVIGATION – clean, sticky, perfectly aligned
═══════════════════════════════════════════════════════════════ */
.topnav {
    position: sticky; top: 0; z-index: 900;
    background: var(--white);
    border-bottom: 1px solid var(--border);
    display: flex; align-items: center;
    justify-content: space-between;
    padding: 0 2rem;
    height: 70px;
    box-shadow: 0 2px 12px rgba(12,35,64,0.04);
}

.nav-brand {
    display: flex; align-items: center; gap: 12px;
    text-decoration: none;
}
.brand-logo {
    width: 42px; height: 42px;
    background: linear-gradient(135deg, var(--teal), var(--teal-d));
    border-radius: 14px;
    display: flex; align-items: center; justify-content: center;
    font-family: 'Syne', sans-serif;
    font-size: 1.2rem; font-weight: 800;
    color: white;
    box-shadow: 0 6px 14px rgba(0,191,179,0.3);
}
.brand-name {
    font-family: 'Syne', sans-serif;
    font-size: 1.5rem; font-weight: 800;
    color: var(--navy);
    letter-spacing: -0.5px;
}
.brand-name span { color: var(--teal); }

.nav-links {
    display: flex; align-items: center; gap: 8px;
    background: var(--slate);
    padding: 4px; border-radius: 60px;
}
.nav-link {
    display: flex; align-items: center; gap: 8px;
    padding: 6px 20px; border-radius: 40px;
    font-size: 0.85rem; font-weight: 600;
    color: var(--text-m); text-decoration: none;
    transition: all 0.2s ease;
}
.nav-link:hover { background: var(--white); color: var(--navy); }
.nav-link.active {
    background: linear-gradient(135deg, var(--teal), var(--teal-d));
    color: white;
    box-shadow: 0 4px 10px rgba(0,191,179,0.25);
}
.nav-badge {
    background: rgba(255,255,255,0.3);
    color: white; font-size: 0.7rem;
    padding: 2px 8px; border-radius: 30px;
}
.nav-link:not(.active) .nav-badge {
    background: var(--teal-ll); color: var(--teal-d);
}

.nav-right { display: flex; align-items: center; gap: 16px; }
.notif-btn {
    position: relative; width: 42px; height: 42px;
    border-radius: 50%; border: 1px solid var(--border);
    background: var(--white); cursor: pointer;
    display: flex; align-items: center; justify-content: center;
    color: var(--text-m); font-size: 1.1rem;
    text-decoration: none;
    transition: 0.2s;
}
.notif-btn:hover { border-color: var(--teal); color: var(--teal); background: var(--teal-ll); }
.notif-dot {
    position: absolute; top: -4px; right: -4px;
    background: var(--red); color: white;
    font-size: 0.6rem; font-weight: 800;
    min-width: 18px; height: 18px;
    border-radius: 30px; padding: 0 5px;
    display: flex; align-items: center; justify-content: center;
    border: 2px solid white;
    box-shadow: 0 2px 6px rgba(0,0,0,0.1);
}
.profile-chip {
    display: flex; align-items: center; gap: 10px;
    padding: 5px 16px 5px 5px;
    background: var(--white); border: 1px solid var(--border);
    border-radius: 60px; cursor: pointer;
    text-decoration: none; color: inherit;
    transition: all 0.2s;
}
.profile-chip:hover { border-color: var(--teal); background: var(--teal-ll); }
.avatar-sm {
    width: 38px; height: 38px; border-radius: 50%;
    background: linear-gradient(135deg, var(--teal), var(--navy-l));
    display: flex; align-items: center; justify-content: center;
    color: white; font-weight: 700; font-size: 0.95rem;
}
.profile-info { display: flex; flex-direction: column; line-height: 1.2; }
.profile-name { font-size: 0.85rem; font-weight: 700; color: var(--navy); }
.profile-role { font-size: 0.7rem; font-weight: 600; color: var(--teal); }
.logout-a {
    display: flex; align-items: center; gap: 8px;
    padding: 6px 18px; border-radius: 40px;
    font-size: 0.85rem; font-weight: 600;
    color: var(--red); border: 1px solid #fde8e8;
    background: white; text-decoration: none;
    transition: 0.2s;
}
.logout-a:hover { background: var(--red); color: white; border-color: var(--red); }

/* ═══════════════════════════════════════════════════════════════
   MAIN PAGE LAYOUT – balanced grid, consistent gaps
═══════════════════════════════════════════════════════════════ */
.page-wrap {
    max-width: 1600px; margin: 0 auto;
    padding: 2rem 2rem;
    display: grid;
    grid-template-columns: 1fr 360px;
    gap: 2rem;
}
.main-col { min-width: 0; }
.side-col { display: flex; flex-direction: column; gap: 1.8rem; }

/* ═══════════════════════════════════════════════════════════════
   PAGE HEADER – crisp typography, proper spacing
═══════════════════════════════════════════════════════════════ */
.page-header {
    display: flex; justify-content: space-between; align-items: flex-end;
    margin-bottom: 2rem; flex-wrap: wrap; gap: 1rem;
}
.page-eyebrow {
    font-size: 0.75rem; font-weight: 800; letter-spacing: 1.2px;
    text-transform: uppercase; color: var(--teal);
    margin-bottom: 6px;
}
.page-title {
    font-family: 'Syne', sans-serif;
    font-size: 2.2rem; font-weight: 800;
    color: var(--navy); line-height: 1.2;
    display: flex; align-items: center; gap: 12px;
}
.page-title-icon {
    width: 48px; height: 48px;
    background: linear-gradient(135deg, var(--teal), var(--teal-d));
    border-radius: 16px;
    display: flex; align-items: center; justify-content: center;
    color: white; font-size: 1.3rem;
    box-shadow: 0 8px 18px rgba(0,191,179,0.3);
}
.page-sub { font-size: 0.9rem; color: var(--text-m); margin-top: 8px; }

/* ═══════════════════════════════════════════════════════════════
   KPI CARDS – balanced grid, consistent heights, clear delta indicators
═══════════════════════════════════════════════════════════════ */
.kpi-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 1.5rem;
    margin-bottom: 2rem;
}
.kpi-card {
    background: var(--white);
    border-radius: var(--r-lg);
    padding: 1.25rem 1.5rem;
    border: 1px solid var(--border);
    box-shadow: var(--card-shadow);
    transition: all 0.25s ease;
    position: relative;
}


.kpi-top {
    display: flex; justify-content: space-between; align-items: center;
    margin-bottom: 1rem;
}
.kpi-label { font-size: 0.8rem; font-weight: 600; color: var(--text-m); text-transform: uppercase; letter-spacing: 0.5px; }
.kpi-icon {
    width: 44px; height: 44px; border-radius: 14px;
    display: flex; align-items: center; justify-content: center;
    font-size: 1.2rem;
}
.kpi-icon.teal   { background: #e0f7f6; color: var(--teal-d); }
.kpi-icon.blue   { background: #e3eeff; color: #2563eb; }
.kpi-icon.purple { background: #f3eeff; color: var(--purple); }
.kpi-icon.amber  { background: #fff4e3; color: var(--amber); }

.kpi-value {
    font-family: 'Syne', sans-serif;
    font-size: 2.6rem; font-weight: 800;
    color: var(--navy); line-height: 1;
    margin-bottom: 8px;
}
.kpi-delta {
    display: inline-flex; align-items: center; gap: 5px;
    font-size: 0.75rem; font-weight: 700;
    padding: 4px 12px; border-radius: 30px;
    background: var(--slate);
}
.kpi-delta.up   { background: #d1fae5; color: #065f46; }
.kpi-delta.down { background: #fee2e2; color: #991b1b; }
.kpi-delta.neu  { background: #eef2f6; color: var(--text-m); }

/* ═══════════════════════════════════════════════════════════════
   SECTION & CARDS – clean separators, proper inner spacing
═══════════════════════════════════════════════════════════════ */
.section-title {
    font-size: 0.75rem; font-weight: 800; letter-spacing: 1.2px;
    text-transform: uppercase; color: var(--text-l);
    margin-bottom: 1.2rem;
}
.card {
    background: var(--white);
    border-radius: var(--r-lg);
    border: 1px solid var(--border);
    box-shadow: var(--card-shadow);
    overflow: hidden;
}
.card-header {
    display: flex; justify-content: space-between; align-items: center;
    padding: 1.25rem 1.5rem;
    border-bottom: 1px solid var(--border);
    background: #fefefe;
}
.card-title {
    font-weight: 700; font-size: 1rem; color: var(--navy);
    display: flex; align-items: center; gap: 10px;
}
.card-title-icon {
    width: 34px; height: 34px; border-radius: 10px;
    display: flex; align-items: center; justify-content: center;
    font-size: 0.9rem;
}
.cti-teal   { background: #e0f7f6; color: var(--teal-d); }
.cti-blue   { background: #e3eeff; color: #2563eb; }
.cti-purple { background: #f3eeff; color: var(--purple); }
.cti-amber  { background: #fff4e3; color: var(--amber); }

.card-body { padding: 1.5rem; }

/* ═══════════════════════════════════════════════════════════════
   CHARTS LAYOUT – consistent canvas dimensions, no overflow
═══════════════════════════════════════════════════════════════ */
.charts-2col {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 1.5rem;
    margin-bottom: 1.8rem;
}
canvas { 
    display: block; 
    width: 100% !important; 
    height: auto !important; 
    max-height: 260px; 
}

/* Donut + legend – perfectly centered, proportional */
.donut-wrap {
    display: flex;
    align-items: center;
    gap: 1.8rem;
    flex-wrap: wrap;
}
.donut-canvas-wrap {
    flex: 0 0 160px;
    position: relative;
}
.donut-center {
    position: absolute;
    top: 50%; left: 50%;
    transform: translate(-50%, -50%);
    text-align: center;
    pointer-events: none;
}
.donut-center-num {
    font-family: 'Syne', sans-serif;
    font-size: 2rem; font-weight: 800;
    color: var(--navy);
}
.donut-center-lbl { font-size: 0.7rem; color: var(--text-l); font-weight: 600; }
.donut-legend {
    flex: 1;
    display: flex;
    flex-direction: column;
    gap: 8px;
}
.legend-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    font-size: 0.85rem;
}
.legend-dot-name { display: flex; align-items: center; gap: 8px; }
.legend-dot {
    width: 12px; height: 12px; border-radius: 50%;
    flex-shrink: 0;
}
.legend-name { color: var(--text-m); font-weight: 500; }
.legend-pct { font-weight: 700; color: var(--navy); }

/* ═══════════════════════════════════════════════════════════════
   TOP TRAININGS TABLE – clean, scannable
═══════════════════════════════════════════════════════════════ */
.training-table { width: 100%; border-collapse: collapse; }
.training-table thead th {
    font-size: 0.7rem; font-weight: 800; color: var(--text-l);
    text-transform: uppercase; letter-spacing: 0.5px;
    padding: 0 1rem 0.8rem;
    text-align: left;
}
.training-table tbody tr {
    border-top: 1px solid var(--border);
    transition: background 0.15s;
}
.training-table tbody tr:hover { background: var(--slate); }
.training-table tbody td {
    padding: 0.9rem 1rem;
    font-size: 0.85rem;
    vertical-align: middle;
}
.rank-num {
    width: 28px; height: 28px; border-radius: 10px;
    background: var(--slate); color: var(--text-m);
    font-size: 0.75rem; font-weight: 700;
    display: inline-flex; align-items: center; justify-content: center;
}
.rank-num.gold   { background: #fff2cf; color: #b26500; }
.rank-num.silver { background: #edf2f7; color: #4a5568; }
.rank-num.bronze { background: #fde6d8; color: #a45100; }
.training-name-cell { font-weight: 700; color: var(--navy); }
.enroll-badge {
    background: var(--teal-ll); color: var(--teal-d);
    padding: 4px 14px; border-radius: 60px;
    font-size: 0.75rem; font-weight: 700;
    display: inline-block;
}
.progress-cell { min-width: 130px; }
.progress-row {
    display: flex; align-items: center; gap: 10px;
}
.progress-track {
    flex: 1; height: 6px; background: var(--slate);
    border-radius: 6px; overflow: hidden;
}
.progress-fill {
    height: 100%; border-radius: 6px;
    background: linear-gradient(90deg, var(--teal), var(--teal-d));
}
.progress-pct { font-size: 0.75rem; font-weight: 700; color: var(--text-m); }

/* ═══════════════════════════════════════════════════════════════
   SIDE COLUMN – AI Intelligence Card (modern, readable)
═══════════════════════════════════════════════════════════════ */
.ai-card {
    background: linear-gradient(145deg, var(--navy) 0%, #102a47 100%);
    border-radius: var(--r-lg);
    overflow: hidden;
    box-shadow: 0 20px 35px -12px rgba(12,35,64,0.35);
    border: 1px solid rgba(255,255,255,0.08);
}
.ai-card-header {
    padding: 1.4rem 1.5rem 1rem;
    display: flex; align-items: center; gap: 14px;
    border-bottom: 1px solid rgba(255,255,255,0.1);
}
.ai-icon {
    width: 48px; height: 48px; border-radius: 18px;
    background: linear-gradient(135deg, var(--teal), var(--teal-d));
    display: flex; align-items: center; justify-content: center;
    color: white; font-size: 1.3rem;
    box-shadow: 0 8px 18px rgba(0,191,179,0.3);
}
.ai-title { font-family: 'Syne', sans-serif; font-size: 1.1rem; font-weight: 800; color: white; }
.ai-sub { font-size: 0.7rem; color: rgba(255,255,255,0.5); margin-top: 2px; }

.severity-badge {
    display: inline-flex; align-items: center; gap: 6px;
    padding: 5px 14px; border-radius: 60px;
    font-size: 0.7rem; font-weight: 700; margin: 1rem 1.5rem 0;
    width: fit-content;
}
.sev-low    { background: rgba(26,171,109,0.2); color: #86efac; }
.sev-medium { background: rgba(240,148,42,0.2); color: #fcd34d; }
.sev-high   { background: rgba(232,64,64,0.2);  color: #fca5a5; }

.ai-insights-list { padding: 1rem 1.5rem; display: flex; flex-direction: column; gap: 12px; }
.ai-insight-item {
    display: flex; align-items: flex-start; gap: 12px;
    background: rgba(255,255,255,0.04);
    padding: 12px 14px; border-radius: 16px;
    backdrop-filter: blur(2px);
}
.ai-insight-icon {
    width: 32px; height: 32px; border-radius: 12px;
    background: rgba(0,191,179,0.15);
    display: flex; align-items: center; justify-content: center;
    font-size: 0.85rem; color: var(--teal); flex-shrink: 0;
}
.ai-insight-text .insight-title {
    font-size: 0.85rem; font-weight: 700; color: white; line-height: 1.3;
}
.ai-insight-text .insight-sub {
    font-size: 0.7rem; color: rgba(255,255,255,0.5); margin-top: 4px;
}
.ai-rec-box {
    margin: 0 1.5rem 1rem;
    background: rgba(0,191,179,0.12);
    border: 1px solid rgba(0,191,179,0.25);
    border-radius: 16px;
    padding: 14px 16px;
}
.ai-rec-label {
    font-size: 0.7rem; font-weight: 800; letter-spacing: 1px;
    text-transform: uppercase; color: var(--teal); margin-bottom: 6px;
    display: flex; align-items: center; gap: 6px;
}
.ai-rec-text { font-size: 0.8rem; color: rgba(255,255,255,0.75); line-height: 1.45; }

.ai-metrics {
    display: grid; grid-template-columns: 1fr 1fr;
    gap: 10px; padding: 0 1.5rem 1.25rem;
}
.ai-metric {
    background: rgba(255,255,255,0.05);
    border: 1px solid rgba(255,255,255,0.08);
    border-radius: 16px; padding: 12px; text-align: center;
}
.ai-metric-val {
    font-family: 'Syne', sans-serif;
    font-size: 1.6rem; font-weight: 800; color: white; line-height: 1;
    margin-bottom: 4px;
}
.ai-metric-lbl { font-size: 0.65rem; color: rgba(255,255,255,0.5); font-weight: 600; letter-spacing: 0.3px; }

.ai-actions {
    display: flex; flex-direction: column; gap: 10px;
    padding: 0 1.5rem 1.5rem;
}
.ai-btn {
    display: flex; align-items: center; justify-content: center; gap: 8px;
    padding: 10px 12px; border-radius: 60px;
    font-size: 0.85rem; font-weight: 700;
    text-decoration: none; transition: all 0.2s;
}
.ai-btn-primary {
    background: linear-gradient(135deg, var(--teal), var(--teal-d));
    color: white;
    box-shadow: 0 4px 12px rgba(0,191,179,0.3);
}
.ai-btn-primary:hover { transform: translateY(-2px); background: linear-gradient(135deg, #00ccc0, #00a096); }
.ai-btn-ghost {
    background: rgba(255,255,255,0.07);
    border: 1px solid rgba(255,255,255,0.1);
    color: rgba(255,255,255,0.8);
}
.ai-btn-ghost:hover { background: rgba(255,255,255,0.14); color: white; }

/* Quick stats sidebar */
.quick-stats {
    background: var(--white);
    border-radius: var(--r-lg);
    border: 1px solid var(--border);
    box-shadow: var(--card-shadow);
    overflow: hidden;
}
.qs-header {
    padding: 1.1rem 1.25rem;
    border-bottom: 1px solid var(--border);
    font-weight: 800; font-size: 0.9rem; color: var(--navy);
    display: flex; align-items: center; gap: 8px;
}
.qs-list { padding: 0.2rem 0; }
.qs-row {
    display: flex; align-items: center; gap: 14px;
    padding: 0.8rem 1.25rem;
    transition: background 0.15s;
    cursor: pointer;
}
.qs-row:hover { background: var(--slate); }
.qs-ico {
    width: 38px; height: 38px; border-radius: 14px;
    display: flex; align-items: center; justify-content: center;
    font-size: 1rem; flex-shrink: 0;
}
.qs-info { flex: 1; }
.qs-label { font-size: 0.7rem; color: var(--text-m); font-weight: 600; text-transform: uppercase; letter-spacing: 0.4px; }
.qs-val   { font-size: 1.1rem; font-weight: 800; color: var(--navy); line-height: 1.2; }

/* ═══════════════════════════════════════════════════════════════
   CHATBOT – fixed but well placed, smooth animation
═══════════════════════════════════════════════════════════════ */
.chatbot-wrap { position: fixed; bottom: 1.8rem; right: 1.8rem; z-index: 2000; }
.chat-fab {
    width: 60px; height: 60px;
    background: linear-gradient(135deg, var(--teal), var(--teal-d));
    border: none; border-radius: 50%;
    color: white; font-size: 1.6rem;
    cursor: pointer; box-shadow: 0 10px 25px rgba(0,191,179,0.45);
    display: flex; align-items: center; justify-content: center;
    transition: all 0.25s;
}
.chat-fab:hover { transform: scale(1.08); box-shadow: 0 15px 30px rgba(0,191,179,0.55); }
.chat-panel {
    position: absolute; bottom: 76px; right: 0;
    width: 380px; height: 540px;
    background: var(--white); border-radius: 28px;
    box-shadow: 0 30px 50px rgba(12,35,64,0.25);
    display: none; flex-direction: column; overflow: hidden;
    border: 1px solid var(--border);
}
.chat-panel.open { display: flex; }
.chat-head {
    display: flex; align-items: center; gap: 12px;
    padding: 1.2rem 1.3rem;
    background: linear-gradient(135deg, var(--navy), var(--navy-l));
    color: white;
}
.chat-head-icon {
    width: 40px; height: 40px; border-radius: 14px;
    background: rgba(0,191,179,0.25);
    display: flex; align-items: center; justify-content: center;
    font-size: 1.1rem;
}
.chat-head-info { flex: 1; }
.chat-head-name { font-weight: 800; font-size: 1rem; }
.chat-head-status { font-size: 0.7rem; color: rgba(255,255,255,0.6); }
.chat-close-btn {
    background: rgba(255,255,255,0.12); border: none;
    width: 32px; height: 32px; border-radius: 50%;
    color: white; font-size: 1rem; cursor: pointer;
}
.chat-msgs { flex: 1; padding: 1rem; overflow-y: auto; background: #f9fbfe; display: flex; flex-direction: column; gap: 12px; }
.msg-bubble {
    max-width: 80%; padding: 10px 15px;
    border-radius: 22px; font-size: 0.85rem; line-height: 1.45;
}
.msg.bot .msg-bubble { background: white; border: 1px solid var(--border); color: var(--text); border-bottom-left-radius: 6px; }
.msg.user .msg-bubble { background: linear-gradient(135deg, var(--teal), var(--teal-d)); color: white; border-bottom-right-radius: 6px; }
.chat-foot {
    padding: 0.9rem 1rem;
    border-top: 1px solid var(--border);
    display: flex; gap: 10px;
    background: white;
}
.chat-input {
    flex: 1; padding: 10px 16px; border-radius: 30px; border: 1px solid var(--border);
    font-size: 0.85rem; background: var(--slate);
}
.chat-input:focus { outline: none; border-color: var(--teal); background: white; }
.chat-send-btn {
    width: 44px; height: 44px; border-radius: 50%;
    background: linear-gradient(135deg, var(--teal), var(--teal-d));
    border: none; color: white; font-size: 1rem; cursor: pointer;
}

/* ═══════════════════════════════════════════════════════════════
   RESPONSIVE – no breakage on smaller screens
═══════════════════════════════════════════════════════════════ */
@media (max-width: 1300px) {
    .page-wrap { grid-template-columns: 1fr 320px; gap: 1.5rem; padding: 1.5rem; }
}
@media (max-width: 1100px) {
    .page-wrap { grid-template-columns: 1fr; }
    .side-col { display: grid; grid-template-columns: 1fr 1fr; }
}
@media (max-width: 850px) {
    .kpi-grid { grid-template-columns: repeat(2, 1fr); }
    .charts-2col { grid-template-columns: 1fr; }
    .side-col { grid-template-columns: 1fr; }
    .topnav .nav-links { display: none; }
}
@media (max-width: 550px) {
    .page-wrap { padding: 1rem; }
    .kpi-grid { grid-template-columns: 1fr; }
    .donut-wrap { flex-direction: column; align-items: center; }
}
</style>
</head>
<body>


<!-- PAGE MAIN WRAPPER -->
<div class="page-wrap">
    <div class="main-col">
        <!-- Page Header -->
        <div class="page-header">
            <div>
                <div class="page-eyebrow">Admin Dashboard</div>
                <h1 class="page-title">
                    <div class="page-title-icon"><i class="fas fa-brain"></i></div>
                    AI Analytics Overview
                </h1>
                <p class="page-sub">Smart insights into your people &amp; leave data</p>
            </div>
        </div>

        <!-- KPI Cards -->
        <div class="kpi-grid">
            <div class="kpi-card">
                <div class="kpi-top"><span class="kpi-label">Total Approved Leaves</span><div class="kpi-icon teal"><i class="fas fa-calendar-check"></i></div></div>
                <div class="kpi-value"><?php echo $total_approved_leaves; ?></div>
                <span class="kpi-delta <?php echo $leave_insight_dir === 'up' ? 'up' : ($leave_insight_dir === 'down' ? 'down' : 'neu'); ?>">
                    <i class="fas fa-arrow-<?php echo $leave_insight_dir === 'up' ? 'up' : ($leave_insight_dir === 'down' ? 'down' : 'right'); ?>"></i>
                    <?php echo $leave_insight_text; ?>
                </span>
            </div>
            <div class="kpi-card">
                <div class="kpi-top"><span class="kpi-label">Enrollment Growth</span><div class="kpi-icon blue"><i class="fas fa-users"></i></div></div>
                <div class="kpi-value"><?php echo ($enroll_growth >= 0 ? '+' : '').$enroll_growth; ?>%</div>
                <span class="kpi-delta <?php echo $enroll_growth >= 0 ? 'up' : 'down'; ?>">
                    <i class="fas fa-arrow-<?php echo $enroll_growth >= 0 ? 'up' : 'down'; ?>"></i> <?php echo abs(round($enroll_growth, 1)); ?>% vs prev 6m
                </span>
            </div>
            <div class="kpi-card">
                <div class="kpi-top"><span class="kpi-label">Trainings Completed</span><div class="kpi-icon purple"><i class="fas fa-graduation-cap"></i></div></div>
                <div class="kpi-value"><?php echo $avg_completion; ?>%</div>
                <span class="kpi-delta <?php echo $comp_delta >= 0 ? 'up' : 'down'; ?>">
                    <i class="fas fa-arrow-<?php echo $comp_delta >= 0 ? 'up' : 'down'; ?>"></i> <?php echo ($comp_delta >= 0 ? '+' : '').round($comp_delta, 1); ?>%
                </span>
            </div>
            <div class="kpi-card">
                <div class="kpi-top"><span class="kpi-label">Certificates Earned</span><div class="kpi-icon amber"><i class="fas fa-certificate"></i></div></div>
                <div class="kpi-value"><?php echo $certificates_issued; ?></div>
                <span class="kpi-delta up"><i class="fas fa-arrow-up"></i> Total issued</span>
            </div>
        </div>

        <!-- Charts Row 1 -->
        <div class="charts-2col">
            <div class="card">
                <div class="card-header"><div class="card-title"><div class="card-title-icon cti-teal"><i class="fas fa-calendar-days"></i></div>Monthly Leave Trends (Approved)</div></div>
                <div class="card-body"><canvas id="leaveChart"></canvas></div>
            </div>
            <div class="card">
                <div class="card-header"><div class="card-title"><div class="card-title-icon cti-blue"><i class="fas fa-chart-pie"></i></div>Leave Type Distribution</div></div>
                <div class="card-body">
                    <div class="donut-wrap">
                        <div class="donut-canvas-wrap"><canvas id="leaveTypeChart" style="max-height:160px;"></canvas><div class="donut-center"><div class="donut-center-num"><?php echo $leave_total; ?></div><div class="donut-center-lbl">Total</div></div></div>
                        <div class="donut-legend"> <?php $donut_colors = ['#1aab6d','#f0942a','#e84040','#2563eb','#7c5cbf','#8a9db5']; foreach ($leave_types_labels as $i => $lbl): $pct = $leave_total > 0 ? round(($leave_type_counts[$i] / $leave_total) * 100, 1) : 0; ?>
                            <div class="legend-row"><div class="legend-dot-name"><div class="legend-dot" style="background:<?php echo $donut_colors[$i]; ?>"></div><span class="legend-name"><?php echo $lbl; ?></span></div><span class="legend-pct"><?php echo $pct; ?>%</span></div>
                        <?php endforeach; ?> </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Charts Row 2 -->
        <div class="charts-2col">
            <div class="card">
                <div class="card-header"><div class="card-title"><div class="card-title-icon cti-purple"><i class="fas fa-chart-line"></i></div>Enrollment Trends (Last 6 Months)</div></div>
                <div class="card-body"><canvas id="enrollChart"></canvas></div>
            </div>
            <div class="card">
                <div class="card-header"><div class="card-title"><div class="card-title-icon cti-amber"><i class="fas fa-star-half-stroke"></i></div>Performance Rating Distribution</div></div>
                <div class="card-body"><canvas id="ratingChart"></canvas></div>
            </div>
        </div>

        <!-- Top 5 Trainings Table -->
        <div class="card" style="margin-bottom:2rem;">
            <div class="card-header"><div class="card-title"><div class="card-title-icon cti-teal"><i class="fas fa-trophy"></i></div>Top 5 Most Enrolled Trainings</div><a href="training.php" style="font-size:0.8rem;font-weight:600;color:var(--teal);text-decoration:none;">View All <i class="fas fa-arrow-right"></i></a></div>
            <div class="card-body" style="padding:0 0 0.5rem;">
                <?php if (empty($top_trainings)): ?>
                    <p style="padding:1.5rem;color:var(--text-m);text-align:center;">No enrollment data available.</p>
                <?php else: ?>
                <table class="training-table"><thead><tr><th>#</th><th>Training Name</th><th>Enrollments</th><th>Completion Rate</th></tr></thead><tbody>
                <?php $rank_cls = ['gold','silver','bronze','','']; foreach ($top_trainings as $idx => $t): ?>
                    <tr><td><span class="rank-num <?php echo $rank_cls[$idx] ?? ''; ?>"><?php echo $idx+1; ?></span></td><td><span class="training-name-cell"><?php echo htmlspecialchars($t['name']); ?></span></td><td><span class="enroll-badge"><?php echo $t['count']; ?></span></td>
                    <td class="progress-cell"><div class="progress-row"><div class="progress-track"><div class="progress-fill" style="width:<?php echo min(100,$t['comp_rate']); ?>%"></div></div><span class="progress-pct"><?php echo $t['comp_rate']; ?>%</span></div></td></tr>
                <?php endforeach; ?>
                </tbody></table>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- SIDE COLUMN -->
    <div class="side-col">
        <div class="ai-card">
            <div class="ai-card-header"><div class="ai-icon"><i class="fas fa-brain"></i></div><div><div class="ai-title">AI Intelligence Report</div><div class="ai-sub">Real-time workforce insights</div></div></div>
            <?php $sev_cls = ['low'=>'sev-low','medium'=>'sev-medium','high'=>'sev-high']; ?>
            <div class="severity-badge <?php echo $sev_cls[$severity]; ?>"><span class="sev-dot"></span> Severity: <?php echo ucfirst($severity); ?> Risk</div>
            <div class="ai-insights-list">
                <div class="ai-insight-item"><div class="ai-insight-icon <?php echo $leave_insight_dir === 'down' ? 'red' : ($leave_insight_dir === 'up' ? 'amber' : ''); ?>"><i class="fas <?php echo $leave_insight_dir === 'down' ? 'fa-arrow-trend-down' : ($leave_insight_dir === 'up' ? 'fa-arrow-trend-up' : 'fa-minus'); ?>"></i></div><div class="ai-insight-text"><div class="insight-title">Leave <?php echo $leave_insight_val > 0 ? '+'.$leave_insight_val : ($leave_insight_val < 0 ? $leave_insight_val : '0'); ?> this month</div><div class="insight-sub"><?php echo $leave_insight_val < 0 ? 'Decrease' : ($leave_insight_val > 0 ? 'Increase' : 'No change'); ?> vs last month</div></div></div>
                <div class="ai-insight-item"><div class="ai-insight-icon <?php echo $pending_leaves > 3 ? 'amber' : 'green'; ?>"><i class="fas <?php echo $pending_leaves > 3 ? 'fa-clock' : 'fa-check'; ?>"></i></div><div class="ai-insight-text"><div class="insight-title"><?php echo $pending_leaves > 3 ? $pending_leaves.' pending leaves' : 'No pending leave backlog'; ?></div><div class="insight-sub"><?php echo $pending_leaves > 3 ? 'Requires your approval' : 'All leave requests are up to date'; ?></div></div></div>
                <div class="ai-insight-item"><div class="ai-insight-icon <?php echo $avg_completion >= 75 ? 'green' : ''; ?>"><i class="fas fa-graduation-cap"></i></div><div class="ai-insight-text"><div class="insight-title">Training at <?php echo $avg_completion; ?>%</div><div class="insight-sub"><?php echo $avg_completion >= 75 ? 'Excellent!' : ($avg_completion >= 50 ? 'Good progress!' : 'Needs attention'); ?></div></div></div>
                <div class="ai-insight-item"><div class="ai-insight-icon <?php echo $enroll_delta > 0 ? 'green' : ''; ?>"><i class="fas fa-book-open"></i></div><div class="ai-insight-text"><div class="insight-title">Enrollments <?php echo $enroll_delta >= 0 ? '+'.$enroll_delta : $enroll_delta; ?> this month</div><div class="insight-sub"><?php echo $enroll_delta > 0 ? 'Positive growth' : 'Stable enrollment'; ?></div></div></div>
                <?php if (!empty($top_trainings)): ?><div class="ai-insight-item"><div class="ai-insight-icon amber"><i class="fas fa-fire"></i></div><div class="ai-insight-text"><div class="insight-title">Top: "<?php echo htmlspecialchars(substr($top_trainings[0]['name'], 0, 30)); ?>"</div><div class="insight-sub">Most enrolled training</div></div></div><?php endif; ?>
            </div>
            <div class="ai-rec-box"><div class="ai-rec-label"><i class="fas fa-lightbulb"></i> AI Recommendation</div><div class="ai-rec-text"><?php echo $ai_recommendation; ?></div></div>
            <div class="ai-metrics"><div class="ai-metric"><div class="ai-metric-val"><?php echo $total_employees; ?></div><div class="ai-metric-lbl">Employees</div></div><div class="ai-metric"><div class="ai-metric-val"><?php echo $total_depts; ?></div><div class="ai-metric-lbl">Departments</div></div><div class="ai-metric"><div class="ai-metric-val"><?php echo $pending_leaves; ?></div><div class="ai-metric-lbl">Pending Leaves</div></div><div class="ai-metric"><div class="ai-metric-val"><?php echo $certificates_issued; ?></div><div class="ai-metric-lbl">Certificates</div></div></div>
            <div class="ai-actions"><a href="leaves.php" class="ai-btn ai-btn-primary"><i class="fas fa-clock"></i> Pending Leaves</a><a href="training.php" class="ai-btn ai-btn-ghost"><i class="fas fa-chalkboard-user"></i> Manage Trainings</a></div>
        </div>

        <div class="quick-stats"><div class="qs-header"><i class="fas fa-bolt" style="color:var(--amber)"></i> Quick Stats</div><div class="qs-list">
            <a href="employees.php" style="text-decoration:none;color:inherit;"><div class="qs-row"><div class="qs-ico" style="background:#e0f7f6;color:var(--teal-d);"><i class="fas fa-users"></i></div><div class="qs-info"><div class="qs-label">Total Employees</div><div class="qs-val"><?php echo $total_employees; ?></div></div><div class="qs-arrow"><i class="fas fa-chevron-right"></i></div></div></a>
            <a href="departments.php" style="text-decoration:none;color:inherit;"><div class="qs-row"><div class="qs-ico" style="background:#e3eeff;color:#2563eb;"><i class="fas fa-sitemap"></i></div><div class="qs-info"><div class="qs-label">Departments</div><div class="qs-val"><?php echo $total_depts; ?></div></div><div class="qs-arrow"><i class="fas fa-chevron-right"></i></div></div></a>
            <a href="training.php" style="text-decoration:none;color:inherit;"><div class="qs-row"><div class="qs-ico" style="background:#f3eeff;color:var(--purple);"><i class="fas fa-graduation-cap"></i></div><div class="qs-info"><div class="qs-label">Active Trainings</div><div class="qs-val"><?php echo $active_trainings; ?></div></div><div class="qs-arrow"><i class="fas fa-chevron-right"></i></div></div></a>
            <a href="certificates.php" style="text-decoration:none;color:inherit;"><div class="qs-row"><div class="qs-ico" style="background:#fff4e3;color:var(--amber);"><i class="fas fa-certificate"></i></div><div class="qs-info"><div class="qs-label">Certificates Issued</div><div class="qs-val"><?php echo $certificates_issued; ?></div></div><div class="qs-arrow"><i class="fas fa-chevron-right"></i></div></div></a>
            <a href="leaves.php" style="text-decoration:none;color:inherit;"><div class="qs-row"><div class="qs-ico" style="background:#fee2e2;color:var(--red);"><i class="fas fa-calendar-xmark"></i></div><div class="qs-info"><div class="qs-label">Pending Leaves</div><div class="qs-val"><?php echo $pending_leaves; ?></div></div><div class="qs-arrow"><i class="fas fa-chevron-right"></i></div></div></a>
        </div></div>
    </div>
</div>


<script>
/* Chart initializations (unchanged logic) */
Chart.defaults.font.family = "'Plus Jakarta Sans', sans-serif";
Chart.defaults.color = '#8a9db5';

const leaveMonths  = <?php echo json_encode($leave_months); ?>;
const leaveCounts  = <?php echo json_encode($leave_counts); ?>;
const enrollMonths = <?php echo json_encode($enroll_months); ?>;
const enrollCounts = <?php echo json_encode($enroll_counts); ?>;
const leaveTypeLbls= <?php echo json_encode($leave_types_labels); ?>;
const leaveTypeData= <?php echo json_encode($leave_type_counts); ?>;
const ratingData   = <?php echo json_encode($rating_counts); ?>;

const leaveCtx = document.getElementById('leaveChart').getContext('2d');
const leaveGrad = leaveCtx.createLinearGradient(0,0,0,220);
leaveGrad.addColorStop(0,'rgba(0,191,179,0.2)'); leaveGrad.addColorStop(1,'rgba(0,191,179,0)');
new Chart(leaveCtx, { type:'line', data:{ labels:leaveMonths, datasets:[{ label:'Approved Leaves', data:leaveCounts, borderColor:'#00bfb3', backgroundColor:leaveGrad, borderWidth:2.5, tension:0.4, fill:true, pointBackgroundColor:'#00bfb3', pointRadius:5 }] }, options:{ responsive:true, maintainAspectRatio:true, plugins:{ legend:{ display:false } }, scales:{ x:{ grid:{ display:false } }, y:{ beginAtZero:true, grid:{ color:'rgba(0,0,0,0.04)' }, ticks:{ precision:0 } } } } });

new Chart(document.getElementById('leaveTypeChart'), { type:'doughnut', data:{ labels:leaveTypeLbls, datasets:[{ data:leaveTypeData, backgroundColor:['#1aab6d','#f0942a','#e84040','#2563eb','#7c5cbf','#8a9db5'], borderWidth:0 }] }, options:{ responsive:true, maintainAspectRatio:false, cutout:'70%', plugins:{ legend:{ display:false }, tooltip:{ callbacks:{ label:(c)=>`${c.label}: ${c.parsed} (${leaveTypeData.reduce((a,b)=>a+b,0)>0?Math.round(c.parsed/leaveTypeData.reduce((a,b)=>a+b,0)*100):0}%)` } } } } });

const enrollCtx = document.getElementById('enrollChart').getContext('2d');
const enrollGrad = enrollCtx.createLinearGradient(0,0,0,220);
enrollGrad.addColorStop(0,'rgba(124,92,191,0.18)'); enrollGrad.addColorStop(1,'rgba(124,92,191,0)');
new Chart(enrollCtx, { type:'line', data:{ labels:enrollMonths, datasets:[{ label:'Enrollments', data:enrollCounts, borderColor:'#7c5cbf', backgroundColor:enrollGrad, borderWidth:2.5, tension:0.4, fill:true, pointBackgroundColor:'#7c5cbf', pointRadius:5 }] }, options:{ responsive:true, maintainAspectRatio:true, plugins:{ legend:{ display:false } }, scales:{ x:{ grid:{ display:false } }, y:{ beginAtZero:true, grid:{ color:'rgba(0,0,0,0.04)' }, ticks:{ precision:0 } } } } });

new Chart(document.getElementById('ratingChart'), { type:'bar', data:{ labels:['Excellent','Good','Average','Needs Imp.','Poor'], datasets:[{ label:'Employees', data:ratingData, backgroundColor:['#1aab6d','#2563eb','#f0942a','#e84040','#8a9db5'], borderRadius:8 }] }, options:{ responsive:true, maintainAspectRatio:true, plugins:{ legend:{ display:false } }, scales:{ x:{ grid:{ display:false } }, y:{ beginAtZero:true, grid:{ color:'rgba(0,0,0,0.04)' }, ticks:{ precision:0 } } } } });

/* Chatbot logic */
const chatFab = document.getElementById('chatFab'), chatPanel = document.getElementById('chatPanel'), chatClose = document.getElementById('chatClose'), chatSend = document.getElementById('chatSend'), chatInput = document.getElementById('chatInput'), chatMsgs = document.getElementById('chatMsgs');
function addMsg(text, role){ let d=document.createElement('div'); d.className=`msg ${role}`; d.innerHTML=`<div class="msg-bubble">${text}</div>`; chatMsgs.appendChild(d); chatMsgs.scrollTop=chatMsgs.scrollHeight; }
function botReply(msg){
    const m=msg.toLowerCase();
    if(m.includes('leave')||m.includes('اجازة')||m.includes('إجازة')) return `📅 There are <strong><?php echo $pending_leaves; ?></strong> pending leave requests. Approved this month: <strong><?php echo $approved_leaves_this_month; ?></strong>. Total approved leaves: <strong><?php echo $total_approved_leaves; ?></strong>.`;
    if(m.includes('train')||m.includes('تدريب')) return `🎓 Average completion rate: <strong><?php echo $avg_completion; ?>%</strong>. Active trainings: <strong><?php echo $active_trainings; ?></strong>. Top enrolled: "<strong><?php echo htmlspecialchars($top_trainings[0]['name'] ?? 'N/A'); ?></strong>".`;
    if(m.includes('employ')||m.includes('موظف')) return `👥 Total employees: <strong><?php echo $total_employees; ?></strong> across <strong><?php echo $total_depts; ?></strong> departments.`;
    if(m.includes('certif')||m.includes('شهادة')) return `🏆 Total certificates issued: <strong><?php echo $certificates_issued; ?></strong>.`;
    if(m.includes('enroll')||m.includes('تسجيل')) return `📚 Enrollment growth: <strong><?php echo $enroll_growth; ?>%</strong> vs last 6 months.`;
    if(m.includes('perform')||m.includes('اداء')||m.includes('أداء')) return `⭐ Ratings: Excellent: <?php echo $rating_counts[0]; ?>, Good: <?php echo $rating_counts[1]; ?>, Average: <?php echo $rating_counts[2]; ?>, Needs Improvement: <?php echo $rating_counts[3]; ?>, Poor: <?php echo $rating_counts[4]; ?>.`;
    return `🤖 I can help with: <strong>leaves</strong>, <strong>trainings</strong>, <strong>employees</strong>, <strong>certificates</strong>, <strong>enrollments</strong>, or <strong>performance</strong>. Ask me!`;
}
chatFab.addEventListener('click',()=>chatPanel.classList.toggle('open'));
chatClose.addEventListener('click',()=>chatPanel.classList.remove('open'));
chatSend.addEventListener('click',()=>{ let t=chatInput.value.trim(); if(!t) return; addMsg(t,'user'); chatInput.value=''; setTimeout(()=>addMsg(botReply(t),'bot'),300); });
chatInput.addEventListener('keypress',e=>{ if(e.key==='Enter') chatSend.click(); });
<?php if ($latest_notification): ?>(function(){ let nid="<?php echo (int)$latest_notification['notification_id']; ?>"; if(!nid||localStorage.getItem('lastToastId')===nid) return; localStorage.setItem('lastToastId',nid); fetch('mark_notification_read.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:'notification_id='+encodeURIComponent(nid)}).catch(console.error); })();<?php endif; ?>







    



</script>
</body>
</html>
<?php $conn->close(); ?>