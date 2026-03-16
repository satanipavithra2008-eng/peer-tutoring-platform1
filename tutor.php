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
$isLoggedIn = isset($_SESSION["loggedin"]) && $_SESSION["loggedin"] === true;
$currentUser = null;

if ($isLoggedIn) {
    $currentUser = [
        'id' => $_SESSION["id"],
        'username' => $_SESSION["username"],
        'full_name' => $_SESSION["full_name"],
        'email' => $_SESSION["email"],
        'role' => $_SESSION["role"],
        'avatar' => $_SESSION["avatar"] ?? null
    ];
}

// Get tutor ID from URL
$tutor_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if ($tutor_id === 0) {
    header("location: tutors.php");
    exit;
}

// Fetch tutor details
$tutor_sql = "SELECT u.id, u.username, u.full_name, u.email, u.bio, u.avatar, u.created_at,
              t.hourly_rate, t.rating, t.total_reviews, t.total_sessions, t.total_students,
              t.education, t.experience, t.certifications, t.languages, t.featured,
              t.verification_status, t.response_time, t.accepting_students
              FROM users u 
              INNER JOIN tutor_profiles t ON u.id = t.user_id 
              WHERE u.id = ? AND u.role = 'tutor'";

$stmt = $conn->prepare($tutor_sql);
$stmt->bind_param("i", $tutor_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    header("location: tutors.php");
    exit;
}

$tutor = $result->fetch_assoc();

// Parse JSON fields
$tutor['education'] = json_decode($tutor['education'], true) ?: [];
$tutor['experience'] = json_decode($tutor['experience'], true) ?: [];
$tutor['certifications'] = json_decode($tutor['certifications'], true) ?: [];
$tutor['languages'] = json_decode($tutor['languages'], true) ?: [];

// Fetch tutor subjects
$subjects_sql = "SELECT s.id, s.name, s.category, ts.proficiency_level, ts.experience_years
                 FROM tutor_subjects ts
                 INNER JOIN subjects s ON ts.subject_id = s.id
                 WHERE ts.tutor_id = ?
                 ORDER BY ts.proficiency_level DESC, s.name ASC";

$subjects_stmt = $conn->prepare($subjects_sql);
$subjects_stmt->bind_param("i", $tutor_id);
$subjects_stmt->execute();
$subjects_result = $subjects_stmt->get_result();

$tutor_subjects = [];
while ($row = $subjects_result->fetch_assoc()) {
    $tutor_subjects[] = $row;
}

// Fetch tutor availability
$availability_sql = "SELECT * FROM tutor_availability 
                     WHERE tutor_id = ? 
                     ORDER BY FIELD(day_of_week, 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday')";

$avail_stmt = $conn->prepare($availability_sql);
$avail_stmt->bind_param("i", $tutor_id);
$avail_stmt->execute();
$avail_result = $avail_stmt->get_result();

$availability = [];
while ($row = $avail_result->fetch_assoc()) {
    $availability[] = $row;
}

// Fetch tutor reviews
$reviews_sql = "SELECT r.*, u.full_name as student_name, u.avatar as student_avatar,
                s.name as subject_name
                FROM reviews r
                INNER JOIN users u ON r.student_id = u.id
                LEFT JOIN sessions ses ON r.session_id = ses.id
                LEFT JOIN subjects s ON ses.subject_id = s.id
                WHERE r.tutor_id = ?
                ORDER BY r.created_at DESC
                LIMIT 10";

$reviews_stmt = $conn->prepare($reviews_sql);
$reviews_stmt->bind_param("i", $tutor_id);
$reviews_stmt->execute();
$reviews_result = $reviews_stmt->get_result();

$reviews = [];
while ($row = $reviews_result->fetch_assoc()) {
    $reviews[] = $row;
}

// Calculate rating distribution
$rating_distribution = [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0];
foreach ($reviews as $review) {
    $rating = intval($review['rating']);
    if ($rating >= 1 && $rating <= 5) {
        $rating_distribution[$rating]++;
    }
}

// Check if current user can message the tutor
$can_message = $isLoggedIn && $currentUser['id'] != $tutor_id;

// Check if user has already booked with this tutor
$existing_session = false;
if ($isLoggedIn && $currentUser['role'] == 'student') {
    $session_sql = "SELECT id FROM sessions 
                    WHERE student_id = ? AND tutor_id = ? AND status IN ('pending', 'confirmed')
                    AND session_date >= CURDATE()";
    $session_stmt = $conn->prepare($session_sql);
    $session_stmt->bind_param("ii", $currentUser['id'], $tutor_id);
    $session_stmt->execute();
    $session_stmt->store_result();
    $existing_session = $session_stmt->num_rows > 0;
    $session_stmt->close();
}

// Handle booking request
$booking_success = false;
$booking_error = '';

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['book_session'])) {
    if (!$isLoggedIn) {
        header("location: login.php?redirect=tutor.php?id=" . $tutor_id);
        exit;
    }
    
    if ($currentUser['role'] != 'student') {
        $booking_error = "Only students can book tutoring sessions.";
    } else {
        $subject_id = intval($_POST['subject_id']);
        $session_date = $_POST['session_date'];
        $start_time = $_POST['start_time'];
        $duration = intval($_POST['duration']);
        $topic = trim($_POST['topic']);
        $notes = trim($_POST['notes']);
        
        // Calculate end time
        $end_time = date('H:i:s', strtotime($start_time) + ($duration * 60));
        
        // Validate inputs
        if (empty($subject_id) || empty($session_date) || empty($start_time) || empty($duration)) {
            $booking_error = "Please fill in all required fields.";
        } elseif ($session_date < date('Y-m-d')) {
            $booking_error = "Session date cannot be in the past.";
        } else {
            // Check if slot is available
            $check_sql = "SELECT id FROM sessions 
                         WHERE tutor_id = ? AND session_date = ? 
                         AND ((start_time <= ? AND end_time > ?) OR (start_time < ? AND end_time >= ?))
                         AND status != 'cancelled'";
            $check_stmt = $conn->prepare($check_sql);
            $check_stmt->bind_param("isssss", $tutor_id, $session_date, $start_time, $start_time, $end_time, $end_time);
            $check_stmt->execute();
            $check_stmt->store_result();
            
            if ($check_stmt->num_rows > 0) {
                $booking_error = "This time slot is already booked. Please choose another time.";
            } else {
                // Create session
                $insert_sql = "INSERT INTO sessions (student_id, tutor_id, subject_id, session_date, 
                              start_time, end_time, duration, topic, notes, status, price, created_at)
                              VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?, NOW())";
                
                $insert_stmt = $conn->prepare($insert_sql);
                $insert_stmt->bind_param("iiisssissd", 
                    $currentUser['id'], $tutor_id, $subject_id, $session_date,
                    $start_time, $end_time, $duration, $topic, $notes, $tutor['hourly_rate']
                );
                
                if ($insert_stmt->execute()) {
                    $booking_success = true;
                    
                    // Send notification to tutor
                    $notify_sql = "INSERT INTO notifications (user_id, type, content, related_id) 
                                  VALUES (?, 'session_request', 'New session request from " . $currentUser['full_name'] . "', ?)";
                    $notify_stmt = $conn->prepare($notify_sql);
                    $notify_stmt->bind_param("ii", $tutor_id, $insert_stmt->insert_id);
                    $notify_stmt->execute();
                    $notify_stmt->close();
                } else {
                    $booking_error = "Failed to create session. Please try again.";
                }
                $insert_stmt->close();
            }
            $check_stmt->close();
        }
    }
}

// Close connection
$conn->close();

// Helper function to format time
function formatTime($time) {
    return date('g:i A', strtotime($time));
}

// Helper function to generate rating stars
function getRatingStars($rating) {
    $stars = '';
    for ($i = 1; $i <= 5; $i++) {
        if ($i <= floor($rating)) {
            $stars .= '<i class="fas fa-star"></i>';
        } elseif ($i - $rating < 1 && $i - $rating > 0) {
            $stars .= '<i class="fas fa-star-half-alt"></i>';
        } else {
            $stars .= '<i class="far fa-star"></i>';
        }
    }
    return $stars;
}

// Helper function to format experience duration
function formatExperienceDuration($start_date, $end_date = null) {
    $start = new DateTime($start_date);
    $end = $end_date ? new DateTime($end_date) : new DateTime();
    $interval = $start->diff($end);
    
    if ($interval->y > 0) {
        return $interval->y . ' year' . ($interval->y > 1 ? 's' : '');
    } elseif ($interval->m > 0) {
        return $interval->m . ' month' . ($interval->m > 1 ? 's' : '');
    } else {
        return $interval->d . ' day' . ($interval->d > 1 ? 's' : '');
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($tutor['full_name']); ?> - Tutor Profile | PeerTutor</title>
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
            --danger: #ef4444;
            --warning: #f59e0b;
            --dark: #1f2937;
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
        }

        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: var(--bg-light);
            color: var(--dark);
            line-height: 1.6;
        }

        /* Navigation */
        .navbar {
            background: var(--white);
            box-shadow: var(--shadow);
            position: sticky;
            top: 0;
            z-index: 100;
        }

        .container {
            max-width: 1280px;
            margin: 0 auto;
            padding: 0 20px;
        }

        .nav-container {
            display: flex;
            justify-content: space-between;
            align-items: center;
            height: 80px;
        }

        .logo {
            font-size: 1.8rem;
            font-weight: 700;
            text-decoration: none;
            color: var(--dark);
        }

        .logo span {
            color: var(--primary);
        }

        .nav-links {
            display: flex;
            align-items: center;
            gap: 30px;
        }

        .nav-links a {
            text-decoration: none;
            color: var(--dark);
            font-weight: 500;
            transition: 0.3s;
        }

        .nav-links a:hover,
        .nav-links a.active {
            color: var(--primary);
        }

        .user-menu {
            display: flex;
            align-items: center;
            gap: 10px;
            cursor: pointer;
            position: relative;
        }

        .user-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--white);
            font-weight: 600;
        }

        .user-avatar img {
            width: 100%;
            height: 100%;
            border-radius: 50%;
            object-fit: cover;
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
        }

        .dropdown-menu.active {
            display: block;
        }

        .dropdown-menu a {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 12px 15px;
            color: var(--dark);
            text-decoration: none;
            transition: 0.3s;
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

        .btn-outline {
            padding: 8px 20px;
            border: 2px solid var(--primary);
            background: transparent;
            color: var(--primary);
            border-radius: var(--radius);
            font-weight: 600;
            cursor: pointer;
            transition: 0.3s;
            text-decoration: none;
            display: inline-block;
        }

        .btn-outline:hover {
            background: var(--primary);
            color: var(--white);
        }

        .btn-primary {
            padding: 8px 20px;
            border: none;
            background: var(--primary);
            color: var(--white);
            border-radius: var(--radius);
            font-weight: 600;
            cursor: pointer;
            transition: 0.3s;
            text-decoration: none;
            display: inline-block;
        }

        .btn-primary:hover {
            background: var(--primary-dark);
            transform: translateY(-2px);
            box-shadow: var(--shadow-lg);
        }

        .btn-secondary {
            padding: 8px 20px;
            border: none;
            background: var(--secondary);
            color: var(--white);
            border-radius: var(--radius);
            font-weight: 600;
            cursor: pointer;
            transition: 0.3s;
            text-decoration: none;
            display: inline-block;
        }

        .btn-secondary:hover {
            background: #059669;
            transform: translateY(-2px);
            box-shadow: var(--shadow-lg);
        }

        .mobile-menu {
            display: none;
            font-size: 1.5rem;
            cursor: pointer;
        }

        /* Breadcrumb */
        .breadcrumb {
            padding: 20px 0;
            display: flex;
            align-items: center;
            gap: 10px;
            color: var(--gray);
        }

        .breadcrumb a {
            color: var(--gray);
            text-decoration: none;
        }

        .breadcrumb a:hover {
            color: var(--primary);
        }

        .breadcrumb i {
            font-size: 0.8rem;
        }

        /* Profile Layout */
        .profile-layout {
            display: grid;
            grid-template-columns: 300px 1fr;
            gap: 30px;
            margin-bottom: 40px;
        }

        /* Profile Sidebar */
        .profile-sidebar {
            background: var(--white);
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            overflow: hidden;
            position: sticky;
            top: 100px;
            height: fit-content;
        }

        .profile-cover {
            height: 100px;
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
            position: relative;
        }

        .profile-avatar {
            position: absolute;
            bottom: -50px;
            left: 50%;
            transform: translateX(-50%);
            width: 100px;
            height: 100px;
            border-radius: 50%;
            border: 4px solid var(--white);
            background: var(--white);
            overflow: hidden;
        }

        .profile-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .profile-info {
            padding: 60px 20px 20px;
            text-align: center;
        }

        .profile-name {
            font-size: 1.5rem;
            margin-bottom: 5px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }

        .verified-badge {
            color: var(--primary);
            font-size: 1.2rem;
        }

        .profile-title {
            color: var(--gray);
            margin-bottom: 15px;
        }

        .profile-rating {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            margin-bottom: 15px;
        }

        .stars {
            color: #fbbf24;
        }

        .rating-value {
            font-weight: 600;
            color: var(--dark);
        }

        .review-count {
            color: var(--gray);
        }

        .profile-stats {
            display: flex;
            justify-content: center;
            gap: 30px;
            padding: 15px 0;
            border-top: 1px solid var(--light);
            border-bottom: 1px solid var(--light);
            margin-bottom: 20px;
        }

        .stat-item {
            text-align: center;
        }

        .stat-value {
            display: block;
            font-size: 1.3rem;
            font-weight: 700;
            color: var(--primary);
        }

        .stat-label {
            font-size: 0.85rem;
            color: var(--gray);
        }

        .profile-contact {
            text-align: left;
            margin-bottom: 20px;
        }

        .contact-item {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 10px 0;
            color: var(--gray);
            border-bottom: 1px solid var(--light);
        }

        .contact-item:last-child {
            border-bottom: none;
        }

        .contact-item i {
            width: 20px;
            color: var(--primary);
        }

        .profile-actions {
            display: flex;
            flex-direction: column;
            gap: 10px;
        }

        /* Profile Main */
        .profile-main {
            background: var(--white);
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            overflow: hidden;
        }

        /* Tabs */
        .profile-tabs {
            display: flex;
            border-bottom: 1px solid var(--light);
            background: var(--white);
            overflow-x: auto;
        }

        .tab {
            padding: 15px 25px;
            cursor: pointer;
            font-weight: 500;
            color: var(--gray);
            transition: 0.3s;
            border-bottom: 3px solid transparent;
            white-space: nowrap;
        }

        .tab:hover {
            color: var(--primary);
        }

        .tab.active {
            color: var(--primary);
            border-bottom-color: var(--primary);
        }

        /* Tab Content */
        .tab-content {
            padding: 30px;
        }

        .tab-pane {
            display: none;
        }

        .tab-pane.active {
            display: block;
        }

        /* About Section */
        .about-section {
            margin-bottom: 30px;
        }

        .section-title {
            font-size: 1.2rem;
            margin-bottom: 15px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .section-title i {
            color: var(--primary);
        }

        .bio-text {
            color: var(--gray);
            line-height: 1.8;
            margin-bottom: 20px;
        }

        /* Subjects */
        .subjects-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
            gap: 15px;
            margin-bottom: 30px;
        }

        .subject-card {
            background: var(--light-soft);
            border-radius: var(--radius);
            padding: 15px;
            display: flex;
            align-items: center;
            gap: 12px;
            transition: 0.3s;
        }

        .subject-card:hover {
            background: var(--primary-soft);
        }

        .subject-icon {
            width: 40px;
            height: 40px;
            background: var(--white);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--primary);
        }

        .subject-info h4 {
            font-size: 1rem;
            margin-bottom: 3px;
        }

        .subject-info p {
            font-size: 0.8rem;
            color: var(--gray);
        }

        /* Education & Experience */
        .timeline {
            margin-bottom: 30px;
        }

        .timeline-item {
            display: flex;
            gap: 20px;
            margin-bottom: 25px;
            padding-bottom: 25px;
            border-bottom: 1px solid var(--light);
        }

        .timeline-item:last-child {
            border-bottom: none;
            margin-bottom: 0;
            padding-bottom: 0;
        }

        .timeline-icon {
            width: 50px;
            height: 50px;
            background: var(--primary-soft);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--primary);
            flex-shrink: 0;
        }

        .timeline-content {
            flex: 1;
        }

        .timeline-title {
            font-weight: 600;
            margin-bottom: 5px;
        }

        .timeline-subtitle {
            color: var(--primary);
            font-size: 0.95rem;
            margin-bottom: 5px;
        }

        .timeline-date {
            color: var(--gray);
            font-size: 0.85rem;
            margin-bottom: 10px;
        }

        .timeline-description {
            color: var(--gray);
            font-size: 0.95rem;
            line-height: 1.6;
        }

        /* Availability */
        .availability-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
            gap: 15px;
            margin-bottom: 20px;
        }

        .availability-card {
            background: var(--light-soft);
            border-radius: var(--radius);
            padding: 15px;
            text-align: center;
        }

        .availability-day {
            font-weight: 600;
            margin-bottom: 10px;
            color: var(--primary);
        }

        .availability-time {
            font-size: 0.9rem;
            color: var(--gray);
            margin-bottom: 5px;
        }

        /* Reviews */
        .reviews-summary {
            display: flex;
            gap: 40px;
            margin-bottom: 30px;
            padding: 20px;
            background: var(--light-soft);
            border-radius: var(--radius);
        }

        .average-rating {
            text-align: center;
            min-width: 150px;
        }

        .rating-number {
            font-size: 3rem;
            font-weight: 700;
            color: var(--primary);
            line-height: 1;
        }

        .rating-stars-large {
            color: #fbbf24;
            font-size: 1.2rem;
            margin: 10px 0;
        }

        .rating-count {
            color: var(--gray);
        }

        .rating-bars {
            flex: 1;
        }

        .rating-bar-item {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 8px;
        }

        .rating-label {
            width: 60px;
            font-size: 0.9rem;
        }

        .rating-bar-container {
            flex: 1;
            height: 8px;
            background: var(--light);
            border-radius: 4px;
            overflow: hidden;
        }

        .rating-bar {
            height: 100%;
            background: #fbbf24;
            border-radius: 4px;
        }

        .rating-percent {
            width: 40px;
            font-size: 0.9rem;
            color: var(--gray);
        }

        .review-item {
            padding: 20px;
            border-bottom: 1px solid var(--light);
        }

        .review-item:last-child {
            border-bottom: none;
        }

        .review-header {
            display: flex;
            justify-content: space-between;
            margin-bottom: 10px;
        }

        .reviewer-info {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .reviewer-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--white);
            font-weight: 600;
        }

        .reviewer-name {
            font-weight: 600;
        }

        .review-date {
            font-size: 0.85rem;
            color: var(--gray);
        }

        .review-rating {
            color: #fbbf24;
            margin-bottom: 10px;
        }

        .review-subject {
            font-size: 0.9rem;
            color: var(--primary);
            margin-bottom: 10px;
        }

        .review-text {
            color: var(--gray);
            line-height: 1.6;
        }

        /* Booking Modal */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.5);
            z-index: 1000;
            justify-content: center;
            align-items: center;
        }

        .modal.active {
            display: flex;
        }

        .modal-content {
            background: var(--white);
            border-radius: var(--radius);
            width: 90%;
            max-width: 500px;
            max-height: 90vh;
            overflow-y: auto;
            animation: slideIn 0.3s ease;
        }

        @keyframes slideIn {
            from {
                opacity: 0;
                transform: translateY(-50px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .modal-header {
            padding: 20px;
            border-bottom: 1px solid var(--light);
            display: flex;
            justify-content: space-between;
            align-items: center;
            position: sticky;
            top: 0;
            background: var(--white);
        }

        .modal-header h2 {
            font-size: 1.3rem;
        }

        .close {
            font-size: 1.5rem;
            cursor: pointer;
            color: var(--gray);
        }

        .close:hover {
            color: var(--danger);
        }

        .modal-body {
            padding: 20px;
        }

        .modal-footer {
            padding: 20px;
            border-top: 1px solid var(--light);
            display: flex;
            justify-content: flex-end;
            gap: 10px;
        }

        /* Form Styles */
        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 500;
        }

        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 12px 15px;
            border: 1px solid var(--light);
            border-radius: var(--radius);
            font-size: 1rem;
            transition: 0.3s;
        }

        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px var(--primary-soft);
        }

        .time-slots {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(100px, 1fr));
            gap: 10px;
            margin-top: 10px;
        }

        .time-slot {
            padding: 10px;
            text-align: center;
            border: 1px solid var(--light);
            border-radius: var(--radius);
            cursor: pointer;
            transition: 0.3s;
        }

        .time-slot:hover {
            border-color: var(--primary);
            background: var(--primary-soft);
        }

        .time-slot.selected {
            background: var(--primary);
            color: var(--white);
            border-color: var(--primary);
        }

        .time-slot.disabled {
            opacity: 0.5;
            cursor: not-allowed;
            pointer-events: none;
        }

        /* Alert Messages */
        .alert {
            padding: 15px 20px;
            border-radius: var(--radius);
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .alert.success {
            background: #d1fae5;
            color: #065f46;
            border: 1px solid #a7f3d0;
        }

        .alert.error {
            background: #fee2e2;
            color: #991b1b;
            border: 1px solid #fecaca;
        }

        .alert.info {
            background: #dbeafe;
            color: #1e40af;
            border: 1px solid #bfdbfe;
        }

        /* Footer */
        .footer {
            background: var(--dark);
            color: var(--white);
            padding: 60px 0 20px;
            margin-top: 60px;
        }

        .footer-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 40px;
            margin-bottom: 40px;
        }

        .footer-col h4 {
            color: var(--white);
            margin-bottom: 20px;
        }

        .footer-col p {
            color: var(--gray-soft);
            margin-bottom: 20px;
        }

        .footer-col ul {
            list-style: none;
        }

        .footer-col ul li {
            margin-bottom: 10px;
        }

        .footer-col ul li a {
            color: var(--gray-soft);
            text-decoration: none;
            transition: 0.3s;
        }

        .footer-col ul li a:hover {
            color: var(--white);
        }

        .social-links {
            display: flex;
            gap: 15px;
        }

        .social-links a {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 40px;
            height: 40px;
            background: #374151;
            color: var(--white);
            border-radius: 50%;
            transition: 0.3s;
        }

        .social-links a:hover {
            background: var(--primary);
            transform: translateY(-3px);
        }

        .footer-bottom {
            text-align: center;
            padding-top: 20px;
            border-top: 1px solid #374151;
            color: var(--gray-soft);
        }

        /* Responsive */
        @media (max-width: 1024px) {
            .profile-layout {
                grid-template-columns: 1fr;
            }

            .profile-sidebar {
                position: static;
            }
        }

        @media (max-width: 768px) {
            .nav-links {
                display: none;
                position: absolute;
                top: 80px;
                left: 0;
                width: 100%;
                background: var(--white);
                flex-direction: column;
                padding: 20px;
                box-shadow: var(--shadow);
            }

            .nav-links.active {
                display: flex;
            }

            .mobile-menu {
                display: block;
            }

            .reviews-summary {
                flex-direction: column;
                gap: 20px;
            }

            .average-rating {
                min-width: auto;
            }
        }
    </style>
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar">
        <div class="container nav-container">
            <a href="index.php" class="logo">Peer<span>Tutor</span></a>
            <div class="nav-links" id="navLinks">
                <a href="index.php">Home</a>
                <a href="tutors.php">Find Tutors</a>
                <a href="sessions.php">My Sessions</a>
                <a href="dashboard.php">Dashboard</a>
                <?php if ($isLoggedIn): ?>
                    <div class="user-menu" onclick="toggleDropdown()">
                        <div class="user-avatar">
                            <?php if ($currentUser['avatar']): ?>
                                <img src="<?php echo htmlspecialchars($currentUser['avatar']); ?>" alt="Avatar">
                            <?php else: ?>
                                <?php echo strtoupper(substr($currentUser['full_name'], 0, 1)); ?>
                            <?php endif; ?>
                        </div>
                        <i class="fas fa-chevron-down"></i>
                        <div class="dropdown-menu" id="dropdownMenu">
                            <a href="profile.php"><i class="fas fa-user"></i> Profile</a>
                            <a href="settings.php"><i class="fas fa-cog"></i> Settings</a>
                            <hr>
                            <a href="logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a>
                        </div>
                    </div>
                <?php else: ?>
                    <a href="login.php" class="btn-outline">Login</a>
                    <a href="register.php" class="btn-primary">Sign Up</a>
                <?php endif; ?>
            </div>
            <div