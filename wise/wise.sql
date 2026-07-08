-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: May 19, 2026 at 10:29 PM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.0.30

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `wise`
--

-- --------------------------------------------------------

--
-- Table structure for table `certificate`
--

CREATE TABLE `certificate` (
  `certificate_id` int(11) NOT NULL,
  `employee_id` int(11) NOT NULL,
  `training_id` int(11) DEFAULT NULL,
  `certificate_name` varchar(200) NOT NULL,
  `issuing_organization` varchar(200) DEFAULT NULL,
  `issue_date` date NOT NULL,
  `expiry_date` date DEFAULT NULL,
  `file_path` varchar(500) DEFAULT NULL,
  `verification_code` varchar(100) DEFAULT NULL,
  `created_date` timestamp NOT NULL DEFAULT current_timestamp()
) ;

--
-- Dumping data for table `certificate`
--

INSERT INTO `certificate` (`certificate_id`, `employee_id`, `training_id`, `certificate_name`, `issuing_organization`, `issue_date`, `expiry_date`, `file_path`, `verification_code`, `created_date`) VALUES
(1, 2, 1, 'oui', 'WISE Training System', '2026-02-12', '2026-02-19', NULL, 'VERIFIED-69A2C864B79E9', '2026-02-12 13:02:07'),
(2, 3, 1, 'oui', 'WISE Training System', '2026-02-28', '2026-02-28', '/uploads/certificates/cert_69a2c846628dc.pdf', 'CERT-69A2C84662E4E', '2026-02-28 10:49:42'),
(3, 10, 2, 'oui', 'WISE Training System', '2026-02-28', NULL, '/wise/uploads/certificates/cert_69a2d3c66fb0f.pdf', 'CERT-69A2D3C66FE2A', '2026-02-28 11:38:46'),
(4, 15, 5, 'oui', 'WISE Training System', '2026-03-11', '2030-09-04', '/wise/uploads/certificates/cert_69a74151b8ec4.pdf', 'VERIFIED-69A75900A2160', '2026-03-03 20:15:13'),
(5, 15, 9, 'Time Management Fundamentals', 'WISE Training', '2026-03-13', '2030-12-13', '/wise/uploads/certificates/cert_69b3f87931738.pdf', 'VERIFIED-69FC2EEF46F18', '2026-03-13 11:43:53'),
(6, 15, NULL, 'Introduction to Python', 'Coursera', '2026-03-31', '2030-12-29', '/wise/uploads/certificates/cert_69c8f3684e538.pdf', 'VERIFIED-69C8F53B65548', '2026-03-29 09:39:52'),
(8, 15, 5, 'cyper', 'WISE Training System', '2026-05-15', '2026-05-28', '/wise/uploads/certificates/cert_69fc3048ca126.pdf', 'CERT-69FC3048CA4F1', '2026-05-07 06:25:12');

-- --------------------------------------------------------

--
-- Table structure for table `department`
--

CREATE TABLE `department` (
  `department_id` int(11) NOT NULL,
  `department_name` varchar(100) NOT NULL,
  `description` text DEFAULT NULL,
  `created_date` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `department`
--

INSERT INTO `department` (`department_id`, `department_name`, `description`, `created_date`) VALUES
(1, 'Test Department', 'Temporary', '2026-01-23 11:44:26'),
(3, 'IT', '', '2026-02-18 18:48:59'),
(9, 'Finance', '', '2026-02-18 19:02:37'),
(11, 'HR', 'Human Resource', '2026-02-18 19:05:43');

-- --------------------------------------------------------

--
-- Table structure for table `employee`
--

CREATE TABLE `employee` (
  `employee_id` int(11) NOT NULL,
  `department_id` int(11) NOT NULL,
  `first_name` varchar(50) NOT NULL,
  `last_name` varchar(50) NOT NULL,
  `email` varchar(100) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `position` varchar(100) DEFAULT NULL,
  `role` enum('admin','employee') DEFAULT 'employee',
  `created_date` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `employee`
--

INSERT INTO `employee` (`employee_id`, `department_id`, `first_name`, `last_name`, `email`, `password_hash`, `phone`, `position`, `role`, `created_date`) VALUES
(1, 1, 'System', 'Admin', 'admin@wise.com', '11111111', '90000000', 'System Administrator', 'admin', '2026-01-23 11:47:24'),
(2, 1, 'Ali', 'Ahmed', 'employee@wise.com', '11111111', '91111111', 'Employee', 'employee', '2026-01-23 11:47:49'),
(3, 1, 'amira', 'basim', 'amira@email.com', '11111111', '121212', 'q', 'admin', '2026-01-23 14:06:41'),
(10, 1, 'fatma', 'salim', 'yaqeen2@gmail.com', '11111111', '111111111111', 'q', 'employee', '2026-02-13 19:07:48'),
(12, 1, 'mohammed', 'said', 'admin@trainup.com', 'admin123', '', 'q', 'employee', '2026-02-14 20:05:48'),
(14, 3, 'reem', 'ali', 'qq@email.com', '11111111', '121212', 'q', 'employee', '2026-02-18 19:08:23'),
(15, 1, 'arwa', 'said', 'arwa@email.com', '11111111', '33484098', 'q', 'employee', '2026-02-28 18:16:15'),
(16, 3, 'siham', 'saif', 'siham@email.com', '11111111', '121212', 'q', 'admin', '2026-03-04 08:49:11'),
(20, 9, 'salim', 'ofogjfo', 'eee2@email.com', '11111111', '121212', 'q', 'employee', '2026-03-04 18:24:18'),
(21, 1, 'yaqeen', 'khalfan', 'www@email.com', '11111111', '121212', 'q', 'employee', '2026-03-04 18:24:56');

-- --------------------------------------------------------

--
-- Table structure for table `enrollment`
--

CREATE TABLE `enrollment` (
  `enrollment_id` int(11) NOT NULL,
  `employee_id` int(11) NOT NULL,
  `training_id` int(11) NOT NULL,
  `enrollment_date` timestamp NOT NULL DEFAULT current_timestamp(),
  `status` enum('pending','approved','rejected','completed','withdrawn') DEFAULT 'pending',
  `completion_date` date DEFAULT NULL,
  `attendance_rate` decimal(5,2) DEFAULT 0.00,
  `final_rating` tinyint(4) DEFAULT NULL,
  `final_score` decimal(5,2) DEFAULT NULL,
  `final_status` enum('excellent','good','average','needs_improvement','poor') DEFAULT NULL,
  `final_notes` text DEFAULT NULL,
  `evaluated_by` int(11) DEFAULT NULL,
  `evaluated_date` date DEFAULT NULL,
  `approved_by` int(11) DEFAULT NULL,
  `approval_date` date DEFAULT NULL
) ;

--
-- Dumping data for table `enrollment`
--

INSERT INTO `enrollment` (`enrollment_id`, `employee_id`, `training_id`, `enrollment_date`, `status`, `completion_date`, `attendance_rate`, `final_rating`, `final_score`, `final_status`, `final_notes`, `evaluated_by`, `evaluated_date`, `approved_by`, `approval_date`) VALUES
(1, 2, 2, '2026-02-19 17:27:09', 'completed', NULL, 0.00, 4, 88.00, 'good', NULL, 3, '2026-02-27', NULL, NULL),
(2, 12, 1, '2026-02-19 17:28:58', 'completed', NULL, 0.00, 3, 99.00, 'excellent', 'qqqqqqqq', 3, '2026-02-27', NULL, NULL),
(3, 10, 2, '2026-02-27 09:45:12', 'completed', NULL, 0.00, 1, 0.00, 'poor', NULL, 3, '2026-02-27', NULL, NULL),
(4, 14, 2, '2026-02-27 10:02:01', 'approved', NULL, 0.00, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(5, 1, 2, '2026-02-27 13:13:32', 'approved', NULL, 0.00, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(6, 15, 2, '2026-02-28 21:22:54', 'completed', '2026-03-03', 50.00, NULL, NULL, 'poor', NULL, NULL, '2026-03-03', 3, '2026-03-01'),
(7, 15, 4, '2026-02-28 22:21:40', 'completed', NULL, 80.00, 5, 80.00, 'excellent', 'dfsfsferf', 3, '2026-05-07', NULL, NULL),
(8, 15, 5, '2026-02-28 22:34:20', 'completed', NULL, 75.00, 5, 95.00, 'average', '', 3, '2026-03-03', 3, '2026-03-01'),
(9, 15, 6, '2026-03-04 08:57:28', 'pending', NULL, 0.00, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(10, 15, 7, '2026-03-04 08:59:10', 'approved', NULL, 50.00, NULL, NULL, NULL, NULL, NULL, NULL, 3, '2026-03-04'),
(11, 15, 9, '2026-03-13 11:34:23', 'completed', NULL, 100.00, 4, 85.00, 'excellent', 'Good performance overall. Keep improving attention to detail for even better results.', 3, '2026-03-13', NULL, NULL),
(12, 20, 9, '2026-03-14 07:47:28', 'approved', NULL, 0.00, NULL, NULL, NULL, NULL, NULL, NULL, 3, '2026-03-14'),
(13, 15, 8, '2026-05-02 05:45:48', 'pending', NULL, 0.00, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(14, 15, 10, '2026-05-06 20:18:18', 'withdrawn', NULL, 0.00, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `leave_request`
--

CREATE TABLE `leave_request` (
  `leave_id` int(11) NOT NULL,
  `employee_id` int(11) NOT NULL,
  `leave_type` enum('annual','sick','maternity','paternity','unpaid','other') DEFAULT 'annual',
  `start_date` date NOT NULL,
  `end_date` date NOT NULL,
  `days_count` int(11) NOT NULL,
  `reason` text DEFAULT NULL,
  `status` enum('pending','approved','rejected','cancelled') DEFAULT 'pending',
  `approved_by` int(11) DEFAULT NULL,
  `approval_date` date DEFAULT NULL,
  `created_date` timestamp NOT NULL DEFAULT current_timestamp(),
  `sick_certificate_path` varchar(500) DEFAULT NULL
) ;

--
-- Dumping data for table `leave_request`
--

INSERT INTO `leave_request` (`leave_id`, `employee_id`, `leave_type`, `start_date`, `end_date`, `days_count`, `reason`, `status`, `approved_by`, `approval_date`, `created_date`, `sick_certificate_path`) VALUES
(1, 1, 'annual', '2026-02-20', '2026-02-25', 6, 'Annual vacation with family', 'rejected', 3, '2026-02-18', '2026-02-14 20:47:22', NULL),
(2, 2, 'sick', '2026-02-10', '2026-02-12', 3, 'Medical leave due to flu', 'approved', 1, '2026-02-09', '2026-02-14 20:47:22', NULL),
(3, 3, 'annual', '2026-03-01', '2026-03-05', 5, 'Travel plans', 'rejected', 1, '2026-02-14', '2026-02-14 20:47:22', NULL),
(4, 10, 'unpaid', '2026-02-18', '2026-02-19', 2, 'Personal matters', 'approved', 3, '2026-02-15', '2026-02-14 20:47:22', NULL),
(5, 12, 'maternity', '2026-04-01', '2026-05-15', 45, 'Maternity leave', 'approved', 1, '2026-03-25', '2026-02-14 20:47:22', NULL),
(7, 1, 'annual', '2026-06-15', '2026-06-20', 6, 'Family trip', 'rejected', 3, '2026-02-18', '2026-02-14 20:49:35', NULL),
(8, 2, 'other', '2026-07-01', '2026-07-03', 3, 'Personal development course', 'rejected', 3, '2026-02-18', '2026-02-14 20:49:35', NULL),
(9, 3, 'sick', '2026-02-18', '2026-02-19', 2, 'Not feeling well', 'approved', 3, '2026-02-18', '2026-02-14 20:49:35', NULL),
(10, 10, 'annual', '2026-08-10', '2026-08-15', 6, 'Vacation leave', 'rejected', 3, '2026-02-18', '2026-02-14 20:49:35', NULL),
(11, 12, 'unpaid', '2026-03-10', '2026-03-12', 3, 'Private matters', 'approved', 3, '2026-02-18', '2026-02-14 20:49:35', NULL),
(13, 15, 'annual', '2026-03-01', '2026-03-01', 1, 'qq', 'approved', 3, '2026-03-01', '2026-02-28 20:13:08', NULL),
(14, 15, 'unpaid', '2026-03-02', '2026-03-02', 1, 'qq', 'rejected', 3, '2026-03-01', '2026-02-28 20:20:37', NULL),
(15, 15, 'other', '2026-03-08', '2026-03-17', 10, 'q', 'approved', 3, '2026-03-01', '2026-02-28 20:36:32', NULL),
(16, 15, 'sick', '2026-03-02', '2026-03-02', 1, 'zz', 'cancelled', NULL, NULL, '2026-02-28 20:38:02', NULL),
(17, 15, 'sick', '2026-04-01', '2026-04-01', 1, 'q', 'approved', 3, '2026-03-01', '2026-02-28 20:47:32', NULL),
(18, 15, 'annual', '2026-03-05', '2026-03-05', 1, 'rrrrrr', 'approved', 3, '2026-03-04', '2026-03-04 09:09:00', NULL),
(19, 15, 'sick', '2026-04-12', '2026-04-12', 1, 'Medical appointment', 'approved', 3, '2026-03-13', '2026-03-13 09:55:01', NULL),
(20, 15, 'sick', '2026-04-14', '2026-04-14', 1, 'Medical appointment', 'approved', 3, '2026-03-13', '2026-03-13 09:55:56', NULL),
(21, 15, 'sick', '2026-04-09', '2026-04-09', 1, 'Medical appointment', 'approved', 3, '2026-03-13', '2026-03-13 11:24:33', NULL),
(22, 15, 'unpaid', '2026-03-31', '2026-03-31', 1, 'Flu symptoms', 'rejected', 3, '2026-03-13', '2026-03-13 11:26:35', NULL),
(23, 15, 'sick', '2026-03-29', '2026-03-29', 1, 'فعف', 'cancelled', NULL, NULL, '2026-03-29 10:53:18', 'uploads/sick_certificates/1774781598_15_Blue and White Watercolor Leaf Aesthetic Border Double-Sided Poster A3 Landscape.png'),
(24, 15, 'sick', '2029-01-28', '2029-01-28', 1, 'oo', 'cancelled', NULL, NULL, '2026-03-29 11:20:52', 'uploads/sick_certificates/1774783252_15_Scan0720.pdf'),
(25, 15, 'sick', '2027-01-03', '2027-01-03', 1, 'ثث', 'pending', NULL, NULL, '2026-03-30 08:52:58', 'uploads/sick_certificates/1774860778_15_Scan0720.pdf'),
(26, 15, 'annual', '2027-10-11', '2027-10-11', 1, 'صص', 'pending', NULL, NULL, '2026-04-10 13:07:00', 'uploads/sick_certificates/1775826420_15_Screenshot 2024-10-09 065857.png');

-- --------------------------------------------------------

--
-- Table structure for table `notification`
--

CREATE TABLE `notification` (
  `notification_id` int(11) NOT NULL,
  `employee_id` int(11) NOT NULL,
  `title` varchar(200) NOT NULL,
  `message` text NOT NULL,
  `type` enum('info','warning','success','error','reminder') DEFAULT 'info',
  `is_read` tinyint(1) DEFAULT 0,
  `created_date` timestamp NOT NULL DEFAULT current_timestamp(),
  `related_entity` varchar(100) DEFAULT NULL,
  `related_entity_id` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `notification`
--

INSERT INTO `notification` (`notification_id`, `employee_id`, `title`, `message`, `type`, `is_read`, `created_date`, `related_entity`, `related_entity_id`) VALUES
(1, 1, 'New Employee Added', 'You have successfully added amira basim to the system.', 'success', 1, '2026-01-23 14:06:41', NULL, NULL),
(2, 1, 'ad', 'ds', 'success', 1, '2026-02-12 13:03:10', NULL, NULL),
(3, 2, 'ad', 'ds', 'success', 1, '2026-02-12 13:03:10', NULL, NULL),
(4, 3, 'ad', 'ds', 'success', 1, '2026-02-12 13:03:10', NULL, NULL),
(5, 1, 'sd', 'sd', 'error', 1, '2026-02-12 13:03:27', NULL, NULL),
(6, 2, 'sd', 'sd', 'error', 1, '2026-02-12 13:03:27', NULL, NULL),
(7, 3, 'sd', 'sd', 'error', 1, '2026-02-12 13:03:27', NULL, NULL),
(8, 1, 'sd', 'sd', 'error', 1, '2026-02-12 13:05:33', NULL, NULL),
(9, 2, 'sd', 'sd', 'error', 1, '2026-02-12 13:05:33', NULL, NULL),
(10, 3, 'sd', 'sd', 'error', 1, '2026-02-12 13:05:33', NULL, NULL),
(11, 1, 'sd', 'sd', 'error', 1, '2026-02-12 13:21:41', NULL, NULL),
(12, 2, 'sd', 'sd', 'error', 1, '2026-02-12 13:21:41', NULL, NULL),
(13, 3, 'sd', 'sd', 'error', 1, '2026-02-12 13:21:41', NULL, NULL),
(14, 1, 'ad', 'ds', 'success', 1, '2026-02-12 13:22:33', NULL, NULL),
(15, 2, 'ad', 'ds', 'success', 1, '2026-02-12 13:22:33', NULL, NULL),
(16, 3, 'ad', 'ds', 'success', 1, '2026-02-12 13:22:33', NULL, NULL),
(17, 3, 'New Employee Added', 'Added salim said to the system.', 'success', 1, '2026-02-12 15:46:28', NULL, NULL),
(18, 3, 'Employee Updated', 'Updated salim said\'s information.', 'info', 1, '2026-02-12 15:46:42', NULL, NULL),
(19, 3, 'Employee Updated', 'Updated salim said\'s information.', 'info', 1, '2026-02-12 15:46:54', NULL, NULL),
(20, 3, 'Employee Updated', 'Updated salim said\'s information.', 'info', 1, '2026-02-12 15:47:02', NULL, NULL),
(21, 3, 'Employee Updated', 'Updated salim said\'s information.', 'info', 1, '2026-02-12 15:47:22', NULL, NULL),
(22, 3, 'Employee Deleted', 'Removed salim said from the system.', 'warning', 1, '2026-02-12 15:50:37', NULL, NULL),
(23, 3, 'Employee Deleted', 'Removed   from the system.', 'warning', 1, '2026-02-12 16:32:34', NULL, NULL),
(24, 3, 'New Employee Added', 'You added dsifj said to the system.', 'success', 1, '2026-02-12 16:58:24', NULL, NULL),
(25, 3, 'Employee Updated', 'Updated dsifj said\'s information.', 'info', 1, '2026-02-12 16:59:59', NULL, NULL),
(26, 3, 'Employee Updated', 'Updated dsifj said\'s information.', 'info', 1, '2026-02-13 17:46:22', NULL, NULL),
(27, 3, 'Employee Updated', 'Updated dsifj said\'s information.', 'info', 1, '2026-02-13 17:46:45', NULL, NULL),
(28, 3, 'New Employee Added', 'Added salim said to the system.', 'success', 1, '2026-02-13 18:08:15', NULL, NULL),
(29, 3, 'Employee Deleted', 'Removed dsifj said from the system.', 'warning', 1, '2026-02-13 18:48:41', NULL, NULL),
(30, 3, 'New Employee Added', 'Added dsifj said to the system.', 'success', 1, '2026-02-13 18:49:27', NULL, NULL),
(31, 3, 'Employee Deleted', 'Removed   from the system.', 'warning', 1, '2026-02-13 18:49:27', NULL, NULL),
(32, 10, 'Leave Request Rejected', 'Your leave request has been rejected by  ', 'error', 1, '2026-02-14 20:47:50', 'leave', 4),
(33, 10, 'Leave Request Approved', 'Your leave request has been approved by  ', 'success', 1, '2026-02-14 20:47:59', 'leave', 4),
(34, 1, 'Leave Request Rejected', 'Your leave request has been rejected by  ', 'error', 1, '2026-02-18 10:59:36', 'leave', 7),
(35, 1, 'Leave Request Rejected', 'Your leave request has been rejected by  ', 'error', 1, '2026-02-18 10:59:41', 'leave', 7),
(36, 2, 'Leave Request Rejected', 'Your leave request has been rejected by  ', 'error', 1, '2026-02-18 11:00:05', 'leave', 8),
(37, 10, 'Leave Request Rejected', 'Your leave request has been rejected by  ', 'error', 1, '2026-02-18 11:00:31', 'leave', 10),
(38, 12, 'Leave Request Approved', 'Your leave request has been approved by  ', 'success', 1, '2026-02-18 11:00:40', 'leave', 11),
(39, 12, 'Leave Request Approved', 'Your leave request has been approved by  ', 'success', 1, '2026-02-18 11:04:05', 'leave', 11),
(40, 3, 'Leave Request Approved', 'Your leave request has been approved by  ', 'success', 1, '2026-02-18 11:04:17', 'leave', 9),
(43, 1, 'Leave Request Rejected', 'Your leave request has been rejected by  ', 'error', 1, '2026-02-18 11:15:55', 'leave', 1),
(44, 1, 'New Department Created', 'Department \'HR\' has been added to the system.', 'success', 1, '2026-02-18 18:04:27', 'department', NULL),
(45, 3, 'New Department Created', 'Department \'HR\' has been added to the system.', 'success', 1, '2026-02-18 18:04:27', 'department', NULL),
(46, 12, 'New Department Created', 'Department \'HR\' has been added to the system.', 'success', 1, '2026-02-18 18:04:27', 'department', NULL),
(51, 12, 'hiii', 'hope you\'re well', 'success', 1, '2026-02-18 19:54:37', 'announcement', NULL),
(52, 14, 'hiii', 'hope you\'re well', 'success', 1, '2026-02-18 19:54:37', 'announcement', NULL),
(71, 1, 'New Leave Request', 'arwa said has submitted a annual leave request', 'info', 1, '2026-02-28 20:13:08', 'leave', 13),
(72, 3, 'New Leave Request', 'arwa said has submitted a annual leave request', 'info', 1, '2026-02-28 20:13:08', 'leave', 13),
(73, 12, 'New Leave Request', 'arwa said has submitted a annual leave request', 'info', 1, '2026-02-28 20:13:08', 'leave', 13),
(74, 15, 'Leave Request Approved', 'Your leave request has been approved by  ', 'success', 1, '2026-02-28 20:14:14', 'leave', 13),
(75, 15, 'Leave Request Approved', 'Your leave request has been approved by  ', 'success', 1, '2026-02-28 20:14:21', 'leave', 13),
(76, 1, 'New Leave Request', 'arwa said has submitted a unpaid leave request', 'info', 1, '2026-02-28 20:20:37', 'leave', 14),
(77, 3, 'New Leave Request', 'arwa said has submitted a unpaid leave request', 'info', 1, '2026-02-28 20:20:37', 'leave', 14),
(78, 12, 'New Leave Request', 'arwa said has submitted a unpaid leave request', 'info', 1, '2026-02-28 20:20:37', 'leave', 14),
(79, 15, 'Leave Request Rejected', 'Your leave request has been rejected by  ', 'error', 1, '2026-02-28 20:21:16', 'leave', 14),
(80, 1, 'New Leave Request', 'arwa said has submitted a other leave request', 'info', 1, '2026-02-28 20:36:32', 'leave', 15),
(81, 3, 'New Leave Request', 'arwa said has submitted a other leave request', 'info', 1, '2026-02-28 20:36:32', 'leave', 15),
(82, 12, 'New Leave Request', 'arwa said has submitted a other leave request', 'info', 1, '2026-02-28 20:36:32', 'leave', 15),
(83, 15, 'Leave Request Approved', 'Your leave request has been approved by amira basim', 'success', 1, '2026-02-28 20:36:47', 'leave', 15),
(84, 1, 'New Leave Request', 'arwa said has submitted a sick leave request', 'info', 1, '2026-02-28 20:38:02', 'leave', 16),
(85, 3, 'New Leave Request', 'arwa said has submitted a sick leave request', 'info', 1, '2026-02-28 20:38:02', 'leave', 16),
(86, 12, 'New Leave Request', 'arwa said has submitted a sick leave request', 'info', 1, '2026-02-28 20:38:02', 'leave', 16),
(87, 1, 'New Leave Request', 'arwa said has submitted a sick leave request', 'info', 1, '2026-02-28 20:47:32', 'leave', 17),
(88, 3, 'New Leave Request', 'arwa said has submitted a sick leave request', 'info', 1, '2026-02-28 20:47:32', 'leave', 17),
(89, 12, 'New Leave Request', 'arwa said has submitted a sick leave request', 'info', 1, '2026-02-28 20:47:32', 'leave', 17),
(90, 15, 'Leave Request Approved', 'Your leave request has been approved by amira basim', 'success', 1, '2026-02-28 20:48:00', 'leave', 17),
(91, 1, 'New Training Enrollment', 'arwa said has requested enrollment in a training program', 'info', 1, '2026-02-28 21:22:54', 'enrollment', 6),
(92, 3, 'New Training Enrollment', 'arwa said has requested enrollment in a training program', 'info', 1, '2026-02-28 21:22:54', 'enrollment', 6),
(93, 12, 'New Training Enrollment', 'arwa said has requested enrollment in a training program', 'info', 1, '2026-02-28 21:22:54', 'enrollment', 6),
(94, 15, 'Enrollment Request Approved', 'Your enrollment request for \'Professional Development Training Program\' has been approved.', 'success', 1, '2026-02-28 22:01:39', 'enrollment', 6),
(95, 2, 'New Training Available: Cybersecurity Awareness & Risk Management Training', 'A new training program \'Cybersecurity Awareness & Risk Management Training\' has been created. Starts on Mar 28, 2026. Check it out and enroll now!', 'info', 1, '2026-02-28 22:19:57', 'training', 5),
(96, 10, 'New Training Available: Cybersecurity Awareness & Risk Management Training', 'A new training program \'Cybersecurity Awareness & Risk Management Training\' has been created. Starts on Mar 28, 2026. Check it out and enroll now!', 'info', 1, '2026-02-28 22:19:57', 'training', 5),
(97, 14, 'New Training Available: Cybersecurity Awareness & Risk Management Training', 'A new training program \'Cybersecurity Awareness & Risk Management Training\' has been created. Starts on Mar 28, 2026. Check it out and enroll now!', 'info', 1, '2026-02-28 22:19:57', 'training', 5),
(98, 15, 'New Training Available: Cybersecurity Awareness & Risk Management Training', 'A new training program \'Cybersecurity Awareness & Risk Management Training\' has been created. Starts on Mar 28, 2026. Check it out and enroll now!', 'info', 1, '2026-02-28 22:19:57', 'training', 5),
(99, 1, 'New Training Enrollment', 'arwa said has requested enrollment in a training program', 'info', 1, '2026-02-28 22:34:20', 'enrollment', 8),
(100, 3, 'New Training Enrollment', 'arwa said has requested enrollment in a training program', 'info', 1, '2026-02-28 22:34:20', 'enrollment', 8),
(101, 12, 'New Training Enrollment', 'arwa said has requested enrollment in a training program', 'info', 1, '2026-02-28 22:34:20', 'enrollment', 8),
(102, 15, 'Enrollment Request Approved', 'Your enrollment request for \'Cybersecurity Awareness & Risk Management Training\' has been approved.', 'success', 1, '2026-02-28 22:35:25', 'enrollment', 8),
(103, 15, 'Training Completed! 🎓', 'Congratulations! You have completed the training: Professional Development Training Program', 'success', 1, '2026-03-03 07:05:22', 'training', 2),
(104, 15, 'Training Completed!', 'Congratulations! You have successfully completed \'Cybersecurity Awareness & Risk Management Training\' with a rating of 5/5 stars.', 'success', 1, '2026-03-03 18:58:05', 'enrollment', 8),
(105, 1, 'qq', 'ss', 'info', 1, '2026-03-04 07:43:09', 'announcement', NULL),
(106, 2, 'qq', 'ss', 'info', 1, '2026-03-04 07:43:09', 'announcement', NULL),
(107, 3, 'qq', 'ss', 'info', 1, '2026-03-04 07:43:09', 'announcement', NULL),
(108, 10, 'qq', 'ss', 'info', 1, '2026-03-04 07:43:09', 'announcement', NULL),
(109, 12, 'qq', 'ss', 'info', 1, '2026-03-04 07:43:09', 'announcement', NULL),
(111, 14, 'qq', 'ss', 'info', 1, '2026-03-04 07:43:09', 'announcement', NULL),
(112, 1, 'qq', 'eeee', 'info', 1, '2026-03-04 08:44:34', 'announcement', NULL),
(113, 2, 'qq', 'eeee', 'info', 1, '2026-03-04 08:44:34', 'announcement', NULL),
(114, 3, 'qq', 'eeee', 'info', 1, '2026-03-04 08:44:34', 'announcement', NULL),
(115, 10, 'qq', 'eeee', 'info', 1, '2026-03-04 08:44:34', 'announcement', NULL),
(116, 12, 'qq', 'eeee', 'info', 1, '2026-03-04 08:44:34', 'announcement', NULL),
(117, 15, 'qq', 'eeee', 'info', 1, '2026-03-04 08:44:34', 'announcement', NULL),
(118, 14, 'qq', 'eeee', 'info', 1, '2026-03-04 08:44:34', 'announcement', NULL),
(119, 2, 'New Training Available: networking', 'A new training program \'networking\' has been created. Starts on Mar 11, 2026. Check it out and enroll now!', 'info', 1, '2026-03-04 08:57:09', 'training', 6),
(120, 10, 'New Training Available: networking', 'A new training program \'networking\' has been created. Starts on Mar 11, 2026. Check it out and enroll now!', 'info', 1, '2026-03-04 08:57:09', 'training', 6),
(121, 14, 'New Training Available: networking', 'A new training program \'networking\' has been created. Starts on Mar 11, 2026. Check it out and enroll now!', 'info', 1, '2026-03-04 08:57:09', 'training', 6),
(122, 15, 'New Training Available: networking', 'A new training program \'networking\' has been created. Starts on Mar 11, 2026. Check it out and enroll now!', 'info', 1, '2026-03-04 08:57:09', 'training', 6),
(123, 1, 'New Training Enrollment', 'arwa said has requested enrollment in a training program', 'info', 1, '2026-03-04 08:57:28', 'enrollment', 9),
(124, 3, 'New Training Enrollment', 'arwa said has requested enrollment in a training program', 'info', 1, '2026-03-04 08:57:28', 'enrollment', 9),
(125, 12, 'New Training Enrollment', 'arwa said has requested enrollment in a training program', 'info', 1, '2026-03-04 08:57:28', 'enrollment', 9),
(126, 16, 'New Training Enrollment', 'arwa said has requested enrollment in a training program', 'info', 1, '2026-03-04 08:57:28', 'enrollment', 9),
(130, 2, 'New Training Available: wwwwwwwwww', 'A new training program \'wwwwwwwwww\' has been created. Starts on Mar 12, 2026. Check it out and enroll now!', 'info', 1, '2026-03-04 08:58:43', 'training', 7),
(131, 10, 'New Training Available: wwwwwwwwww', 'A new training program \'wwwwwwwwww\' has been created. Starts on Mar 12, 2026. Check it out and enroll now!', 'info', 1, '2026-03-04 08:58:43', 'training', 7),
(132, 14, 'New Training Available: wwwwwwwwww', 'A new training program \'wwwwwwwwww\' has been created. Starts on Mar 12, 2026. Check it out and enroll now!', 'info', 1, '2026-03-04 08:58:43', 'training', 7),
(133, 15, 'New Training Available: wwwwwwwwww', 'A new training program \'wwwwwwwwww\' has been created. Starts on Mar 12, 2026. Check it out and enroll now!', 'info', 1, '2026-03-04 08:58:43', 'training', 7),
(134, 1, 'New Training Enrollment', 'arwa said has requested enrollment in a training program', 'info', 1, '2026-03-04 08:59:10', 'enrollment', 10),
(135, 3, 'New Training Enrollment', 'arwa said has requested enrollment in a training program', 'info', 1, '2026-03-04 08:59:10', 'enrollment', 10),
(136, 12, 'New Training Enrollment', 'arwa said has requested enrollment in a training program', 'info', 1, '2026-03-04 08:59:10', 'enrollment', 10),
(137, 16, 'New Training Enrollment', 'arwa said has requested enrollment in a training program', 'info', 1, '2026-03-04 08:59:10', 'enrollment', 10),
(141, 15, 'Enrollment Request Approved', 'Your enrollment request for \'wwwwwwwwww\' has been approved.', 'success', 1, '2026-03-04 08:59:41', 'enrollment', 10),
(142, 1, 'New Leave Request', 'arwa said has submitted a annual leave request', 'info', 1, '2026-03-04 09:09:00', 'leave', 18),
(143, 3, 'New Leave Request', 'arwa said has submitted a annual leave request', 'info', 1, '2026-03-04 09:09:00', 'leave', 18),
(144, 12, 'New Leave Request', 'arwa said has submitted a annual leave request', 'info', 1, '2026-03-04 09:09:00', 'leave', 18),
(145, 16, 'New Leave Request', 'arwa said has submitted a annual leave request', 'info', 1, '2026-03-04 09:09:00', 'leave', 18),
(149, 15, 'Leave Request Approved', 'Your leave request has been approved by amira basim', 'success', 1, '2026-03-04 09:09:32', 'leave', 18),
(150, 2, 'New Training Available: aa', 'A new training program \'aa\' has been created. Starts on Mar 12, 2026. Check it out and enroll now!', 'info', 1, '2026-03-04 18:46:55', 'training', 8),
(151, 10, 'New Training Available: aa', 'A new training program \'aa\' has been created. Starts on Mar 12, 2026. Check it out and enroll now!', 'info', 1, '2026-03-04 18:46:55', 'training', 8),
(152, 14, 'New Training Available: aa', 'A new training program \'aa\' has been created. Starts on Mar 12, 2026. Check it out and enroll now!', 'info', 1, '2026-03-04 18:46:55', 'training', 8),
(153, 15, 'New Training Available: aa', 'A new training program \'aa\' has been created. Starts on Mar 12, 2026. Check it out and enroll now!', 'info', 1, '2026-03-04 18:46:55', 'training', 8),
(154, 20, 'New Training Available: aa', 'A new training program \'aa\' has been created. Starts on Mar 12, 2026. Check it out and enroll now!', 'info', 1, '2026-03-04 18:46:55', 'training', 8),
(155, 21, 'New Training Available: aa', 'A new training program \'aa\' has been created. Starts on Mar 12, 2026. Check it out and enroll now!', 'info', 1, '2026-03-04 18:46:55', 'training', 8),
(172, 21, 'Password Changed', 'Your password was successfully changed.', 'info', 1, '2026-03-07 21:39:51', NULL, NULL),
(173, 21, 'Password Changed', 'Your password was successfully changed.', 'info', 1, '2026-03-07 21:40:41', NULL, NULL),
(174, 16, 'Password Changed', 'Your password was successfully changed.', 'info', 0, '2026-03-07 21:53:06', NULL, NULL),
(175, 1, 'New Leave Request', 'arwa said has submitted a sick leave request', 'info', 0, '2026-03-13 09:55:01', 'leave', 19),
(176, 3, 'New Leave Request', 'arwa said has submitted a sick leave request', 'info', 1, '2026-03-13 09:55:01', 'leave', 19),
(177, 12, 'New Leave Request', 'arwa said has submitted a sick leave request', 'info', 0, '2026-03-13 09:55:01', 'leave', 19),
(178, 16, 'New Leave Request', 'arwa said has submitted a sick leave request', 'info', 0, '2026-03-13 09:55:01', 'leave', 19),
(182, 1, 'New Leave Request', 'arwa said has submitted a sick leave request', 'info', 0, '2026-03-13 09:55:56', 'leave', 20),
(183, 3, 'New Leave Request', 'arwa said has submitted a sick leave request', 'info', 1, '2026-03-13 09:55:56', 'leave', 20),
(184, 12, 'New Leave Request', 'arwa said has submitted a sick leave request', 'info', 0, '2026-03-13 09:55:56', 'leave', 20),
(185, 16, 'New Leave Request', 'arwa said has submitted a sick leave request', 'info', 0, '2026-03-13 09:55:56', 'leave', 20),
(189, 15, 'Leave Request Approved', 'Your leave request has been approved by amira basim', 'success', 1, '2026-03-13 09:56:34', 'leave', 20),
(190, 15, 'Leave Request Approved', 'Your leave request has been approved by amira basim', 'success', 1, '2026-03-13 09:57:54', 'leave', 19),
(191, 1, 'New Leave Request', 'arwa said has submitted a sick leave request', 'info', 1, '2026-03-13 11:24:33', 'leave', 21),
(192, 3, 'New Leave Request', 'arwa said has submitted a sick leave request', 'info', 1, '2026-03-13 11:24:33', 'leave', 21),
(193, 12, 'New Leave Request', 'arwa said has submitted a sick leave request', 'info', 0, '2026-03-13 11:24:33', 'leave', 21),
(194, 16, 'New Leave Request', 'arwa said has submitted a sick leave request', 'info', 0, '2026-03-13 11:24:33', 'leave', 21),
(198, 15, 'Leave Request Approved', 'Your leave request has been approved by amira basim', 'success', 1, '2026-03-13 11:25:13', 'leave', 21),
(199, 1, 'New Leave Request', 'arwa said has submitted a unpaid leave request', 'info', 0, '2026-03-13 11:26:36', 'leave', 22),
(200, 3, 'New Leave Request', 'arwa said has submitted a unpaid leave request', 'info', 1, '2026-03-13 11:26:36', 'leave', 22),
(201, 12, 'New Leave Request', 'arwa said has submitted a unpaid leave request', 'info', 0, '2026-03-13 11:26:36', 'leave', 22),
(202, 16, 'New Leave Request', 'arwa said has submitted a unpaid leave request', 'info', 0, '2026-03-13 11:26:36', 'leave', 22),
(206, 15, 'Leave Request Rejected', 'Your leave request has been rejected by amira basim', 'error', 1, '2026-03-13 11:26:56', 'leave', 22),
(207, 2, 'New Training Available: Time Management Workshop', 'A new training program \'Time Management Workshop\' has been created. Starts on Mar 19, 2026. Check it out and enroll now!', 'info', 0, '2026-03-13 11:33:39', 'training', 9),
(208, 10, 'New Training Available: Time Management Workshop', 'A new training program \'Time Management Workshop\' has been created. Starts on Mar 19, 2026. Check it out and enroll now!', 'info', 0, '2026-03-13 11:33:39', 'training', 9),
(209, 14, 'New Training Available: Time Management Workshop', 'A new training program \'Time Management Workshop\' has been created. Starts on Mar 19, 2026. Check it out and enroll now!', 'info', 0, '2026-03-13 11:33:39', 'training', 9),
(210, 15, 'New Training Available: Time Management Workshop', 'A new training program \'Time Management Workshop\' has been created. Starts on Mar 19, 2026. Check it out and enroll now!', 'info', 1, '2026-03-13 11:33:39', 'training', 9),
(211, 20, 'New Training Available: Time Management Workshop', 'A new training program \'Time Management Workshop\' has been created. Starts on Mar 19, 2026. Check it out and enroll now!', 'info', 1, '2026-03-13 11:33:39', 'training', 9),
(212, 21, 'New Training Available: Time Management Workshop', 'A new training program \'Time Management Workshop\' has been created. Starts on Mar 19, 2026. Check it out and enroll now!', 'info', 0, '2026-03-13 11:33:39', 'training', 9),
(213, 15, 'Enrollment Approved', 'You have been successfully enrolled in the training program: Time Management Workshop', 'success', 1, '2026-03-13 11:34:23', 'enrollment', 11),
(214, 15, 'Training Completed!', 'Congratulations! You have successfully completed \'Time Management Workshop\' with a rating of 4/5 stars.', 'success', 1, '2026-03-13 11:39:31', 'enrollment', 11),
(215, 1, 'New Training Enrollment', 'salim ofogjfo has requested enrollment in a training program', 'info', 1, '2026-03-14 07:47:28', 'enrollment', 12),
(216, 3, 'New Training Enrollment', 'salim ofogjfo has requested enrollment in a training program', 'info', 1, '2026-03-14 07:47:28', 'enrollment', 12),
(217, 12, 'New Training Enrollment', 'salim ofogjfo has requested enrollment in a training program', 'info', 0, '2026-03-14 07:47:28', 'enrollment', 12),
(218, 16, 'New Training Enrollment', 'salim ofogjfo has requested enrollment in a training program', 'info', 0, '2026-03-14 07:47:28', 'enrollment', 12),
(222, 20, 'Enrollment Request Approved', 'Your enrollment request for \'Time Management Workshop\' has been approved.', 'success', 0, '2026-03-14 07:48:01', 'enrollment', 12),
(223, 1, 'New Leave Request', 'arwa said has submitted a sick leave request', 'info', 0, '2026-03-29 10:53:18', 'leave', 23),
(224, 3, 'New Leave Request', 'arwa said has submitted a sick leave request', 'info', 1, '2026-03-29 10:53:18', 'leave', 23),
(225, 12, 'New Leave Request', 'arwa said has submitted a sick leave request', 'info', 0, '2026-03-29 10:53:18', 'leave', 23),
(226, 16, 'New Leave Request', 'arwa said has submitted a sick leave request', 'info', 0, '2026-03-29 10:53:18', 'leave', 23),
(230, 1, 'New Leave Request', 'arwa said has submitted a sick leave request', 'info', 0, '2026-03-29 11:20:52', 'leave', 24),
(231, 3, 'New Leave Request', 'arwa said has submitted a sick leave request', 'info', 1, '2026-03-29 11:20:52', 'leave', 24),
(232, 12, 'New Leave Request', 'arwa said has submitted a sick leave request', 'info', 0, '2026-03-29 11:20:52', 'leave', 24),
(233, 16, 'New Leave Request', 'arwa said has submitted a sick leave request', 'info', 0, '2026-03-29 11:20:52', 'leave', 24),
(234, 1, 'New Leave Request', 'arwa said has submitted a sick leave request', 'info', 0, '2026-03-30 08:52:58', 'leave', 25),
(235, 3, 'New Leave Request', 'arwa said has submitted a sick leave request', 'info', 1, '2026-03-30 08:52:58', 'leave', 25),
(236, 12, 'New Leave Request', 'arwa said has submitted a sick leave request', 'info', 0, '2026-03-30 08:52:58', 'leave', 25),
(237, 16, 'New Leave Request', 'arwa said has submitted a sick leave request', 'info', 0, '2026-03-30 08:52:58', 'leave', 25),
(255, 3, 'Training Reminder', 'the training will start today', 'info', 1, '2026-04-10 08:19:05', NULL, NULL),
(258, 3, 'Training Reminder', 'the training will start today', 'info', 1, '2026-04-10 10:49:08', NULL, NULL),
(266, 1, 'New Leave Request', 'arwa said has submitted a annual leave request', 'info', 0, '2026-04-10 13:07:00', 'leave', 26),
(267, 3, 'New Leave Request', 'arwa said has submitted a annual leave request', 'info', 1, '2026-04-10 13:07:00', 'leave', 26),
(268, 12, 'New Leave Request', 'arwa said has submitted a annual leave request', 'info', 0, '2026-04-10 13:07:00', 'leave', 26),
(269, 16, 'New Leave Request', 'arwa said has submitted a annual leave request', 'info', 0, '2026-04-10 13:07:00', 'leave', 26),
(270, 1, 'New Training Enrollment', 'arwa said has requested enrollment in a training program', 'info', 0, '2026-05-02 05:45:48', 'enrollment', 13),
(271, 3, 'New Training Enrollment', 'arwa said has requested enrollment in a training program', 'info', 1, '2026-05-02 05:45:48', 'enrollment', 13),
(272, 12, 'New Training Enrollment', 'arwa said has requested enrollment in a training program', 'info', 0, '2026-05-02 05:45:48', 'enrollment', 13),
(273, 16, 'New Training Enrollment', 'arwa said has requested enrollment in a training program', 'info', 0, '2026-05-02 05:45:48', 'enrollment', 13),
(274, 2, 'New Training Available: Software engneering', 'A new training program \'Software engneering\' has been created. Starts on May 07, 2026. Check it out and enroll now!', 'info', 0, '2026-05-06 19:06:16', 'training', 10),
(275, 10, 'New Training Available: Software engneering', 'A new training program \'Software engneering\' has been created. Starts on May 07, 2026. Check it out and enroll now!', 'info', 0, '2026-05-06 19:06:16', 'training', 10),
(276, 12, 'New Training Available: Software engneering', 'A new training program \'Software engneering\' has been created. Starts on May 07, 2026. Check it out and enroll now!', 'info', 0, '2026-05-06 19:06:16', 'training', 10),
(277, 14, 'New Training Available: Software engneering', 'A new training program \'Software engneering\' has been created. Starts on May 07, 2026. Check it out and enroll now!', 'info', 0, '2026-05-06 19:06:16', 'training', 10),
(278, 15, 'New Training Available: Software engneering', 'A new training program \'Software engneering\' has been created. Starts on May 07, 2026. Check it out and enroll now!', 'info', 1, '2026-05-06 19:06:16', 'training', 10),
(279, 20, 'New Training Available: Software engneering', 'A new training program \'Software engneering\' has been created. Starts on May 07, 2026. Check it out and enroll now!', 'info', 0, '2026-05-06 19:06:16', 'training', 10),
(280, 21, 'New Training Available: Software engneering', 'A new training program \'Software engneering\' has been created. Starts on May 07, 2026. Check it out and enroll now!', 'info', 0, '2026-05-06 19:06:16', 'training', 10),
(281, 2, 'New Training Available: Software engneering', 'A new training program \'Software engneering\' has been created. Starts on May 07, 2026. Check it out and enroll now!', 'info', 0, '2026-05-06 19:13:48', 'training', 11),
(282, 10, 'New Training Available: Software engneering', 'A new training program \'Software engneering\' has been created. Starts on May 07, 2026. Check it out and enroll now!', 'info', 0, '2026-05-06 19:13:48', 'training', 11),
(283, 12, 'New Training Available: Software engneering', 'A new training program \'Software engneering\' has been created. Starts on May 07, 2026. Check it out and enroll now!', 'info', 0, '2026-05-06 19:13:48', 'training', 11),
(284, 14, 'New Training Available: Software engneering', 'A new training program \'Software engneering\' has been created. Starts on May 07, 2026. Check it out and enroll now!', 'info', 0, '2026-05-06 19:13:48', 'training', 11),
(285, 15, 'New Training Available: Software engneering', 'A new training program \'Software engneering\' has been created. Starts on May 07, 2026. Check it out and enroll now!', 'info', 1, '2026-05-06 19:13:48', 'training', 11),
(286, 20, 'New Training Available: Software engneering', 'A new training program \'Software engneering\' has been created. Starts on May 07, 2026. Check it out and enroll now!', 'info', 0, '2026-05-06 19:13:48', 'training', 11),
(287, 21, 'New Training Available: Software engneering', 'A new training program \'Software engneering\' has been created. Starts on May 07, 2026. Check it out and enroll now!', 'info', 0, '2026-05-06 19:13:48', 'training', 11),
(288, 1, 'New Training Enrollment', 'arwa said has requested enrollment in a training program', 'info', 0, '2026-05-06 20:18:18', 'enrollment', 14),
(289, 3, 'New Training Enrollment', 'arwa said has requested enrollment in a training program', 'info', 1, '2026-05-06 20:18:18', 'enrollment', 14),
(290, 16, 'New Training Enrollment', 'arwa said has requested enrollment in a training program', 'info', 0, '2026-05-06 20:18:18', 'enrollment', 14),
(291, 15, 'Training Completed!', 'Congratulations! You have successfully completed \'Risk Management Training\' with a rating of 5/5 stars.', 'success', 0, '2026-05-07 06:24:23', 'enrollment', 7);

-- --------------------------------------------------------

--
-- Table structure for table `progress_tracking`
--

CREATE TABLE `progress_tracking` (
  `progress_id` int(11) NOT NULL,
  `employee_id` int(11) NOT NULL,
  `training_id` int(11) NOT NULL,
  `milestone_id` int(11) DEFAULT NULL,
  `milestone_title` varchar(255) DEFAULT NULL,
  `milestone` varchar(200) DEFAULT NULL,
  `completion_percentage` decimal(5,2) DEFAULT 0.00,
  `score` decimal(5,2) DEFAULT NULL,
  `last_updated` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `notes` text DEFAULT NULL,
  `evaluation_period` varchar(50) DEFAULT NULL,
  `performance_goal` text DEFAULT NULL,
  `kpi_score` decimal(5,2) DEFAULT NULL,
  `performance_rating` varchar(50) DEFAULT NULL,
  `evaluator_id` int(11) DEFAULT NULL,
  `evaluation_date` date DEFAULT NULL,
  `performance_status` enum('excellent','good','average','needs_improvement','poor') DEFAULT 'average'
) ;

--
-- Dumping data for table `progress_tracking`
--

INSERT INTO `progress_tracking` (`progress_id`, `employee_id`, `training_id`, `milestone_id`, `milestone_title`, `milestone`, `completion_percentage`, `score`, `last_updated`, `notes`, `evaluation_period`, `performance_goal`, `kpi_score`, `performance_rating`, `evaluator_id`, `evaluation_date`, `performance_status`) VALUES
(1, 2, 2, NULL, NULL, NULL, 88.00, NULL, '2026-02-19 17:54:19', '', NULL, NULL, NULL, NULL, 3, NULL, 'average'),
(2, 12, 1, NULL, NULL, NULL, 0.00, NULL, '2026-02-19 19:14:28', '', NULL, NULL, NULL, NULL, 3, '2026-02-19', 'excellent'),
(6, 10, 2, 2, 'coplete task one', NULL, 60.00, 88.00, '2026-05-06 18:42:37', '222', NULL, NULL, NULL, NULL, 3, '2026-02-27', 'good'),
(7, 14, 2, 2, 'coplete task one', NULL, 40.00, 30.00, '2026-05-06 18:44:23', '32', NULL, NULL, NULL, NULL, 3, '2026-05-06', 'poor'),
(8, 1, 2, 2, 'coplete task one', NULL, 0.00, NULL, '2026-05-06 18:42:37', NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'average'),
(9, 15, 2, 2, 'coplete task one', NULL, 100.00, NULL, '2026-05-06 20:19:11', '', NULL, NULL, NULL, NULL, NULL, NULL, 'average'),
(10, 15, 4, 5, 'Complete Introduction to Cybersecurity (Required)', NULL, 100.00, NULL, '2026-04-11 10:29:22', '', NULL, NULL, NULL, NULL, NULL, NULL, 'average'),
(16, 15, 5, 9, 'Complete Introduction to Cybersecurity (Required)', NULL, 55.00, 22.00, '2026-03-04 09:04:50', '', NULL, NULL, NULL, NULL, 3, '2026-03-04', 'poor'),
(79, 15, 4, 7, 'Complete Risk Assessment Workshop (Required)', NULL, 100.00, NULL, '2026-04-11 10:29:23', '', NULL, NULL, NULL, NULL, NULL, NULL, 'average'),
(80, 15, 4, 8, 'Submit Final Practical Assignment (Required)', NULL, 100.00, NULL, '2026-04-11 10:29:23', '', NULL, NULL, NULL, NULL, NULL, NULL, 'average'),
(81, 15, 4, 13, 'Finish Phishing & Social Engineering Module', NULL, 100.00, NULL, '2026-04-11 10:29:23', '', NULL, NULL, NULL, NULL, NULL, NULL, 'average'),
(82, 15, 4, 16, 'test', NULL, 0.00, NULL, '2026-04-11 10:29:23', '', NULL, NULL, NULL, NULL, NULL, NULL, 'average'),
(83, 15, 5, 10, 'Finish Phishing & Social Engineering Module (Required)', NULL, 65.00, 60.00, '2026-03-04 17:50:41', 'ww', NULL, NULL, NULL, NULL, 3, '2026-03-04', 'good'),
(84, 15, 5, 11, 'Complete Risk Assessment Workshop (Required)', NULL, 100.00, NULL, '2026-03-03 19:41:08', '0\n0\n0\n000', NULL, NULL, NULL, NULL, NULL, NULL, 'average'),
(85, 15, 5, 12, 'Submit Final Practical Assignment (Required)', NULL, 0.00, NULL, '2026-03-03 19:41:08', '0\n0\n0\n000', NULL, NULL, NULL, NULL, NULL, NULL, 'average'),
(86, 15, 2, 17, 'attend the meeting', NULL, 0.00, NULL, '2026-05-06 20:19:11', 'ok', NULL, NULL, NULL, NULL, NULL, NULL, 'average'),
(87, 15, 7, 20, 'comlete the tasks', NULL, 100.00, NULL, '2026-05-07 06:12:27', '', NULL, NULL, NULL, NULL, NULL, NULL, 'average'),
(88, 15, 9, 21, 'Introduction to Time Management', NULL, 100.00, 75.00, '2026-05-06 19:09:13', 'Good performance overall. Completed the milestone on time and demonstrated solid understanding of the concepts. Keep improving attention to detail for even better results.Good performance overall. Completed the milestone on time and demonstrated solid understanding of the concepts. Keep improving attention to detail for even better results.', NULL, NULL, NULL, NULL, 3, '2026-03-13', 'good'),
(89, 15, 9, 22, 'Prioritization Techniques', NULL, 100.00, NULL, '2026-05-06 19:09:13', '', NULL, NULL, NULL, NULL, NULL, NULL, 'average'),
(90, 20, 9, 21, 'Introduction to Time Management', NULL, 0.00, NULL, '2026-03-14 07:48:01', NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'average'),
(91, 20, 9, 22, 'Prioritization Techniques', NULL, 0.00, NULL, '2026-03-14 07:48:01', NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'average'),
(92, 15, 7, 23, 'complete the final project', NULL, 0.00, NULL, '2026-05-07 06:12:27', '', NULL, NULL, NULL, NULL, NULL, NULL, 'average');

-- --------------------------------------------------------

--
-- Table structure for table `training_departments`
--

CREATE TABLE `training_departments` (
  `training_id` int(11) NOT NULL,
  `department_id` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `training_milestones`
--

CREATE TABLE `training_milestones` (
  `milestone_id` int(11) NOT NULL,
  `training_id` int(11) NOT NULL,
  `milestone_title` varchar(255) NOT NULL,
  `milestone_order` int(11) DEFAULT 0,
  `is_required` tinyint(1) DEFAULT 1,
  `created_date` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `training_milestones`
--

INSERT INTO `training_milestones` (`milestone_id`, `training_id`, `milestone_title`, `milestone_order`, `is_required`, `created_date`) VALUES
(1, 1, 'w2223', 1, 1, '2026-02-19 19:27:46'),
(2, 2, 'coplete task one', 1, 1, '2026-02-19 19:34:28'),
(3, 1, 'w422', 2, 1, '2026-02-27 09:18:28'),
(5, 4, 'Complete Introduction to Cybersecurity (Required)', 1, 1, '2026-02-28 22:11:15'),
(7, 4, 'Complete Risk Assessment Workshop (Required)', 2, 1, '2026-02-28 22:11:15'),
(8, 4, 'Submit Final Practical Assignment (Required)', 3, 1, '2026-02-28 22:11:15'),
(9, 5, 'Complete Introduction to Cybersecurity (Required)', 1, 1, '2026-02-28 22:19:57'),
(10, 5, 'Finish Phishing & Social Engineering Module (Required)', 2, 1, '2026-02-28 22:19:57'),
(11, 5, 'Complete Risk Assessment Workshop (Required)', 3, 1, '2026-02-28 22:19:57'),
(12, 5, 'Submit Final Practical Assignment (Required)', 4, 1, '2026-02-28 22:19:57'),
(13, 4, 'Finish Phishing & Social Engineering Module', 4, 1, '2026-02-28 22:21:16'),
(16, 4, 'test', 5, 1, '2026-03-03 08:10:26'),
(17, 2, 'attend the meeting', 2, 1, '2026-03-03 08:10:46'),
(18, 6, 'cddsdscdds', 1, 1, '2026-03-04 08:57:09'),
(19, 6, 'dqdqde', 2, 1, '2026-03-04 08:57:09'),
(20, 7, 'comlete the tasks', 3, 1, '2026-03-04 08:58:43'),
(21, 9, 'Introduction to Time Management', 1, 1, '2026-03-13 11:33:39'),
(22, 9, 'Prioritization Techniques', 2, 1, '2026-03-13 11:34:03'),
(23, 7, 'complete the final project', 5, 1, '2026-05-06 18:22:20'),
(34, 10, 'aaa', 1, 1, '2026-05-06 19:06:16'),
(35, 10, 'a', 2, 1, '2026-05-06 19:06:16'),
(36, 11, 'aaa', 1, 1, '2026-05-06 19:13:48'),
(37, 11, 'a', 2, 1, '2026-05-06 19:13:48');

-- --------------------------------------------------------

--
-- Table structure for table `training_program`
--

CREATE TABLE `training_program` (
  `training_id` int(11) NOT NULL,
  `program_name` varchar(200) NOT NULL,
  `description` text DEFAULT NULL,
  `start_date` date NOT NULL,
  `end_date` date NOT NULL,
  `capacity` int(11) DEFAULT 0,
  `enrolled_count` int(11) DEFAULT 0,
  `prerequisites` text DEFAULT NULL,
  `status` enum('upcoming','ongoing','completed','cancelled') DEFAULT 'upcoming',
  `created_by` int(11) DEFAULT NULL,
  `created_date` timestamp NOT NULL DEFAULT current_timestamp()
) ;

--
-- Dumping data for table `training_program`
--

INSERT INTO `training_program` (`training_id`, `program_name`, `description`, `start_date`, `end_date`, `capacity`, `enrolled_count`, `prerequisites`, `status`, `created_by`, `created_date`) VALUES
(1, 'qq11', 'qq', '2026-02-10', '2026-02-27', 1, 1, '112', 'ongoing', 3, '2026-02-12 13:01:18'),
(2, 'Professional Development Training Program', 'This program is designed to enhance employees’ professional skills and improve overall performance within the organization. It focuses on developing communication, leadership, problem-solving, and teamwork skills to support organizational growth and efficiency.', '2026-02-26', '2026-03-30', 22, 12, 'Basic understanding of workplace policies and procedures. Participants should have at least 6 months of experience within the organization.', 'upcoming', 3, '2026-02-19 17:26:30'),
(4, 'Risk Management Training', 'This training program is designed to enhance employees’ awareness of cybersecurity threats and teach best practices for risk management, data protection, and incident response within the organization. 4', '2026-03-28', '2026-04-30', 24, 1, 'Basic computer skills and general understanding of workplace IT systems.', 'ongoing', 3, '2026-02-28 22:11:15'),
(5, 'Cybersecurity Awareness & Risk Management Training', 'This training program is designed to enhance employees’ awareness of cybersecurity threats and teach best practices for risk management, data protection, and incident response within the organization.', '2026-03-28', '2026-04-30', 24, 2, 'Basic computer skills and general understanding of workplace IT systems.', 'upcoming', 3, '2026-02-28 22:19:57'),
(6, 'networking', 'wwwww', '2026-03-11', '2026-03-28', 31, 0, 'xscdcd', 'upcoming', 3, '2026-03-04 08:57:09'),
(7, 'Training Program', 'Training Program', '2026-03-12', '2026-03-25', 44, 1, 'wee', 'upcoming', 3, '2026-03-04 08:58:43'),
(8, 'aa', 'aa', '2026-03-12', '2026-03-18', 44, 0, '', 'upcoming', 3, '2026-03-04 18:46:55'),
(9, 'Time Management Workshop', 'A training program to improve personal productivity, planning, and time management skills.', '2026-03-19', '2026-03-31', 28, 2, 'Basic knowledge of workplace tasks and personal scheduling', 'upcoming', 3, '2026-03-13 11:33:39'),
(10, 'Software engneering', 'basic knowledge about Software engineering', '2026-05-07', '2026-05-28', 11, 0, 'aaaaaaaa', 'upcoming', 3, '2026-05-06 19:06:16'),
(11, 'Software engneering', 'basic knowledge about Software engineering', '2026-05-07', '2026-05-28', 11, 0, 'aaaaaaaa', 'upcoming', 3, '2026-05-06 19:13:48');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `certificate`
--
ALTER TABLE `certificate`
  ADD PRIMARY KEY (`certificate_id`),
  ADD UNIQUE KEY `verification_code` (`verification_code`),
  ADD KEY `idx_employee` (`employee_id`),
  ADD KEY `idx_training` (`training_id`),
  ADD KEY `idx_verification` (`verification_code`);

--
-- Indexes for table `department`
--
ALTER TABLE `department`
  ADD PRIMARY KEY (`department_id`),
  ADD UNIQUE KEY `department_name` (`department_name`);

--
-- Indexes for table `employee`
--
ALTER TABLE `employee`
  ADD PRIMARY KEY (`employee_id`),
  ADD UNIQUE KEY `email` (`email`),
  ADD KEY `idx_department` (`department_id`),
  ADD KEY `idx_email` (`email`);

--
-- Indexes for table `enrollment`
--
ALTER TABLE `enrollment`
  ADD PRIMARY KEY (`enrollment_id`),
  ADD UNIQUE KEY `unique_enrollment` (`employee_id`,`training_id`),
  ADD KEY `training_id` (`training_id`),
  ADD KEY `idx_enrollment_status` (`status`),
  ADD KEY `idx_employee_training` (`employee_id`,`training_id`),
  ADD KEY `evaluated_by` (`evaluated_by`),
  ADD KEY `approved_by` (`approved_by`);

--
-- Indexes for table `leave_request`
--
ALTER TABLE `leave_request`
  ADD PRIMARY KEY (`leave_id`),
  ADD KEY `idx_employee_status` (`employee_id`,`status`),
  ADD KEY `idx_dates` (`start_date`,`end_date`),
  ADD KEY `idx_approver` (`approved_by`);

--
-- Indexes for table `notification`
--
ALTER TABLE `notification`
  ADD PRIMARY KEY (`notification_id`),
  ADD KEY `idx_employee_read` (`employee_id`,`is_read`),
  ADD KEY `idx_created_date` (`created_date`);

--
-- Indexes for table `progress_tracking`
--
ALTER TABLE `progress_tracking`
  ADD PRIMARY KEY (`progress_id`),
  ADD UNIQUE KEY `unique_employee_training_milestone` (`employee_id`,`training_id`,`milestone_id`),
  ADD KEY `training_id` (`training_id`),
  ADD KEY `evaluator_id` (`evaluator_id`),
  ADD KEY `idx_progress` (`employee_id`,`training_id`),
  ADD KEY `milestone_id` (`milestone_id`);

--
-- Indexes for table `training_departments`
--
ALTER TABLE `training_departments`
  ADD PRIMARY KEY (`training_id`,`department_id`),
  ADD KEY `department_id` (`department_id`);

--
-- Indexes for table `training_milestones`
--
ALTER TABLE `training_milestones`
  ADD PRIMARY KEY (`milestone_id`),
  ADD KEY `idx_training` (`training_id`);

--
-- Indexes for table `training_program`
--
ALTER TABLE `training_program`
  ADD PRIMARY KEY (`training_id`),
  ADD KEY `created_by` (`created_by`),
  ADD KEY `idx_status` (`status`),
  ADD KEY `idx_dates` (`start_date`,`end_date`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `certificate`
--
ALTER TABLE `certificate`
  MODIFY `certificate_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `department`
--
ALTER TABLE `department`
  MODIFY `department_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=12;

--
-- AUTO_INCREMENT for table `employee`
--
ALTER TABLE `employee`
  MODIFY `employee_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=23;

--
-- AUTO_INCREMENT for table `enrollment`
--
ALTER TABLE `enrollment`
  MODIFY `enrollment_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `leave_request`
--
ALTER TABLE `leave_request`
  MODIFY `leave_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `notification`
--
ALTER TABLE `notification`
  MODIFY `notification_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=292;

--
-- AUTO_INCREMENT for table `progress_tracking`
--
ALTER TABLE `progress_tracking`
  MODIFY `progress_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `training_milestones`
--
ALTER TABLE `training_milestones`
  MODIFY `milestone_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=38;

--
-- AUTO_INCREMENT for table `training_program`
--
ALTER TABLE `training_program`
  MODIFY `training_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `certificate`
--
ALTER TABLE `certificate`
  ADD CONSTRAINT `certificate_ibfk_1` FOREIGN KEY (`employee_id`) REFERENCES `employee` (`employee_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `certificate_ibfk_2` FOREIGN KEY (`training_id`) REFERENCES `training_program` (`training_id`) ON DELETE CASCADE;

--
-- Constraints for table `employee`
--
ALTER TABLE `employee`
  ADD CONSTRAINT `employee_ibfk_1` FOREIGN KEY (`department_id`) REFERENCES `department` (`department_id`) ON DELETE CASCADE;

--
-- Constraints for table `enrollment`
--
ALTER TABLE `enrollment`
  ADD CONSTRAINT `enrollment_ibfk_1` FOREIGN KEY (`employee_id`) REFERENCES `employee` (`employee_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `enrollment_ibfk_2` FOREIGN KEY (`training_id`) REFERENCES `training_program` (`training_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `enrollment_ibfk_3` FOREIGN KEY (`evaluated_by`) REFERENCES `employee` (`employee_id`) ON DELETE SET NULL,
  ADD CONSTRAINT `enrollment_ibfk_4` FOREIGN KEY (`approved_by`) REFERENCES `employee` (`employee_id`) ON DELETE SET NULL;

--
-- Constraints for table `leave_request`
--
ALTER TABLE `leave_request`
  ADD CONSTRAINT `leave_request_ibfk_1` FOREIGN KEY (`employee_id`) REFERENCES `employee` (`employee_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `leave_request_ibfk_2` FOREIGN KEY (`approved_by`) REFERENCES `employee` (`employee_id`) ON DELETE SET NULL;

--
-- Constraints for table `notification`
--
ALTER TABLE `notification`
  ADD CONSTRAINT `notification_ibfk_1` FOREIGN KEY (`employee_id`) REFERENCES `employee` (`employee_id`) ON DELETE CASCADE;

--
-- Constraints for table `progress_tracking`
--
ALTER TABLE `progress_tracking`
  ADD CONSTRAINT `progress_tracking_ibfk_1` FOREIGN KEY (`employee_id`) REFERENCES `employee` (`employee_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `progress_tracking_ibfk_2` FOREIGN KEY (`training_id`) REFERENCES `training_program` (`training_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `progress_tracking_ibfk_3` FOREIGN KEY (`evaluator_id`) REFERENCES `employee` (`employee_id`) ON DELETE SET NULL,
  ADD CONSTRAINT `progress_tracking_ibfk_4` FOREIGN KEY (`milestone_id`) REFERENCES `training_milestones` (`milestone_id`) ON DELETE SET NULL;

--
-- Constraints for table `training_departments`
--
ALTER TABLE `training_departments`
  ADD CONSTRAINT `training_departments_ibfk_1` FOREIGN KEY (`training_id`) REFERENCES `training_program` (`training_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `training_departments_ibfk_2` FOREIGN KEY (`department_id`) REFERENCES `department` (`department_id`) ON DELETE CASCADE;

--
-- Constraints for table `training_milestones`
--
ALTER TABLE `training_milestones`
  ADD CONSTRAINT `training_milestones_ibfk_1` FOREIGN KEY (`training_id`) REFERENCES `training_program` (`training_id`) ON DELETE CASCADE;

--
-- Constraints for table `training_program`
--
ALTER TABLE `training_program`
  ADD CONSTRAINT `training_program_ibfk_1` FOREIGN KEY (`created_by`) REFERENCES `employee` (`employee_id`) ON DELETE SET NULL;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
