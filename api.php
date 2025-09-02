<?php
header('Content-Type: application/json');
require_once 'config.php';
require_once 'session.php';

// Enable error logging
ini_set('display_errors', 0);
ini_set('log_errors', 1);
ini_set('error_log', 'C:/xampp/htdocs/library-system/php_errors.log');

$action = $_GET['action'] ?? '';
if (!isset($conn) || $conn->connect_error) {
    error_log("Database connection failed: " . ($conn ? $conn->connect_error : "No connection object"));
    echo json_encode(['error' => 'Database connection not established']);
    exit;
}

switch ($action) {
    case 'register':
        error_log("Processing register action");
        $fullName = $_POST['fullName'] ?? '';
        $username = $_POST['username'] ?? '';
        $email = $_POST['email'] ?? '';
        $password = $_POST['password'] ?? '';
        $userType = $_POST['userType'] ?? '';
        $role = $_POST['role'] ?? null;
        $level = $_POST['level'] ?? null;
        error_log("Register input: fullName=$fullName, username=$username, email=$email, userType=$userType");
        if (!$fullName || !$username || !$email || !$password || !$userType) {
            error_log("Register error: Missing required fields");
            echo json_encode(['error' => 'All fields are required']);
            exit;
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            error_log("Register error: Invalid email format");
            echo json_encode(['error' => 'Invalid email format']);
            exit;
        }
        $stmt = $conn->prepare("SELECT id FROM users WHERE username = ? OR email = ?");
        if (!$stmt) {
            error_log("Register prepare error: " . $conn->error);
            echo json_encode(['error' => 'Database prepare error: ' . $conn->error]);
            exit;
        }
        $stmt->bind_param("ss", $username, $email);
        $stmt->execute();
        if ($stmt->get_result()->num_rows > 0) {
            error_log("Register error: Username or email exists");
            echo json_encode(['error' => 'Username or email already exists']);
            exit;
        }
        $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $conn->prepare("INSERT INTO users (fullName, username, email, password, userType, role, level) VALUES (?, ?, ?, ?, ?, ?, ?)");
        if (!$stmt) {
            error_log("Register prepare error: " . $conn->error);
            echo json_encode(['error' => 'Database prepare error: ' . $conn->error]);
            exit;
        }
        $stmt->bind_param("sssssss", $fullName, $username, $email, $hashedPassword, $userType, $role, $level);
        if ($stmt->execute()) {
            error_log("Register success: User $username registered");
            echo json_encode(['success' => true, 'message' => 'Registration successful']);
        } else {
            error_log("Register error: " . $stmt->error);
            echo json_encode(['error' => 'Registration failed: ' . $stmt->error]);
        }
        break;
    case 'login':
        $username = $_POST['username'] ?? '';
        $password = $_POST['password'] ?? '';
        if (!$username || !$password) {
            echo json_encode(['error' => 'Username and password are required']);
            exit;
        }
        $stmt = $conn->prepare("SELECT id, username, password, userType, approved FROM users WHERE username = ?");
        if (!$stmt) {
            error_log("Login prepare error: " . $conn->error);
            echo json_encode(['error' => 'Database prepare error: ' . $conn->error]);
            exit;
        }
        $stmt->bind_param("s", $username);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result->num_rows === 0) {
            echo json_encode(['error' => 'Invalid username or password']);
            exit;
        }
        $user = $result->fetch_assoc();
        if (!$user['approved']) {
            echo json_encode(['error' => 'Account not approved']);
            exit;
        }
        if (password_verify($password, $user['password'])) {
            $_SESSION['userId'] = $user['id'];
            $_SESSION['userType'] = $user['userType'];
            $dashboardUrl = $user['userType'] === 'librarian' ? 'dashboard.html' : ($user['userType'] === 'staff' ? 'staff-dashboard.html' : 'student-dashboard.html');
            echo json_encode(['success' => true, 'userType' => $user['userType'], 'dashboardUrl' => $dashboardUrl]);
        } else {
            echo json_encode(['error' => 'Invalid username or password']);
        }
        break;
    case 'getProfile':
        restrictAccess(['student', 'staff', 'librarian']);
        $userId = getUserId();
        $stmt = $conn->prepare("SELECT fullName, username, email, userType, role, level, profilePicture FROM users WHERE id = ?");
        if (!$stmt) {
            error_log("Get profile prepare error: " . $conn->error);
            echo json_encode(['error' => 'Database prepare error: ' . $conn->error]);
            exit;
        }
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result->num_rows > 0) {
            echo json_encode($result->fetch_assoc());
        } else {
            echo json_encode(['error' => 'User not found']);
        }
        break;
    case 'updateProfile':
        restrictAccess(['student', 'staff', 'librarian']);
        $userId = getUserId();
        $fullName = $_POST['fullName'] ?? '';
        $email = $_POST['email'] ?? '';
        if (!$fullName || !$email) {
            error_log("Update profile error: Missing required fields");
            echo json_encode(['error' => 'Full name and email are required']);
            exit;
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            error_log("Update profile error: Invalid email format");
            echo json_encode(['error' => 'Invalid email format']);
            exit;
        }
        $profilePicture = null;
        if (isset($_FILES['profilePicture']) && $_FILES['profilePicture']['error'] === UPLOAD_ERR_OK) {
            $uploadDir = 'Uploads/';
            $fileName = time() . '_' . basename($_FILES['profilePicture']['name']);
            $uploadPath = $uploadDir . $fileName;
            if (move_uploaded_file($_FILES['profilePicture']['tmp_name'], $uploadPath)) {
                $profilePicture = $uploadPath;
            } else {
                error_log("Update profile error: Failed to upload profile picture");
                echo json_encode(['error' => 'Failed to upload profile picture']);
                exit;
            }
        }
        $stmt = $conn->prepare("SELECT email FROM users WHERE email = ? AND id != ?");
        $stmt->bind_param("si", $email, $userId);
        $stmt->execute();
        if ($stmt->get_result()->num_rows > 0) {
            error_log("Update profile error: Email already in use");
            echo json_encode(['error' => 'Email already in use']);
            exit;
        }
        if ($profilePicture) {
            $stmt = $conn->prepare("UPDATE users SET fullName = ?, email = ?, profilePicture = ? WHERE id = ?");
            $stmt->bind_param("sssi", $fullName, $email, $profilePicture, $userId);
        } else {
            $stmt = $conn->prepare("UPDATE users SET fullName = ?, email = ? WHERE id = ?");
            $stmt->bind_param("ssi", $fullName, $email, $userId);
        }
        if ($stmt->execute()) {
            error_log("Update profile success: User ID $userId updated");
            echo json_encode(['success' => true, 'message' => 'Profile updated successfully']);
        } else {
            error_log("Update profile error: " . $stmt->error);
            echo json_encode(['error' => 'Failed to update profile: ' . $stmt->error]);
        }
        break;
    case 'getBooksByDepartment':
        $stmt = $conn->prepare("SELECT DISTINCT category FROM books WHERE category IS NOT NULL");
        $stmt->execute();
        $categories = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $result = [];
        foreach ($categories as $category) {
            $stmt = $conn->prepare("SELECT id, title, author, isbn, publication_year, available FROM books WHERE category = ?");
            $stmt->bind_param("s", $category['category']);
            $stmt->execute();
            $books = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $result[$category['category']] = $books;
        }
        echo json_encode($result);
        break;
    case 'searchBooks':
        $query = $_GET['query'] ?? '';
        $searchType = $_GET['searchType'] ?? 'all';
        $sql = "SELECT id, title, author, isbn, publication_year, category, available FROM books WHERE ";
        if ($searchType === 'all') {
            $sql .= "title LIKE ? OR author LIKE ? OR category LIKE ? OR publication_year LIKE ?";
            $queryParam = "%$query%";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("ssss", $queryParam, $queryParam, $queryParam, $queryParam);
        } else {
            $sql .= "$searchType LIKE ?";
            $queryParam = "%$query%";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("s", $queryParam);
        }
        $stmt->execute();
        $result = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        echo json_encode($result);
        break;
    case 'borrowBook':
        restrictAccess(['student', 'staff', 'librarian']);
        $input = json_decode(file_get_contents('php://input'), true);
        $bookId = $input['bookId'] ?? '';
        $userId = getUserId();
        $userType = getUserType();
        if (!$bookId || !is_numeric($bookId)) {
            echo json_encode(['error' => 'Invalid book ID']);
            exit;
        }
        $bookId = (int)$bookId;
        $stmt = $conn->prepare("SELECT available FROM books WHERE id = ?");
        $stmt->bind_param("i", $bookId);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result->num_rows === 0 || !$result->fetch_assoc()['available']) {
            echo json_encode(['error' => 'Book is not available']);
            exit;
        }
        // Check borrowing limit and fines for staff and students
        if ($userType === 'staff' || $userType === 'student') {
            $stmt = $conn->prepare("SELECT COUNT(*) as borrowCount FROM borrowings WHERE userId = ? AND returnDate IS NULL");
            $stmt->bind_param("i", $userId);
            $stmt->execute();
            $borrowCount = $stmt->get_result()->fetch_assoc()['borrowCount'];
            if ($borrowCount >= 3) {
                echo json_encode(['error' => 'You cannot borrow more than 3 books at a time. Please return a book first.']);
                exit;
            }
            $stmt = $conn->prepare("SELECT COUNT(*) as fineCount FROM fines WHERE userId = ? AND paid = FALSE");
            $stmt->bind_param("i", $userId);
            $stmt->execute();
            $fineCount = $stmt->get_result()->fetch_assoc()['fineCount'];
            if ($fineCount > 0) {
                echo json_encode(['error' => 'You have unpaid fines. Please pay them before borrowing.']);
                exit;
            }
        }
        $borrowDate = date('Y-m-d H:i:s');
        $dueDate = date('Y-m-d H:i:s', strtotime('+14 days'));
        $stmt = $conn->prepare("INSERT INTO borrowings (userId, bookId, borrowDate, dueDate) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("iiss", $userId, $bookId, $borrowDate, $dueDate);
        $stmt->execute();
        if ($stmt->affected_rows > 0) {
            $stmt = $conn->prepare("UPDATE books SET available = FALSE, borrowerId = ? WHERE id = ?");
            $stmt->bind_param("ii", $userId, $bookId);
            $stmt->execute();
            // Add notification
            $stmt = $conn->prepare("SELECT title FROM books WHERE id = ?");
            $stmt->bind_param("i", $bookId);
            $stmt->execute();
            $bookTitle = $stmt->get_result()->fetch_assoc()['title'];
            $message = "You borrowed '$bookTitle' on $borrowDate. Due date: $dueDate.";
            $createdAt = date('Y-m-d H:i:s');
            $stmt = $conn->prepare("INSERT INTO notifications (userId, message, createdAt) VALUES (?, ?, ?)");
            $stmt->bind_param("iss", $userId, $message, $createdAt);
            $stmt->execute();
            echo json_encode(['success' => true, 'message' => 'Book borrowed successfully']);
        } else {
            echo json_encode(['error' => 'Failed to borrow book']);
        }
        break;
    case 'returnBook':
        restrictAccess(['student', 'staff', 'librarian']);
        $input = json_decode(file_get_contents('php://input'), true);
        $borrowingId = $input['borrowingId'] ?? '';
        $userId = getUserId();
        if (!$borrowingId || !is_numeric($borrowingId)) {
            echo json_encode(['error' => 'Invalid borrowing ID']);
            exit;
        }
        $borrowingId = (int)$borrowingId;
        $stmt = $conn->prepare("SELECT bookId, dueDate FROM borrowings WHERE id = ? AND userId = ? AND returnDate IS NULL");
        $stmt->bind_param("ii", $borrowingId, $userId);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result->num_rows === 0) {
            echo json_encode(['error' => 'Invalid borrowing or already returned']);
            exit;
        }
        $borrowing = $result->fetch_assoc();
        $bookId = $borrowing['bookId'];
        $dueDate = $borrowing['dueDate'];
        $stmt = $conn->prepare("SELECT id, amount FROM fines WHERE borrowingId = ? AND paid = FALSE");
        $stmt->bind_param("i", $borrowingId);
        $stmt->execute();
        $fineResult = $stmt->get_result();
        if ($fineResult->num_rows > 0) {
            $fine = $fineResult->fetch_assoc();
            echo json_encode(['error' => 'Cannot return book: Unpaid fine of $' . $fine['amount'] . ' must be paid first']);
            exit;
        }
        if (strtotime($dueDate) < strtotime('now')) {
            $daysOverdue = (strtotime('now') - strtotime($dueDate)) / (60 * 60 * 24);
            $fineAmount = $daysOverdue * 5.00;
            $stmt = $conn->prepare("INSERT INTO fines (userId, borrowingId, amount, paid) VALUES (?, ?, ?, FALSE)");
            $stmt->bind_param("iid", $userId, $borrowingId, $fineAmount);
            $stmt->execute();
            echo json_encode(['error' => 'Cannot return book: Overdue fine of $' . $fineAmount . ' must be paid first']);
            exit;
        }
        $returnDate = date('Y-m-d H:i:s');
        $stmt = $conn->prepare("UPDATE borrowings SET returnDate = ? WHERE id = ?");
        $stmt->bind_param("si", $returnDate, $borrowingId);
        $stmt->execute();
        if ($stmt->affected_rows > 0) {
            $stmt = $conn->prepare("UPDATE books SET available = TRUE, borrowerId = NULL WHERE id = ?");
            $stmt->bind_param("i", $bookId);
            $stmt->execute();
            // Add notification
            $stmt = $conn->prepare("SELECT title FROM books WHERE id = ?");
            $stmt->bind_param("i", $bookId);
            $stmt->execute();
            $bookTitle = $stmt->get_result()->fetch_assoc()['title'];
            $message = "You returned '$bookTitle' on $returnDate.";
            $createdAt = date('Y-m-d H:i:s');
            $stmt = $conn->prepare("INSERT INTO notifications (userId, message, createdAt) VALUES (?, ?, ?)");
            $stmt->bind_param("iss", $userId, $message, $createdAt);
            $stmt->execute();
            echo json_encode(['success' => true, 'message' => 'Book returned successfully']);
        } else {
            echo json_encode(['error' => 'Failed to return book']);
        }
        break;
    case 'returnBookLibrarian':
        restrictAccess(['librarian']);
        $input = json_decode(file_get_contents('php://input'), true);
        $borrowingId = $input['borrowingId'] ?? '';
        if (!$borrowingId || !is_numeric($borrowingId)) {
            echo json_encode(['error' => 'Invalid borrowing ID']);
            exit;
        }
        $borrowingId = (int)$borrowingId;
        $stmt = $conn->prepare("SELECT bookId, userId, dueDate FROM borrowings WHERE id = ? AND returnDate IS NULL");
        $stmt->bind_param("i", $borrowingId);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result->num_rows === 0) {
            echo json_encode(['error' => 'Invalid borrowing or already returned']);
            exit;
        }
        $borrowing = $result->fetch_assoc();
        $bookId = $borrowing['bookId'];
        $userId = $borrowing['userId'];
        $dueDate = $borrowing['dueDate'];
        $stmt = $conn->prepare("SELECT id, amount FROM fines WHERE borrowingId = ? AND paid = FALSE");
        $stmt->bind_param("i", $borrowingId);
        $stmt->execute();
        $fineResult = $stmt->get_result();
        if ($fineResult->num_rows > 0) {
            $fine = $fineResult->fetch_assoc();
            echo json_encode(['error' => 'Cannot return book: Unpaid fine of $' . $fine['amount'] . ' must be paid first']);
            exit;
        }
        if (strtotime($dueDate) < strtotime('now')) {
            $daysOverdue = (strtotime('now') - strtotime($dueDate)) / (60 * 60 * 24);
            $fineAmount = $daysOverdue * 5.00;
            $stmt = $conn->prepare("INSERT INTO fines (userId, borrowingId, amount, paid) VALUES (?, ?, ?, FALSE)");
            $stmt->bind_param("iid", $userId, $borrowingId, $fineAmount);
            $stmt->execute();
            echo json_encode(['error' => 'Cannot return book: Overdue fine of $' . $fineAmount . ' must be paid first']);
            exit;
        }
        $returnDate = date('Y-m-d H:i:s');
        $stmt = $conn->prepare("UPDATE borrowings SET returnDate = ? WHERE id = ?");
        $stmt->bind_param("si", $returnDate, $borrowingId);
        $stmt->execute();
        if ($stmt->affected_rows > 0) {
            $stmt = $conn->prepare("UPDATE books SET available = TRUE, borrowerId = NULL WHERE id = ?");
            $stmt->bind_param("i", $bookId);
            $stmt->execute();
            // Add notification
            $stmt = $conn->prepare("SELECT title FROM books WHERE id = ?");
            $stmt->bind_param("i", $bookId);
            $stmt->execute();
            $bookTitle = $stmt->get_result()->fetch_assoc()['title'];
            $message = "Librarian returned '$bookTitle' for you on $returnDate.";
            $createdAt = date('Y-m-d H:i:s');
            $stmt = $conn->prepare("INSERT INTO notifications (userId, message, createdAt) VALUES (?, ?, ?)");
            $stmt->bind_param("iss", $userId, $message, $createdAt);
            $stmt->execute();
            echo json_encode(['success' => true, 'message' => 'Book returned successfully']);
        } else {
            echo json_encode(['error' => 'Failed to return book']);
        }
        break;
    case 'getBorrowings':
        restrictAccess(['student', 'staff', 'librarian']);
        $userId = getUserId();
        $stmt = $conn->prepare("SELECT b.id, bk.title, b.borrowDate, b.dueDate, b.returnDate, f.id AS fineId, f.amount, f.paid, u.username FROM borrowings b JOIN books bk ON b.bookId = bk.id LEFT JOIN fines f ON b.id = f.borrowingId JOIN users u ON b.userId = u.id WHERE b.userId = ?");
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        echo json_encode($result);
        break;
    case 'getAllBorrowings':
        restrictAccess(['librarian']);
        $stmt = $conn->prepare("SELECT b.id, u.username, bk.title, b.borrowDate, b.dueDate, b.returnDate FROM borrowings b JOIN users u ON b.userId = u.id JOIN books bk ON b.bookId = bk.id");
        $stmt->execute();
        $result = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        echo json_encode($result);
        break;
    case 'getFines':
        restrictAccess(['student', 'staff', 'librarian']);
        $userId = getUserId();
        $stmt = $conn->prepare("SELECT f.id, f.amount, f.paid, b.title FROM fines f JOIN borrowings bo ON f.borrowingId = bo.id JOIN books b ON bo.bookId = b.id WHERE f.userId = ?");
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        echo json_encode($result);
        break;
    case 'payFine':
        restrictAccess(['student', 'staff', 'librarian']);
        $input = json_decode(file_get_contents('php://input'), true);
        $fineId = $input['fineId'] ?? '';
        $userId = getUserId();
        if (!$fineId || !is_numeric($fineId)) {
            echo json_encode(['error' => 'Invalid fine ID']);
            exit;
        }
        $fineId = (int)$fineId;
        $stmt = $conn->prepare("UPDATE fines SET paid = TRUE WHERE id = ? AND userId = ?");
        $stmt->bind_param("ii", $fineId, $userId);
        $stmt->execute();
        if ($stmt->affected_rows > 0) {
            // Add notification
            $stmt = $conn->prepare("SELECT b.title FROM fines f JOIN borrowings bo ON f.borrowingId = bo.id JOIN books b ON bo.bookId = b.id WHERE f.id = ?");
            $stmt->bind_param("i", $fineId);
            $stmt->execute();
            $bookTitle = $stmt->get_result()->fetch_assoc()['title'];
            $message = "You paid a fine for '$bookTitle' on " . date('Y-m-d H:i:s') . ".";
            $createdAt = date('Y-m-d H:i:s');
            $stmt = $conn->prepare("INSERT INTO notifications (userId, message, createdAt) VALUES (?, ?, ?)");
            $stmt->bind_param("iss", $userId, $message, $createdAt);
            $stmt->execute();
            echo json_encode(['success' => true, 'message' => 'Fine paid successfully']);
        } else {
            echo json_encode(['error' => 'Failed to pay fine']);
        }
        break;
    case 'checkOverdue':
        restrictAccess(['student', 'staff', 'librarian']);
        $userId = getUserId();
        $stmt = $conn->prepare("SELECT b.id, b.bookId, b.dueDate, bk.title FROM borrowings b JOIN books bk ON b.bookId = bk.id WHERE b.userId = ? AND b.returnDate IS NULL AND b.dueDate < NOW()");
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $overdue = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        foreach ($overdue as $borrowing) {
            $daysOverdue = (strtotime('now') - strtotime($borrowing['dueDate'])) / (60 * 60 * 24);
            $fineAmount = $daysOverdue * 5.00;
            $stmt = $conn->prepare("SELECT id FROM fines WHERE borrowingId = ?");
            $stmt->bind_param("i", $borrowing['id']);
            $stmt->execute();
            if ($stmt->get_result()->num_rows === 0) {
                $stmt = $conn->prepare("INSERT INTO fines (userId, borrowingId, amount, paid) VALUES (?, ?, ?, FALSE)");
                $stmt->bind_param("iid", $userId, $borrowing['id'], $fineAmount);
                $stmt->execute();
                // Add notification
                $message = "Overdue fine of $$fineAmount imposed for '{$borrowing['title']}' on " . date('Y-m-d H:i:s') . ".";
                $createdAt = date('Y-m-d H:i:s');
                $stmt = $conn->prepare("INSERT INTO notifications (userId, message, createdAt) VALUES (?, ?, ?)");
                $stmt->bind_param("iss", $userId, $message, $createdAt);
                $stmt->execute();
            }
        }
        echo json_encode(['success' => true]);
        break;
    case 'getNotifications':
        restrictAccess(['student', 'staff', 'librarian']);
        $userId = getUserId();
        $stmt = $conn->prepare("SELECT message, createdAt FROM notifications WHERE userId = ? ORDER BY createdAt DESC");
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        echo json_encode($result);
        break;
    case 'getAllFines':
        restrictAccess(['librarian']);
        $stmt = $conn->prepare("SELECT f.id, f.amount, f.paid, b.title, u.username FROM fines f JOIN borrowings bo ON f.borrowingId = bo.id JOIN books b ON bo.bookId = b.id JOIN users u ON f.userId = u.id");
        $stmt->execute();
        $result = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        echo json_encode($result);
        break;
    case 'markFinePaid':
        restrictAccess(['librarian']);
        $input = json_decode(file_get_contents('php://input'), true);
        $fineId = $input['fineId'] ?? '';
        if (!$fineId || !is_numeric($fineId)) {
            echo json_encode(['error' => 'Invalid fine ID']);
            exit;
        }
        $fineId = (int)$fineId;
        $stmt = $conn->prepare("SELECT userId, b.title FROM fines f JOIN borrowings bo ON f.borrowingId = bo.id JOIN books b ON bo.bookId = b.id WHERE f.id = ?");
        $stmt->bind_param("i", $fineId);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_assoc();
        $userId = $result['userId'];
        $bookTitle = $result['title'];
        $stmt = $conn->prepare("UPDATE fines SET paid = TRUE WHERE id = ?");
        $stmt->bind_param("i", $fineId);
        $stmt->execute();
        if ($stmt->affected_rows > 0) {
            // Add notification
            $message = "Librarian marked fine for '$bookTitle' as paid on " . date('Y-m-d H:i:s') . ".";
            $createdAt = date('Y-m-d H:i:s');
            $stmt = $conn->prepare("INSERT INTO notifications (userId, message, createdAt) VALUES (?, ?, ?)");
            $stmt->bind_param("iss", $userId, $message, $createdAt);
            $stmt->execute();
            echo json_encode(['success' => true, 'message' => 'Fine marked as paid']);
        } else {
            echo json_encode(['error' => 'Failed to mark fine as paid']);
        }
        break;
    case 'getAllUsers':
        restrictAccess(['librarian']);
        $stmt = $conn->prepare("SELECT id, fullName, username, email, userType, role, level, approved, profilePicture FROM users");
        $stmt->execute();
        $result = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        echo json_encode($result);
        break;
    case 'approveUser':
        restrictAccess(['librarian']);
        $input = json_decode(file_get_contents('php://input'), true);
        $userId = $input['userId'] ?? '';
        if (!$userId || !is_numeric($userId)) {
            echo json_encode(['error' => 'Invalid user ID']);
            exit;
        }
        $userId = (int)$userId;
        $stmt = $conn->prepare("UPDATE users SET approved = TRUE WHERE id = ?");
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        if ($stmt->affected_rows > 0) {
            // Add notification
            $message = "Your account was approved by the librarian on " . date('Y-m-d H:i:s') . ".";
            $createdAt = date('Y-m-d H:i:s');
            $stmt = $conn->prepare("INSERT INTO notifications (userId, message, createdAt) VALUES (?, ?, ?)");
            $stmt->bind_param("iss", $userId, $message, $createdAt);
            $stmt->execute();
            echo json_encode(['success' => true, 'message' => 'User approved successfully']);
        } else {
            echo json_encode(['error' => 'Failed to approve user']);
        }
        break;
    case 'deleteUser':
        restrictAccess(['librarian']);
        $input = json_decode(file_get_contents('php://input'), true);
        $userId = $input['userId'] ?? '';
        if (!$userId || !is_numeric($userId)) {
            echo json_encode(['error' => 'Invalid user ID']);
            exit;
        }
        $userId = (int)$userId;
        $stmt = $conn->prepare("DELETE FROM users WHERE id = ?");
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        if ($stmt->affected_rows > 0) {
            echo json_encode(['success' => true, 'message' => 'User deleted successfully']);
        } else {
            echo json_encode(['error' => 'Failed to delete user']);
        }
        break;
    case 'addBook':
        restrictAccess(['librarian']);
        $input = json_decode(file_get_contents('php://input'), true);
        $title = $input['title'] ?? '';
        $author = $input['author'] ?? '';
        $isbn = $input['isbn'] ?? '';
        $publication_year = $input['publication_year'] ?? '';
        $category = $input['category'] ?? '';
        if (!$title || !$author || !$isbn || !$publication_year || !$category) {
            error_log("Add book error: Missing required fields");
            echo json_encode(['error' => 'All fields are required']);
            exit;
        }
        $stmt = $conn->prepare("SELECT id FROM books WHERE isbn = ?");
        $stmt->bind_param("s", $isbn);
        $stmt->execute();
        if ($stmt->get_result()->num_rows > 0) {
            error_log("Add book error: ISBN already exists");
            echo json_encode(['error' => 'ISBN already exists']);
            exit;
        }
        $stmt = $conn->prepare("INSERT INTO books (title, author, isbn, publication_year, category, available) VALUES (?, ?, ?, ?, ?, TRUE)");
        $stmt->bind_param("sssss", $title, $author, $isbn, $publication_year, $category);
        if ($stmt->execute()) {
            error_log("Add book success: Book $title added");
            echo json_encode(['success' => true, 'message' => 'Book added successfully']);
        } else {
            error_log("Add book error: " . $stmt->error);
            echo json_encode(['error' => 'Failed to add book: ' . $stmt->error]);
        }
        break;
    case 'getAllBooks':
        restrictAccess(['librarian']);
        $stmt = $conn->prepare("SELECT id, title, author, isbn, publication_year, category, available FROM books");
        $stmt->execute();
        $result = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        echo json_encode($result);
        break;
    case 'editBook':
        restrictAccess(['librarian']);
        $input = json_decode(file_get_contents('php://input'), true);
        $bookId = $input['bookId'] ?? '';
        $title = $input['title'] ?? '';
        $author = $input['author'] ?? '';
        $isbn = $input['isbn'] ?? '';
        $publication_year = $input['publication_year'] ?? '';
        $category = $input['category'] ?? '';
        if (!$bookId || !is_numeric($bookId) || !$title || !$author || !$isbn || !$publication_year || !$category) {
            error_log("Edit book error: Missing required fields");
            echo json_encode(['error' => 'All fields are required']);
            exit;
        }
        $bookId = (int)$bookId;
        $stmt = $conn->prepare("SELECT id FROM books WHERE isbn = ? AND id != ?");
        $stmt->bind_param("si", $isbn, $bookId);
        $stmt->execute();
        if ($stmt->get_result()->num_rows > 0) {
            error_log("Edit book error: ISBN already exists");
            echo json_encode(['error' => 'ISBN already exists']);
            exit;
        }
        $stmt = $conn->prepare("UPDATE books SET title = ?, author = ?, isbn = ?, publication_year = ?, category = ? WHERE id = ?");
        $stmt->bind_param("sssssi", $title, $author, $isbn, $publication_year, $category, $bookId);
        if ($stmt->execute()) {
            error_log("Edit book success: Book ID $bookId updated");
            echo json_encode(['success' => true, 'message' => 'Book updated successfully']);
        } else {
            error_log("Edit book error: " . $stmt->error);
            echo json_encode(['error' => 'Failed to update book: ' . $stmt->error]);
        }
        break;
    case 'deleteBook':
        restrictAccess(['librarian']);
        $input = json_decode(file_get_contents('php://input'), true);
        $bookId = $input['bookId'] ?? '';
        if (!$bookId || !is_numeric($bookId)) {
            echo json_encode(['error' => 'Invalid book ID']);
            exit;
        }
        $bookId = (int)$bookId;
        $stmt = $conn->prepare("SELECT id FROM borrowings WHERE bookId = ? AND returnDate IS NULL");
        $stmt->bind_param("i", $bookId);
        $stmt->execute();
        if ($stmt->get_result()->num_rows > 0) {
            echo json_encode(['error' => 'Cannot delete book: It is currently borrowed']);
            exit;
        }
        $stmt = $conn->prepare("DELETE FROM books WHERE id = ?");
        $stmt->bind_param("i", $bookId);
        $stmt->execute();
        if ($stmt->affected_rows > 0) {
            echo json_encode(['success' => true, 'message' => 'Book deleted successfully']);
        } else {
            echo json_encode(['error' => 'Failed to delete book']);
        }
        break;
    case 'generateReport':
        restrictAccess(['librarian']);
        $reportType = $_GET['reportType'] ?? '';
        switch ($reportType) {
            case 'borrowings':
                $stmt = $conn->prepare("SELECT b.id, u.username, bk.title, b.borrowDate, b.dueDate, b.returnDate FROM borrowings b JOIN users u ON b.userId = u.id JOIN books bk ON b.bookId = bk.id");
                $stmt->execute();
                $result = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
                echo json_encode(['headers' => ['ID', 'User', 'Book', 'Borrow Date', 'Due Date', 'Return Date'], 'data' => $result]);
                break;
            case 'fines':
                $stmt = $conn->prepare("SELECT f.id, u.username, bk.title, f.amount, f.paid FROM fines f JOIN borrowings bo ON f.borrowingId = bo.id JOIN books bk ON bo.bookId = bk.id JOIN users u ON f.userId = u.id");
                $stmt->execute();
                $result = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
                echo json_encode(['headers' => ['ID', 'User', 'Book', 'Amount', 'Paid'], 'data' => $result]);
                break;
            default:
                echo json_encode(['error' => 'Invalid report type']);
                break;
        }
        break;
    default:
        error_log("Invalid action: $action");
        echo json_encode(['error' => 'Invalid action']);
        break;
}
?>