<?php
session_start();

// Database configuration
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'peertutor_db');

// Create connection
$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Check if user is logged in
if (!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true) {
    header("location: login.php");
    exit;
}

// Get current user data
$user_id = $_SESSION["id"];
$user_role = $_SESSION["role"];
$user_name = $_SESSION["full_name"];
$user_email = $_SESSION["email"];
$user_avatar = $_SESSION["avatar"] ?? null;

// Fetch user statistics based on role
$stats = [];

if ($user_role == 'student') {
    // Student statistics
    $stats_sql = "SELECT 
                    COUNT(DISTINCT s.id) as total_sessions,
                    COUNT(DISTINCT CASE WHEN s.status = 'completed' THEN s.id END) as completed_sessions,
                    COUNT(DISTINCT CASE WHEN s.status = 'pending' THEN s.id END) as pending_sessions,
                    COUNT(DISTINCT CASE WHEN s.status = 'confirmed' AND s.session_date >= CURDATE() THEN s.id END) as upcoming_sessions,
                    COALESCE(SUM(s.duration), 0) as total_hours,
                    COUNT(DISTINCT s.tutor_id) as total_tutors,
                    COALESCE(AVG(r.rating), 0) as average_rating
                  FROM sessions s
                  LEFT JOIN reviews r ON s.id = r.session_id AND r.student_id = s.student_id
                  WHERE s.student_id = ?";
    
    $stmt = $conn->prepare($stats_sql);
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $stats = $result->fetch_assoc();
    $stmt->close();
    
    // Fetch upcoming sessions for student
    $sessions_sql = "SELECT s.*, 
                     u.full_name as tutor_name, u.avatar as tutor_avatar,
                     sub.name as subject_name
                     FROM sessions s
                     INNER JOIN users u ON s.tutor_id = u.id
                     LEFT JOIN subjects sub ON s.subject_id = sub.id
                     WHERE s.student_id = ? 
                     AND s.session_date >= CURDATE() 
                     AND s.status IN ('pending', 'confirmed')
                     ORDER BY s.session_date ASC, s.start_time ASC
                     LIMIT 5";
    
    $stmt = $conn->prepare($sessions_sql);
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $upcoming_sessions = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    
} else if ($user_role == 'tutor') {
    // Tutor statistics
    $stats_sql = "SELECT 
                    COUNT(DISTINCT s.id) as total_sessions,
                    COUNT(DISTINCT CASE WHEN s.status = 'completed' THEN s.id END) as completed_sessions,
                    COUNT(DISTINCT CASE WHEN s.status = 'pending' THEN s.id END) as pending_requests,
                    COUNT(DISTINCT CASE WHEN s.status = 'confirmed' AND s.session_date >= CURDATE() THEN s.id END) as upcoming_sessions,
                    COALESCE(SUM(s.duration), 0) as total_hours,
                    COUNT(DISTINCT s.student_id) as total_students,
                    COALESCE(AVG(r.rating), 0) as average_rating,
                    COUNT(DISTINCT r.id) as total_reviews
                  FROM sessions s
                  LEFT JOIN reviews r ON s.id = r.session_id AND r.tutor_id = s.tutor_id
                  WHERE s.tutor_id = ?";
    
    $stmt = $conn->prepare($stats_sql);
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $stats = $result->fetch_assoc();
    $stmt->close();
    
    // Fetch upcoming sessions for tutor
    $sessions_sql = "SELECT s.*, 
                     u.full_name as student_name, u.avatar as student_avatar,
                     sub.name as subject_name
                     FROM sessions s
                     INNER JOIN users u ON s.student_id = u.id
                     LEFT JOIN subjects sub ON s.subject_id = sub.id
                     WHERE s.tutor_id = ? 
                     AND s.session_date >= CURDATE() 
                     AND s.status IN ('pending', 'confirmed')
                     ORDER BY s.session_date ASC, s.start_time ASC
                     LIMIT 5";
    
    $stmt = $conn->prepare($sessions_sql);
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $upcoming_sessions = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    
    // Fetch pending tutor applications if any
    $applications_sql = "SELECT COUNT(*) as pending_count FROM tutor_applications WHERE user_id = ? AND status = 'pending'";
    $stmt = $conn->prepare($applications_sql);
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $pending_application = $result->fetch_assoc()['pending_count'] > 0;
    $stmt->close();
}

// Fetch recent messages
$messages_sql = "SELECT m.*, 
                 u.full_name as sender_name, u.avatar as sender_avatar,
                 c.id as conversation_id
                 FROM messages m
                 INNER JOIN conversations c ON m.conversation_id = c.id
                 INNER JOIN users u ON m.sender_id = u.id
                 WHERE c.participant_ids LIKE ?
                 ORDER BY m.created_at DESC
                 LIMIT 5";

$search_term = '%' . $user_id . '%';
$stmt = $conn->prepare($messages_sql);
$stmt->bind_param("s", $search_term);
$stmt->execute();
$recent_messages = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Fetch unread message count
$unread_sql = "SELECT COUNT(*) as unread_count 
               FROM messages m
               INNER JOIN conversations c ON m.conversation_id = c.id
               WHERE c.participant_ids LIKE ? 
               AND m.sender_id != ? 
               AND m.is_read = 0";

$stmt = $conn->prepare($unread_sql);
$stmt->bind_param("si", $search_term, $user_id);
$stmt->execute();
$result = $stmt->get_result();
$unread_count = $result->fetch_assoc()['unread_count'];
$stmt->close();

// Fetch tutor applications if user is admin
$applications = [];
if ($user_role == 'admin') {
    $apps_sql = "SELECT a.*, u.full_name, u.email, u.avatar,
                 GROUP_CONCAT(s.name SEPARATOR ', ') as subjects
                 FROM tutor_applications a
                 INNER JOIN users u ON a.user_id = u.id
                 LEFT JOIN tutor_application_subjects tas ON a.id = tas.application_id
                 LEFT JOIN subjects s ON tas.subject_id = s.id
                 WHERE a.status = 'pending'
                 GROUP BY a.id
                 ORDER BY a.created_at DESC
                 LIMIT 5";
    
    $result = $conn->query($apps_sql);
    if ($result) {
        $applications = $result->fetch_all(MYSQLI_ASSOC);
    }
}

// Handle session actions (confirm/cancel)
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['session_action'])) {
    $session_id = intval($_POST['session_id']);
    $action = $_POST['action'];
    
    // Verify session ownership
    $check_sql = "SELECT id FROM sessions WHERE id = ? AND (" . 
                 ($user_role == 'tutor' ? "tutor_id" : "student_id") . " = ?";
    $stmt = $conn->prepare($check_sql);
    $stmt->bind_param("ii", $session_id, $user_id);
    $stmt->execute();
    $stmt->store_result();
    
    if ($stmt->num_rows == 1) {
        $stmt->close();
        
        if ($action == 'confirm' && $user_role == 'tutor') {
            $update_sql = "UPDATE sessions SET status = 'confirmed' WHERE id = ?";
            $update_stmt = $conn->prepare($update_sql);
            $update_stmt->bind_param("i", $session_id);
            $update_stmt->execute();
            $update_stmt->close();
            
            // Send notification to student
            $notify_sql = "INSERT INTO notifications (user_id, type, content, related_id) 
                          SELECT student_id, 'session_confirmed', 'Your session has been confirmed', id 
                          FROM sessions WHERE id = ?";
            $notify_stmt = $conn->prepare($notify_sql);
            $notify_stmt->bind_param("i", $session_id);
            $notify_stmt->execute();
            $notify_stmt->close();
            
        } elseif ($action == 'cancel') {
            $update_sql = "UPDATE sessions SET status = 'cancelled', cancellation_reason = ?, cancelled_by = ?, cancelled_at = NOW() WHERE id = ?";
            $reason = $_POST['cancellation_reason'] ?? '';
            $update_stmt = $conn->prepare($update_sql);
            $update_stmt->bind_param("ssi", $reason, $user_role, $session_id);
            $update_stmt->execute();
            $update_stmt->close();
            
            // Send notification to other party
            $other_party = $user_role == 'tutor' ? 'student_id' : 'tutor_id';
            $notify_sql = "INSERT INTO notifications (user_id, type, content, related_id) 
                          SELECT $other_party, 'session_cancelled', 'Your session has been cancelled', id 
                          FROM sessions WHERE id = ?";
            $notify_stmt = $conn->prepare($notify_sql);
            $notify_stmt->bind_param("i", $session_id);
            $notify_stmt->execute();
            $notify_stmt->close();
        }
        
        // Refresh the page to show updated data
        header("location: dashboard.php");
        exit;
    }
    $stmt->close();
}

// Close connection
$conn->close();

// Helper function to format time
function formatTime($time) {
    return date('g:i A', strtotime($time));
}

// Helper function to format date
function formatDate($date) {
    return date('M j, Y', strtotime($date));
}

// Helper function to get time ago
function timeAgo($datetime) {
    $time = strtotime($datetime);
    $now = time();
    $diff = $now - $time;
    
    if ($diff < 60) {
        return 'just now';
    } elseif ($diff < 3600) {
        $mins = floor($diff / 60);
        return $mins . ' minute' . ($mins > 1 ? 's' : '') . ' ago';
    } elseif ($diff < 86400) {
        $hours = floor($diff / 3600);
        return $hours . ' hour' . ($hours > 1 ? 's' : '') . ' ago';
    } elseif ($diff < 604800) {
        $days = floor($diff / 86400);
        return $days . ' day' . ($days > 1 ? 's' : '') . ' ago';
    } else {
        return date('M j', $time);
    }
}

// Helper function to get status badge class
function getStatusBadgeClass($status) {
    $classes = [
        'pending' => 'status-pending',
        'confirmed' => 'status-confirmed',
        'completed' => 'status-completed',
        'cancelled' => 'status-cancelled'
    ];
    return $classes[$status] ?? 'status-pending';
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - PeerTutor</title>
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        :root {
            --primary: #4f46e5;
            --primary-dark: #4338ca;
            --primary-light: #818cf8;
            --primary-soft: #eef2ff;
            --secondary: #10b981;
            --secondary-dark: #059669;
            --danger: #ef4444;
            --warning: #f59e0b;
            --dark: #1f2937;
            --dark-soft: #374151;
            --gray: #6b7280;
            --gray-soft: #9ca3af;
            --light: #e5e7eb;
            --light-soft: #f3f4f6;
            --white: #ffffff;
            --bg-light: #f9fafb;
            --shadow: 0 4px 6px -1px rgba(0,0,0,0.1);
            --shadow-lg: 0 10px 25px -5px rgba(0,0,0,0.1);
            --radius: 12px;
            --radius-full: 9999px;
            --sidebar-width: 280px;
        }

        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: var(--bg-light);
            color: var(--dark);
            line-height: 1.6;
        }

        /* Dashboard Layout */
        .dashboard {
            display: flex;
            min-height: 100vh;
        }

        /* Sidebar */
        .sidebar {
            width: var(--sidebar-width);
            background: var(--white);
            box-shadow: var(--shadow);
            position: fixed;
            height: 100vh;
            overflow-y: auto;
            transition: all 0.3s ease;
            z-index: 100;
        }

        .sidebar-header {
            padding: 30px 20px;
            border-bottom: 1px solid var(--light);
        }

        .logo {
            font-size: 1.8rem;
            font-weight: 700;
            text-decoration: none;
            color: var(--dark);
            display: block;
            margin-bottom: 20px;
        }

        .logo span {
            color: var(--primary);
        }

        /* User Info in Sidebar */
        .sidebar-user {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .user-avatar {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--white);
            font-weight: 600;
            font-size: 1.2rem;
            position: relative;
            overflow: hidden;
        }

        .user-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .user-status {
            position: absolute;
            bottom: 2px;
            right: 2px;
            width: 12px;
            height: 12px;
            border-radius: 50%;
            border: 2px solid var(--white);
        }

        .user-status.online {
            background: var(--secondary);
        }

        .user-details h4 {
            font-size: 1rem;
            margin-bottom: 2px;
        }

        .user-details p {
            font-size: 0.85rem;
            color: var(--gray);
        }

        .user-badge {
            display: inline-block;
            padding: 2px 8px;
            background: var(--primary-soft);
            color: var(--primary-dark);
            border-radius: var(--radius-full);
            font-size: 0.7rem;
            font-weight: 600;
            margin-top: 3px;
        }

        /* Sidebar Navigation */
        .sidebar-nav {
            padding: 20px;
        }

        .nav-item {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px 15px;
            color: var(--gray);
            text-decoration: none;
            border-radius: var(--radius);
            transition: all 0.3s ease;
            margin-bottom: 5px;
            position: relative;
        }

        .nav-item i {
            width: 20px;
            font-size: 1.1rem;
        }

        .nav-item:hover {
            background: var(--light-soft);
            color: var(--primary);
        }

        .nav-item.active {
            background: var(--primary);
            color: var(--white);
        }

        .nav-item .badge {
            position: absolute;
            right: 15px;
            background: var(--danger);
            color: var(--white);
            font-size: 0.7rem;
            padding: 2px 6px;
            border-radius: var(--radius-full);
        }

        .nav-divider {
            height: 1px;
            background: var(--light);
            margin: 20px 0;
        }

        /* Main Content */
        .main-content {
            flex: 1;
            margin-left: var(--sidebar-width);
            min-height: 100vh;
        }

        /* Top Bar */
        .top-bar {
            background: var(--white);
            box-shadow: var(--shadow);
            padding: 0 30px;
            height: 80px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            position: sticky;
            top: 0;
            z-index: 99;
        }

        .page-title h1 {
            font-size: 1.5rem;
            margin-bottom: 5px;
        }

        .page-title p {
            color: var(--gray);
            font-size: 0.9rem;
        }

        .top-bar-actions {
            display: flex;
            align-items: center;
            gap: 25px;
        }

        /* Search Bar */
        .search-bar {
            position: relative;
            width: 300px;
        }

        .search-bar i {
            position: absolute;
            left: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--gray);
        }

        .search-bar input {
            width: 100%;
            padding: 10px 15px 10px 45px;
            border: 2px solid var(--light);
            border-radius: var(--radius-full);
            font-size: 0.95rem;
            transition: all 0.3s ease;
        }

        .search-bar input:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px var(--primary-soft);
        }

        /* Notification */
        .notification-icon {
            position: relative;
            cursor: pointer;
            font-size: 1.2rem;
            color: var(--gray);
            transition: color 0.3s ease;
        }

        .notification-icon:hover {
            color: var(--primary);
        }

        .notification-badge {
            position: absolute;
            top: -5px;
            right: -5px;
            background: var(--danger);
            color: var(--white);
            border-radius: 50%;
            width: 18px;
            height: 18px;
            font-size: 0.7rem;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 600;
        }

        /* User Menu */
        .user-menu {
            display: flex;
            align-items: center;
            gap: 10px;
            cursor: pointer;
            padding: 5px 10px;
            border-radius: var(--radius-full);
            transition: background 0.3s ease;
            position: relative;
        }

        .user-menu:hover {
            background: var(--light-soft);
        }

        .menu-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--white);
            font-weight: 600;
            overflow: hidden;
        }

        .menu-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .menu-info {
            display: flex;
            flex-direction: column;
        }

        .menu-name {
            font-weight: 600;
            font-size: 0.95rem;
        }

        .menu-role {
            font-size: 0.8rem;
            color: var(--gray);
        }

        .dropdown-menu {
            position: absolute;
            top: 50px;
            right: 0;
            background: var(--white);
            border-radius: var(--radius);
            box-shadow: var(--shadow-lg);
            width: 200px;
            display: none;
            z-index: 1000;
            overflow: hidden;
        }

        .dropdown-menu.active {
            display: block;
            animation: slideDown 0.3s ease;
        }

        @keyframes slideDown {
            from {
                opacity: 0;
                transform: translateY(-10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .dropdown-menu a {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 12px 15px;
            color: var(--dark);
            text-decoration: none;
            transition: background 0.3s ease;
        }

        .dropdown-menu a:hover {
            background: var(--light-soft);
            color: var(--primary);
        }

        .dropdown-menu hr {
            border: none;
            border-top: 1px solid var(--light);
            margin: 5px 0;
        }

        /* Dashboard Content */
        .dashboard-content {
            padding: 30px;
        }

        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 25px;
            margin-bottom: 40px;
        }

        .stat-card {
            background: var(--white);
            border-radius: var(--radius);
            padding: 25px;
            box-shadow: var(--shadow);
            display: flex;
            align-items: center;
            justify-content: space-between;
            transition: all 0.3s ease;
        }

        .stat-card:hover {
            transform: translateY(-4px);
            box-shadow: var(--shadow-lg);
        }

        .stat-info h3 {
            font-size: 2rem;
            margin-bottom: 5px;
            color: var(--dark);
        }

        .stat-info p {
            color: var(--gray);
            font-size: 0.9rem;
            font-weight: 500;
        }

        .stat-icon {
            width: 60px;
            height: 60px;
            background: var(--primary-soft);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--primary);
            font-size: 1.8rem;
            transition: all 0.3s ease;
        }

        .stat-card:hover .stat-icon {
            background: var(--primary);
            color: var(--white);
        }

        /* Section Headers */
        .section-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }

        .section-header h2 {
            font-size: 1.3rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .section-header h2 i {
            color: var(--primary);
        }

        .view-all {
            color: var(--primary);
            text-decoration: none;
            font-weight: 500;
            font-size: 0.95rem;
            display: flex;
            align-items: center;
            gap: 5px;
            transition: all 0.3s ease;
        }

        .view-all:hover {
            gap: 8px;
            color: var(--primary-dark);
        }

        /* Sessions Grid */
        .sessions-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(350px, 1fr));
            gap: 25px;
            margin-bottom: 40px;
        }

        .session-card {
            background: var(--white);
            border-radius: var(--radius);
            overflow: hidden;
            box-shadow: var(--shadow);
            transition: all 0.3s ease;
            display: flex;
        }

        .session-card:hover {
            transform: translateY(-4px);
            box-shadow: var(--shadow-lg);
        }

        .session-time {
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
            color: var(--white);
            padding: 20px;
            min-width: 100px;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            text-align: center;
        }

        .session-time .date {
            font-size: 2rem;
            font-weight: 700;
            line-height: 1;
        }

        .session-time .month {
            font-size: 0.9rem;
            text-transform: uppercase;
            letter-spacing: 1px;
            margin: 5px 0;
        }

        .session-time .time {
            font-size: 0.85rem;
            background: rgba(255,255,255,0.2);
            padding: 4px 10px;
            border-radius: var(--radius-full);
        }

        .session-content {
            flex: 1;
            padding: 20px;
        }

        .session-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 10px;
        }

        .session-subject {
            font-size: 1.2rem;
            font-weight: 600;
            color: var(--dark);
        }

        .session-status {
            padding: 4px 12px;
            border-radius: var(--radius-full);
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
        }

        .status-confirmed {
            background: #d1fae5;
            color: #065f46;
        }

        .status-pending {
            background: #fed7aa;
            color: #92400e;
        }

        .status-completed {
            background: #dbeafe;
            color: #1e40af;
        }

        .status-cancelled {
            background: #fee2e2;
            color: #991b1b;
        }

        .session-participants {
            display: flex;
            align-items: center;
            gap: 15px;
            margin-bottom: 10px;
        }

        .participant-avatar {
            width: 30px;
            height: 30px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--white);
            font-size: 0.8rem;
            font-weight: 600;
            overflow: hidden;
        }

        .participant-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .participant-info {
            font-size: 0.95rem;
        }

        .participant-info .name {
            font-weight: 500;
        }

        .participant-info .role {
            font-size: 0.8rem;
            color: var(--gray);
            margin-left: 5px;
        }

        .session-topic {
            color: var(--gray);
            font-size: 0.9rem;
            margin-bottom: 15px;
        }

        .session-actions {
            display: flex;
            gap: 10px;
        }

        .btn-small {
            padding: 6px 15px;
            border: none;
            border-radius: var(--radius-full);
            font-size: 0.85rem;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .btn-primary-small {
            background: var(--primary);
            color: var(--white);
        }

        .btn-primary-small:hover {
            background: var(--primary-dark);
            transform: translateY(-2px);
        }

        .btn-outline-small {
            background: transparent;
            border: 1px solid var(--primary);
            color: var(--primary);
        }

        .btn-outline-small:hover {
            background: var(--primary);
            color: var(--white);
            transform: translateY(-2px);
        }

        .btn-secondary-small {
            background: var(--secondary);
            color: var(--white);
        }

        .btn-secondary-small:hover {
            background: var(--secondary-dark);
            transform: translateY(-2px);
        }

        .btn-danger-small {
            background: var(--danger);
            color: var(--white);
        }

        .btn-danger-small:hover {
            background: #dc2626;
            transform: translateY(-2px);
        }

        /* Messages List */
        .messages-list {
            background: var(--white);
            border-radius: var(--radius);
            overflow: hidden;
            box-shadow: var(--shadow);
            margin-bottom: 40px;
        }

        .message-item {
            display: flex;
            align-items: center;
            gap: 15px;
            padding: 15px 20px;
            border-bottom: 1px solid var(--light);
            transition: all 0.3s ease;
            cursor: pointer;
            text-decoration: none;
            color: inherit;
        }

        .message-item:last-child {
            border-bottom: none;
        }

        .message-item:hover {
            background: var(--light-soft);
        }

        .message-item.unread {
            background: var(--primary-soft);
        }

        .message-avatar {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--white);
            font-weight: 600;
            flex-shrink: 0;
            overflow: hidden;
        }

        .message-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .message-content {
            flex: 1;
            min-width: 0;
        }

        .message-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 5px;
        }

        .message-sender {
            font-weight: 600;
            color: var(--dark);
        }

        .message-time {
            font-size: 0.8rem;
            color: var(--gray);
        }

        .message-preview {
            color: var(--gray);
            font-size: 0.9rem;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .message-badge {
            width: 10px;
            height: 10px;
            background: var(--primary);
            border-radius: 50%;
            flex-shrink: 0;
        }

        /* Applications Section */
        .applications-list {
            background: var(--white);
            border-radius: var(--radius);
            overflow: hidden;
            box-shadow: var(--shadow);
        }

        .application-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 20px;
            border-bottom: 1px solid var(--light);
            transition: all 0.3s ease;
        }

        .application-item:last-child {
            border-bottom: none;
        }

        .application-item:hover {
            background: var(--light-soft);
        }

        .application-info {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .application-avatar {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--white);
            font-weight: 600;
            overflow: hidden;
        }

        .application-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .application-details h4 {
            margin-bottom: 5px;
            font-size: 1rem;
        }

        .application-details p {
            color: var(--gray);
            font-size: 0.85rem;
        }

        .application-meta {
            display: flex;
            gap: 15px;
            margin-top: 5px;
            font-size: 0.8rem;
            color: var(--gray);
        }

        .application-actions {
            display: flex;
            gap: 10px;
        }

        .btn-accept {
            padding: 8px 20px;
            background: var(--secondary);
            color: var(--white);
            border: none;
            border-radius: var(--radius-full);
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .btn-accept:hover {
            background: var(--secondary-dark);
            transform: translateY(-2px);
        }

        .btn-reject {
            padding: 8px 20px;
            background: var(--danger);
            color: var(--white);
            border: none;
            border-radius: var(--radius-full);
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .btn-reject:hover {
            background: #dc2626;
            transform: translateY(-2px);
        }

        .btn-view {
            padding: 8px 20px;
            background: transparent;
            border: 1px solid var(--primary);
            color: var(--primary);
            border-radius: var(--radius-full);
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .btn-view:hover {
            background: var(--primary);
            color: var(--white);
            transform: translateY(-2px);
        }

        /* Quick Actions */
        .quick-actions-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-top: 20px;
        }

        .quick-action-card {
            background: var(--white);
            border-radius: var(--radius);
            padding: 20px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s ease;
            border: 1px solid var(--light);
        }

        .quick-action-card:hover {
            transform: translateY(-4px);
            box-shadow: var(--shadow-lg);
            border-color: var(--primary);
        }

        .quick-action-icon {
            width: 60px;
            height: 60px;
            background: var(--primary-soft);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--primary);
            font-size: 1.5rem;
            margin: 0 auto 15px;
            transition: all 0.3s ease;
        }

        .quick-action-card:hover .quick-action-icon {
            background: var(--primary);
            color: var(--white);
        }

        .quick-action-title {
            font-weight: 600;
            margin-bottom: 5px;
        }

        .quick-action-subtitle {
            font-size: 0.85rem;
            color: var(--gray);
        }

        /* Mobile Menu Toggle */
        .mobile-menu-toggle {
            display: none;
            position: fixed;
            bottom: 20px;
            right: 20px;
            width: 50