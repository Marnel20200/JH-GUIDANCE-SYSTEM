<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require 'vendor/autoload.php';
use NotificationAPI\NotificationAPI;

session_start();

// Handle logout
if (isset($_GET['action']) && $_GET['action'] === 'logout') {
    session_unset();
    session_destroy();
    header("Location: login.php");
    exit();
}

// Check admin/staff access
if (!isset($_SESSION['username']) || !in_array(strtolower($_SESSION['role']), ['admin', 'staff'])) {
    if (isset($_SESSION['role']) && strtolower($_SESSION['role']) === 'student') {
        header("Location: studland.php");
    } else {
        header("Location: login.php");
    }
    exit();
}

// Database connection
try {
    $pdo = new PDO("mysql:host=localhost;dbname=guidance;charset=utf8mb4", "root", "");
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    error_log("Database connection failed: " . $e->getMessage());
    die("Database connection failed. Check server logs.");
}

// Fetch admin info
$stmt = $pdo->prepare("SELECT AccountID, UserName, Role FROM account WHERE UserName = ? AND IsActive = 1");
$stmt->execute([$_SESSION['username']]);
$admin = $stmt->fetch(PDO::FETCH_ASSOC);
$adminId = $admin ? $admin['AccountID'] : 0;
$adminName = $admin ? $admin['UserName'] : 'Unknown User';
$adminRole = $admin ? $admin['Role'] : 'Admin';

// Handle form submission status update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_form_status') {
    $status = filter_var($_POST['form_status'] ?? '', FILTER_SANITIZE_STRING);
    if (in_array($status, ['open', 'closed'])) {
        try {
            $stmt = $pdo->prepare("INSERT INTO settings (FormSubmissionStatus, LastUpdated) VALUES (?, NOW())");
            $stmt->execute([$status]);
            header("Location: Admin-Dashboard.php?page=dashboard");
            exit();
        } catch (PDOException $e) {
            error_log("Form status update failed: " . $e->getMessage());
            echo "<script>alert('Failed to update form status: " . htmlspecialchars($e->getMessage()) . "');</script>";
        }
    } else {
        echo "<script>alert('Invalid form status.');</script>";
    }
}

// Fetch current form submission status
$stmt = $pdo->query("SELECT FormSubmissionStatus FROM settings ORDER BY LastUpdated DESC LIMIT 1");
$currentFormStatus = $stmt->fetchColumn() ?: 'open';

// Handle page navigation
$page = $_GET['page'] ?? 'dashboard';

// Fetch dashboard counts
try {
    $stmt = $pdo->query("SELECT 
        (SELECT COUNT(DISTINCT StudentID) FROM form) AS studentsCount,
        (SELECT COUNT(*) FROM guidancerecord) AS guidanceCount,
        (SELECT COUNT(*) FROM form WHERE ApproveStat = 0) AS pendingCount");
    $counts = $stmt->fetch(PDO::FETCH_ASSOC);
    $studentsCount = $counts['studentsCount'] ?? 0;
    $guidanceCount = $counts['guidanceCount'] ?? 0;
    $pendingCount = $counts['pendingCount'] ?? 0;
} catch (PDOException $e) {
    error_log("Count query failed: " . $e->getMessage());
    $studentsCount = $guidanceCount = $pendingCount = 0;
}

// Fetch cases by year level
try {
    $casesByYearLevel = $pdo->query("SELECT s.YearLevel AS YearLevel, COUNT(*) as Count 
        FROM guidancerecord g JOIN student s ON g.StudentID = s.StudentID 
        GROUP BY s.YearLevel")->fetchAll(PDO::FETCH_ASSOC);
    if (!$casesByYearLevel) {
        $casesByYearLevel = array_map(fn($level) => ['YearLevel' => $level, 'Count' => 0], ['1', '2', '3', '4']);
    }
} catch (PDOException $e) {
    $casesByYearLevel = array_map(fn($level) => ['YearLevel' => $level, 'Count' => 0], ['1', '2', '3', '4']);
}

// Fetch students by year
try {
    $studentsByYear = $pdo->query("SELECT YearLevel, COUNT(*) as Count FROM student GROUP BY YearLevel")->fetchAll(PDO::FETCH_ASSOC);
    if (!$studentsByYear) {
        $studentsByYear = array_map(fn($level) => ['YearLevel' => $level, 'Count' => 0], ['1', '2', '3', '4']);
    }
} catch (PDOException $e) {
    $studentsByYear = array_map(fn($level) => ['YearLevel' => $level, 'Count' => 0], ['1', '2', '3', '4']);
}

// Handle student search and filters
$search = ($page === 'students' || $page === 'forms') && isset($_GET['search']) ? $_GET['search'] : '';
$yearFilter = ($page === 'students' || $page === 'forms') && isset($_GET['year']) ? $_GET['year'] : '';
$courseFilter = ($page === 'students' || $page === 'forms') && isset($_GET['course']) ? $_GET['course'] : '';

// Pagination settings
$itemsPerPage = 10;
$currentPage = isset($_GET['p']) && is_numeric($_GET['p']) ? max(1, intval($_GET['p'])) : 1;
$offset = ($currentPage - 1) * $itemsPerPage;

// Sorting settings
$sortOrder = isset($_GET['sort']) && in_array($_GET['sort'], ['newest', 'oldest']) ? $_GET['sort'] : 'newest';
$orderBy = $sortOrder === 'newest' ? 'DESC' : 'ASC';

// Student query with pagination and sorting - FIXED: Added proper JOIN for form status
$studentQuery = "SELECT s.StudentID as id, CONCAT(s.LastName, ', ', s.FirstName, ' ', s.MiddleName) as name, 
                 s.YearLevel as year, s.Course as course, a.UserName as email,
                 f.ApproveStat as form_status, f.FormID as form_id
                 FROM student s 
                 JOIN account a ON s.AccountID = a.AccountID 
                 LEFT JOIN form f ON s.StudentID = f.StudentID 
                 WHERE 1=1";
$studentCountQuery = "SELECT COUNT(DISTINCT s.StudentID) FROM student s 
                      JOIN account a ON s.AccountID = a.AccountID 
                      LEFT JOIN form f ON s.StudentID = f.StudentID 
                      WHERE 1=1";
$studentParams = [];
if ($search) {
    $studentQuery .= " AND (s.LastName LIKE ? OR s.FirstName LIKE ? OR s.MiddleName LIKE ?)";
    $studentCountQuery .= " AND (s.LastName LIKE ? OR s.FirstName LIKE ? OR s.MiddleName LIKE ?)";
    $studentParams = array_fill(0, 3, "%$search%");
}
if ($yearFilter) {
    $studentQuery .= " AND s.YearLevel = ?";
    $studentCountQuery .= " AND s.YearLevel = ?";
    $studentParams[] = $yearFilter;
}
if ($courseFilter) {
    $studentQuery .= " AND s.Course LIKE ?";
    $studentCountQuery .= " AND s.Course LIKE ?";
    $studentParams[] = "%$courseFilter%";
}

// Group by student to avoid duplicates when student has multiple forms
$studentQuery .= " GROUP BY s.StudentID";

// Add sorting for student list
$studentQuery .= " ORDER BY s.StudentID $orderBy";

// Count total distinct students
$totalStudents = 0;
$totalPagesStudents = 1;
try {
    $stmt = $pdo->prepare($studentCountQuery);
    $stmt->execute($studentParams);
    $totalStudents = $stmt->fetchColumn();
    $totalPagesStudents = ceil($totalStudents / $itemsPerPage);
} catch (PDOException $e) {
    error_log("Student count query failed: " . $e->getMessage());
}

// Add pagination to student query
$studentQuery .= " LIMIT $itemsPerPage OFFSET $offset";

$students = [];
try {
    $stmt = $pdo->prepare($studentQuery);
    $stmt->execute($studentParams);
    $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // FIXED: Create a new array instead of modifying by reference
    $updatedStudents = [];
    foreach ($students as $student) {
        // Get the latest form status for each student
        $stmt = $pdo->prepare("SELECT FormID, ApproveStat FROM form WHERE StudentID = ? ORDER BY FormID DESC LIMIT 1");
        $stmt->execute([$student['id']]);
        $form = $stmt->fetch(PDO::FETCH_ASSOC);
        
        $updatedStudent = $student;
        $updatedStudent['form_status'] = $form ? $form['ApproveStat'] : null;
        $updatedStudent['form_id'] = $form ? $form['FormID'] : null;
        $updatedStudents[] = $updatedStudent;
    }
    $students = $updatedStudents;
} catch (PDOException $e) {
    error_log("Student query failed: " . $e->getMessage());
}

// Fetch courses and years for filters AND for registration dropdowns
$courses = [];
$years = [];
try {
    $courses = $pdo->query("SELECT DISTINCT s.Course 
                        FROM student s 
                        WHERE s.Course != '' AND s.Course IS NOT NULL ORDER BY s.Course")->fetchAll(PDO::FETCH_COLUMN);
    $years = $pdo->query("SELECT DISTINCT s.YearLevel 
                      FROM student s 
                      WHERE s.YearLevel != '' AND s.YearLevel IS NOT NULL ORDER BY s.YearLevel")->fetchAll(PDO::FETCH_COLUMN);
} catch (PDOException $e) {
    error_log("Course/Year query failed: " . $e->getMessage());
}

// Fetch testing records
$testingReports = [];
try {
    $testingQuery = "SELECT s.StudentID, CONCAT(s.LastName, ', ', s.FirstName, ' ', s.MiddleName) as student, 
                     s.YearLevel as year, s.Course as course, t.DateTaken as date, t.TestName as test, 
                     t.Purpose as purpose, t.Result as result 
                     FROM testingrecord t JOIN student s ON t.StudentID = s.StudentID";
    $stmt = $pdo->prepare($testingQuery);
    $stmt->execute();
    $testingReports = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log("Testing reports query failed: " . $e->getMessage());
}

// Fetch guidance records
$guidanceReports = [];
try {
    $guidanceQuery = "SELECT s.StudentID, CONCAT(s.LastName, ', ', s.FirstName, ' ', s.MiddleName) as student, 
                      s.YearLevel as year, s.Course as course, g.Date as date, a.UserName as counselor, 
                      g.Purpose as purpose, g.Remarks as remarks 
                      FROM guidancerecord g 
                      JOIN student s ON g.StudentID = s.StudentID 
                      JOIN account a ON g.AccountID = a.AccountID";
    $stmt = $pdo->prepare($guidanceQuery);
    $stmt->execute();
    $guidanceReports = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log("Guidance reports query failed: " . $e->getMessage());
}

// Fetch users
$users = [];
try {
    $userQuery = "SELECT AccountID as id, UserName as name, Role as role 
                  FROM account WHERE Role IN ('Admin', 'Staff') AND IsActive = 1";
    $stmt = $pdo->prepare($userQuery);
    $stmt->execute();
    $users = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log("Users query failed: " . $e->getMessage());
}

// Form filtering for pending forms section
$formStatusFilter = isset($_GET['form_status']) ? $_GET['form_status'] : '';
$formSearch = isset($_GET['form_search']) ? $_GET['form_search'] : '';

// Fetch all forms (pending and approved) with filters - FIXED: Check if CreatedAt column exists
try {
    // Check if CreatedAt column exists
    $columnCheck = $pdo->query("SHOW COLUMNS FROM form LIKE 'CreatedAt'")->fetch();
    $hasCreatedAt = $columnCheck ? true : false;
    
    $formQuery = "SELECT f.FormID, s.StudentID, CONCAT(s.LastName, ', ', s.FirstName, ' ', s.MiddleName) as student, 
                  f.Approvedate, f.ApproveStat, f.CivilStatus, f.Contactnum, f.Email, f.Address, 
                  f.Nationality, f.Religion";
    if ($hasCreatedAt) {
        $formQuery .= ", f.CreatedAt";
    } else {
        $formQuery .= ", f.FormID as CreatedAt"; // Fallback
    }
    $formQuery .= " FROM form f JOIN student s ON f.StudentID = s.StudentID WHERE 1=1";
    
    $formCountQuery = "SELECT COUNT(*) FROM form f JOIN student s ON f.StudentID = s.StudentID WHERE 1=1";
    $formParams = [];

    if ($formSearch) {
        $formQuery .= " AND (s.LastName LIKE ? OR s.FirstName LIKE ? OR s.MiddleName LIKE ? OR f.Email LIKE ?)";
        $formCountQuery .= " AND (s.LastName LIKE ? OR s.FirstName LIKE ? OR s.MiddleName LIKE ? OR f.Email LIKE ?)";
        $formParams = array_fill(0, 4, "%$formSearch%");
    }

    if ($formStatusFilter !== '') {
        $statusValue = $formStatusFilter === 'approved' ? 1 : 0;
        $formQuery .= " AND f.ApproveStat = ?";
        $formCountQuery .= " AND f.ApproveStat = ?";
        $formParams[] = $statusValue;
    }

    // Add sorting for forms
    $orderColumn = $hasCreatedAt ? "f.CreatedAt" : "f.FormID";
    $formQuery .= " ORDER BY $orderColumn $orderBy";

    // Count total forms
    $totalForms = 0;
    $totalPagesForms = 1;
    $stmt = $pdo->prepare($formCountQuery);
    $stmt->execute($formParams);
    $totalForms = $stmt->fetchColumn();
    $totalPagesForms = ceil($totalForms / $itemsPerPage);

    // Add pagination to form query
    $formQuery .= " LIMIT $itemsPerPage OFFSET $offset";

    $stmt = $pdo->prepare($formQuery);
    $stmt->execute($formParams);
    $forms = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log("Forms query failed: " . $e->getMessage());
    $forms = [];
    $totalForms = 0;
    $totalPagesForms = 1;
}

// Handle form and student actions 
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $error_message = '';
    if (in_array($_POST['action'], ['approve_form', 'reject_form', 'undo_form_approval'])) {
        $formId = filter_var($_POST['form_id'] ?? 0, FILTER_VALIDATE_INT);
        if ($formId === false || $formId < 0) {
            $error_message = "Invalid form ID.";
        } else {
            try {
                $pdo->beginTransaction();

                if ($_POST['action'] === 'approve_form') {
                    // ✅ APPROVE FORM
                    $stmt = $pdo->prepare("UPDATE form SET ApproveStat = 1, Approvedate = ? WHERE FormID = ?");
                    $stmt->execute([date('Y-m-d'), $formId]);

                    // Fetch form details for notification
                    $stmt = $pdo->prepare("SELECT Email, Contactnum FROM form WHERE FormID = ?");
                    $stmt->execute([$formId]);
                    $formDetails = $stmt->fetch(PDO::FETCH_ASSOC);

                    if ($formDetails) {
                        $email = $formDetails['Email'];
                        $contact = $formDetails['Contactnum'];
                        $phone = '+63' . substr($contact, 1); // Convert 09... → +639...

                        $notificationapi = new NotificationAPI(
                            "8tzrict1toxad6v7ghfpe52l4i", // Client ID
                            "wr1wd99a4fp4oyhahsyfaq5yea7hb0cnyu66gp9wn6ca5maegfutbszw64" // Client Secret
                        );

                        $notificationapi->send([
                            'type' => 'approval',
                            'to' => [
                                'id' => $email,
                                'email' => $email,
                                'number' => $phone
                            ],
                            'templateId' => 'template_one'
                        ]);
                    }

                } elseif ($_POST['action'] === 'reject_form') {
                    // ❌ REJECT FORM
                    $stmt = $pdo->prepare("SELECT StudentID, Email, Contactnum FROM form WHERE FormID = ?");
                    $stmt->execute([$formId]);
                    $formDetails = $stmt->fetch(PDO::FETCH_ASSOC);

                    if ($formDetails) {
                        $email = $formDetails['Email'];
                        $contact = $formDetails['Contactnum'];
                        $phone = '+63' . substr($contact, 1);

                        // Delete form
                        $stmt = $pdo->prepare("DELETE FROM form WHERE FormID = ?");
                        $stmt->execute([$formId]);

                        // Set rejection flag in session
                        $_SESSION['form_rejected_' . $formDetails['StudentID']] = true;

                        // 🔔 Send rejection notification
                        $notificationapi = new NotificationAPI(
                            "8tzrict1toxad6v7ghfpe52l4i", // Client ID
                            "wr1wd99a4fp4oyhahsyfaq5yea7hb0cnyu66gp9wn6ca5maegfutbszw64" // Client Secret
                        );

                        $notificationapi->send([
                            'type' => 'approval',
                            'to' => [
                                'id' => $email,
                                'email' => $email,
                                'number' => $phone
                            ],
                            'templateId' => 'template_two'
                        ]);
                    } else {
                        $error_message = "Form not found.";
                    }

                } elseif ($_POST['action'] === 'undo_form_approval') {
                    // 🔄 UNDO APPROVAL
                    $stmt = $pdo->prepare("UPDATE form SET ApproveStat = 0, Approvedate = NULL WHERE FormID = ?");
                    $stmt->execute([$formId]);
                }

                $pdo->commit();
                header("Location: Admin-Dashboard.php?page=pendingForms");
                exit();

            } catch (PDOException $e) {
                $pdo->rollBack();
                $error_message = "Database error: " . $e->getMessage();
            } catch (Exception $e) {
                $pdo->rollBack();
                $error_message = "Notification error: " . $e->getMessage();
            }
        }
    }

    if ($_POST['action'] === 'add_user') {
        $name = filter_var($_POST['name'] ?? '', FILTER_SANITIZE_STRING);
        $password = $_POST['password'] ? password_hash($_POST['password'], PASSWORD_DEFAULT) : password_hash('default123', PASSWORD_DEFAULT);
        $role = $_POST['role'] ?? '';
        if (!preg_match('/^[a-zA-Z0-9_]{3,50}$/', $name)) {
            $error_message = "Invalid username. Use 3-50 alphanumeric characters or underscores.";
        } elseif (!in_array($role, ['Admin', 'Staff'])) {
            $error_message = "Invalid role selected.";
        } else {
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM account WHERE UserName = ?");
            $stmt->execute([$name]);
            if ($stmt->fetchColumn() > 0) {
                $error_message = "Username already exists.";
            } else {
                $stmt = $pdo->prepare("INSERT INTO account (UserName, Password, Role, IsActive) VALUES (?, ?, ?, 1)");
                $stmt->execute([$name, $password, $role]);
                header("Location: Admin-Dashboard.php?page=userManagement");
                exit();
            }
        }
    }
    
    if ($_POST['action'] === 'delete_user') {
        $id = filter_var($_POST['id'] ?? 0, FILTER_VALIDATE_INT);
        if ($id === false || $id <= 0) {
            $error_message = "Invalid user ID.";
        } elseif ($id == $adminId) {
            $error_message = "Cannot delete your own account.";
        } else {
            $stmt = $pdo->prepare("DELETE FROM account WHERE AccountID = ? AND Role IN ('Admin', 'Staff')");
            $stmt->execute([$id]);
            header("Location: Admin-Dashboard.php?page=userManagement");
            exit();
        }
    }
    
    if ($_POST['action'] === 'delete_student') {
        $studentId = filter_var($_POST['student_id'] ?? 0, FILTER_VALIDATE_INT);
        if ($studentId === false || $studentId <= 0) {
            $error_message = "Invalid student ID.";
        } else {
            try {
                $pdo->beginTransaction();
                
                // Check if student exists
                $stmt = $pdo->prepare("SELECT AccountID, FirstName, LastName FROM student WHERE StudentID = ?");
                $stmt->execute([$studentId]);
                $student = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if (!$student) {
                    throw new Exception("Student not found.");
                }
                
                $studentName = htmlspecialchars($student['FirstName'] . ' ' . $student['LastName']);
                
                // Check if student has any active forms or records
                $stmt = $pdo->prepare("SELECT COUNT(*) FROM form WHERE StudentID = ? AND ApproveStat = 0");
                $stmt->execute([$studentId]);
                $hasPendingForms = $stmt->fetchColumn() > 0;
                
                if ($hasPendingForms) {
                    throw new Exception("Cannot delete student '$studentName' because they have pending forms. Please reject/approve all forms first.");
                }
                
                // Check if student has guidance records
                $stmt = $pdo->prepare("SELECT COUNT(*) FROM guidancerecord WHERE StudentID = ?");
                $stmt->execute([$studentId]);
                $hasGuidanceRecords = $stmt->fetchColumn() > 0;
                
                // Check if student has testing records
                $stmt = $pdo->prepare("SELECT COUNT(*) FROM testingrecord WHERE StudentID = ?");
                $stmt->execute([$studentId]);
                $hasTestingRecords = $stmt->fetchColumn() > 0;
                
                // Delete from student table
                $stmt = $pdo->prepare("DELETE FROM student WHERE StudentID = ?");
                $stmt->execute([$studentId]);
                
                // Delete from account table
                $stmt = $pdo->prepare("DELETE FROM account WHERE AccountID = ?");
                $stmt->execute([$student['AccountID']]);
                
                $pdo->commit();
                
                // Log successful deletion
                error_log("Student '$studentName' (ID: $studentId) deleted successfully by admin '$adminName'");
                
                header("Location: Admin-Dashboard.php?page=students&deleted=true");
                exit();
                
            } catch (PDOException $e) {
                $pdo->rollBack();
                $error_message = "Database error: " . $e->getMessage();
                error_log("Failed to delete student ID $studentId: " . $e->getMessage());
            } catch (Exception $e) {
                $pdo->rollBack();
                $error_message = $e->getMessage();
                error_log("Failed to delete student ID $studentId: " . $e->getMessage());
            }
        }
    }
    
    if ($_POST['action'] === 'register_student') {
        try {
            $pdo->beginTransaction();

            // Account details
            $username = filter_var($_POST['username'] ?? '', FILTER_SANITIZE_EMAIL);
            $password = password_hash($_POST['password'] ?: 'student123', PASSWORD_DEFAULT);
            if (!filter_var($username, FILTER_VALIDATE_EMAIL)) {
                throw new Exception("Invalid email format.");
            }
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM account WHERE UserName = ?");
            $stmt->execute([$username]);
            if ($stmt->fetchColumn() > 0) {
                throw new Exception("Username already exists.");
            }
            $stmt = $pdo->prepare("INSERT INTO account (UserName, Password, Role, IsActive) VALUES (?, ?, 'Student', 1)");
            $stmt->execute([$username, $password]);
            $accountId = $pdo->lastInsertId();

            // Student details
            $firstName = filter_var($_POST['first_name'] ?? '', FILTER_SANITIZE_STRING);
            $middleName = filter_var($_POST['middle_name'] ?? '', FILTER_SANITIZE_STRING);
            $lastName = filter_var($_POST['last_name'] ?? '', FILTER_SANITIZE_STRING);
            $yearLevel = filter_var($_POST['year_level'] ?? '', FILTER_SANITIZE_STRING);
            $course = filter_var($_POST['course'] ?? '', FILTER_SANITIZE_STRING);
            if (empty($firstName) || empty($lastName) || empty($yearLevel) || empty($course)) {
                throw new Exception("Required student fields are missing.");
            }
            $stmt = $pdo->prepare("INSERT INTO student (AccountID, FirstName, MiddleName, LastName, YearLevel, Course) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->execute([$accountId, $firstName, $middleName, $lastName, $yearLevel, $course]);

            $pdo->commit();
            header("Location: Admin-Dashboard.php?page=students&registered=true");
            exit();
        } catch (Exception $e) {
            $pdo->rollBack();
            $error_message = "Failed to register student: " . $e->getMessage();
        }
    }
    
    // NEW: Handle student edit
    if ($_POST['action'] === 'edit_student') {
        $studentId = filter_var($_POST['student_id'] ?? 0, FILTER_VALIDATE_INT);
        $firstName = filter_var($_POST['first_name'] ?? '', FILTER_SANITIZE_STRING);
        $middleName = filter_var($_POST['middle_name'] ?? '', FILTER_SANITIZE_STRING);
        $lastName = filter_var($_POST['last_name'] ?? '', FILTER_SANITIZE_STRING);
        $yearLevel = filter_var($_POST['year_level'] ?? '', FILTER_SANITIZE_STRING);
        $course = filter_var($_POST['course'] ?? '', FILTER_SANITIZE_STRING);
        $email = filter_var($_POST['email'] ?? '', FILTER_SANITIZE_EMAIL);
        
        if ($studentId === false || $studentId <= 0) {
            $error_message = "Invalid student ID.";
        } elseif (empty($firstName) || empty($lastName) || empty($yearLevel) || empty($course) || empty($email)) {
            $error_message = "All fields are required.";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error_message = "Invalid email format.";
        } else {
            try {
                $pdo->beginTransaction();
                
                // Check if student exists
                $stmt = $pdo->prepare("SELECT AccountID FROM student WHERE StudentID = ?");
                $stmt->execute([$studentId]);
                $student = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if (!$student) {
                    throw new Exception("Student not found.");
                }
                
                // Check if email already exists for another account
                $stmt = $pdo->prepare("SELECT COUNT(*) FROM account WHERE UserName = ? AND AccountID != ?");
                $stmt->execute([$email, $student['AccountID']]);
                if ($stmt->fetchColumn() > 0) {
                    throw new Exception("Email already exists for another user.");
                }
                
                // Update account table (email)
                $stmt = $pdo->prepare("UPDATE account SET UserName = ? WHERE AccountID = ?");
                $stmt->execute([$email, $student['AccountID']]);
                
                // Update student table
                $stmt = $pdo->prepare("UPDATE student SET FirstName = ?, MiddleName = ?, LastName = ?, YearLevel = ?, Course = ? WHERE StudentID = ?");
                $stmt->execute([$firstName, $middleName, $lastName, $yearLevel, $course, $studentId]);
                
                $pdo->commit();
                
                // Log successful edit
                error_log("Student ID $studentId updated successfully by admin '$adminName'");
                
                header("Location: Admin-Dashboard.php?page=students&edited=true");
                exit();
                
            } catch (PDOException $e) {
                $pdo->rollBack();
                $error_message = "Database error: " . $e->getMessage();
                error_log("Failed to edit student ID $studentId: " . $e->getMessage());
            } catch (Exception $e) {
                $pdo->rollBack();
                $error_message = $e->getMessage();
                error_log("Failed to edit student ID $studentId: " . $e->getMessage());
            }
        }
    }
    
    if ($error_message) {
        echo "<script>alert('$error_message');</script>";
    }
}

if ($page === 'getStudentDetails' && isset($_GET['studentId'])) {
    try {
        $studentId = filter_var($_GET['studentId'], FILTER_VALIDATE_INT);
        if ($studentId === false || $studentId <= 0) {
            throw new Exception('Invalid student ID format');
        }

        $stmt = $pdo->prepare("SELECT s.StudentID, s.FirstName, s.MiddleName, s.LastName, s.YearLevel, s.Course, a.UserName as email, ai.ProfilePicture 
                               FROM student s 
                               JOIN account a ON s.AccountID = a.AccountID 
                               LEFT JOIN additionalinformation ai ON s.StudentID = ai.StudentID 
                               WHERE s.StudentID = ?");
        $stmt->execute([$studentId]);
        $student = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$student) {
            throw new Exception('Student not found');
        }

        header('Content-Type: application/json');
        echo json_encode($student);
        exit();
    } catch (Exception $e) {
        header('Content-Type: application/json');
        echo json_encode(['error' => $e->getMessage()]);
        exit();
    }
}

if ($page === 'getFormDetails' && isset($_GET['formId'])) {
    try {
        $formId = filter_var($_GET['formId'], FILTER_VALIDATE_INT);
        if ($formId === false || $formId <= 0) {
            throw new Exception('Invalid form ID format');
        }

        $stmt = $pdo->prepare("SELECT f.*, CONCAT(s.LastName, ', ', s.FirstName, ' ', s.MiddleName) as student, 
                               ai.*, ai.ProfilePicture, mi.* 
                               FROM form f 
                               JOIN student s ON f.StudentID = s.StudentID 
                               LEFT JOIN additionalinformation ai ON f.AID = ai.AID 
                               LEFT JOIN marriageinformation mi ON f.MarriageID = mi.MarriageID 
                               WHERE f.FormID = ?");
        $stmt->execute([$formId]);
        $form = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$form) {
            throw new Exception('Form not found');
        }

        header('Content-Type: application/json');
        echo json_encode([
            'student' => $form['student'],
            'CivilStatus' => $form['CivilStatus'],
            'Contactnum' => $form['Contactnum'],
            'Email' => $form['Email'],
            'Address' => $form['Address'],
            'Nationality' => $form['Nationality'],
            'Religion' => $form['Religion'],
            'Approvedate' => $form['Approvedate'],
            'additional' => [
                'LivingArrangement' => $form['LivingArrangement'] ?? null,
                'SourceofFinancial' => $form['SourceofFinancial'] ?? null,
                'Transportation' => $form['Transportation'] ?? null,
                'EmergencyName' => $form['EmergencyName'] ?? null,
                'EmergencyAddress' => $form['EmergencyAddress'] ?? null,
                'EmergencyNumber' => $form['EmergencyNumber'] ?? null
            ],
            'marriage' => [
                'FirstName' => $form['FirstName'] ?? null,
                'MiddleName' => $form['MiddleName'] ?? null,
                'LastName' => $form['LastName'] ?? null,
                'DateOfBirth' => $form['DateOfBirth'] ?? null,
                'Nationality' => $form['Nationality'] ?? null,
                'NumberOfChildren' => $form['NumberOfChildren'] ?? null,
                'DateOfMarriage' => $form['DateOfMarriage'] ?? null
            ],
            'profilePicture' => $form['ProfilePicture'] ?? null
        ]);
        exit();
    } catch (Exception $e) {
        header('Content-Type: application/json');
        echo json_encode(['error' => $e->getMessage()]);
        exit();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard</title>
    <link rel="stylesheet" href="dash.css">
    <style>
        /* Additional styles for dropdowns */
        .form-group select {
            width: 100%;
            padding: 8px;
            border: 1px solid #ccc;
            border-radius: 4px;
            font-size: 14px;
            background-color: white;
        }
        .form-group select:focus {
            border-color: #4caf50;
            outline: none;
            box-shadow: 0 0 5px rgba(76, 175, 80, 0.3);
        }
        
        /* Pagination styles */
        .pagination {
            display: flex;
            justify-content: center;
            margin-top: 20px;
            gap: 5px;
        }
        
        .pagination a, .pagination span {
            padding: 8px 12px;
            border: 1px solid #ddd;
            border-radius: 4px;
            text-decoration: none;
            color: #333;
            background-color: #fff;
        }
        
        .pagination a:hover {
            background-color: #f0f0f0;
        }
        
        .pagination .active {
            background-color: #4caf50;
            color: white;
            border-color: #4caf50;
        }
        
        .pagination .disabled {
            color: #ccc;
            pointer-events: none;
        }
        
        /* Sorting controls */
        .sorting-controls {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            padding: 10px;
            background-color: #f9f9f9;
            border-radius: 5px;
        }
        
        .sort-select {
            padding: 5px 10px;
            border: 1px solid #ddd;
            border-radius: 4px;
            background-color: white;
        }
        
        .items-per-page {
            color: #666;
            font-size: 14px;
        }
        
        /* Success message */
        .success-message {
            background-color: #d4edda;
            color: #155724;
            padding: 10px;
            border-radius: 5px;
            margin-bottom: 20px;
            border: 1px solid #c3e6cb;
        }
        
        /* Info message */
        .info-message {
            background-color: #d1ecf1;
            color: #0c5460;
            padding: 10px;
            border-radius: 5px;
            margin-bottom: 20px;
            border: 1px solid #bee5eb;
        }
        
        /* Filter form */
        .filter-form {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-bottom: 20px;
            padding: 15px;
            background-color: #f5f5f5;
            border-radius: 5px;
        }
        
        .filter-form .form-group {
            display: flex;
            flex-direction: column;
        }
        
        .filter-form label {
            margin-bottom: 5px;
            font-weight: bold;
        }
        
        .filter-form .btn {
            align-self: flex-end;
            margin-bottom: 5px;
        }
        
        /* Edit button */
        .btn.edit {
            background: #ffc107;
            color: #212529;
        }
        
        .btn.edit:hover {
            background: #e0a800;
        }
        
        /* Modal buttons */
        .modal-buttons {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            margin-top: 20px;
        }
        
        .modal-buttons .btn {
            min-width: 80px;
        }
    </style>
</head>
<body>
    <div class="sidebar">
        <div class="account">
            <img src="https://cdn.pixabay.com/photo/2015/10/05/22/37/blank-profile-picture-973460_960_720.png" alt="Profile">
            <div class="acc-inf">
                <h3><?php echo htmlspecialchars($adminName); ?></h3>
                <p><?php echo htmlspecialchars($adminRole); ?></p>
            </div>
        </div>
        <div class="sideopt">
            <a href="Admin-Dashboard.php?page=dashboard" <?php echo $page === 'dashboard' ? 'class="active"' : ''; ?>>Dashboard</a>
            <a href="Admin-Dashboard.php?page=students" <?php echo $page === 'students' ? 'class="active"' : ''; ?>>Students</a>
            <a href="Admin-Dashboard.php?page=pendingForms" <?php echo $page === 'pendingForms' ? 'class="active"' : ''; ?>>Pending Forms</a>
            <a href="Admin-Dashboard.php?page=testingReports" <?php echo $page === 'testingReports' ? 'class="active"' : ''; ?>>Testing Reports</a>
            <a href="Admin-Dashboard.php?page=guidanceReports" <?php echo $page === 'guidanceReports' ? 'class="active"' : ''; ?>>Guidance Reports</a>
            <?php if (strtolower($adminRole) === 'admin'): ?>
                <a href="Admin-Dashboard.php?page=userManagement" <?php echo $page === 'userManagement' ? 'class="active"' : ''; ?>>User Management</a>
            <?php endif; ?>
        </div>
        <a href="Admin-Dashboard.php?action=logout" class="logout">Logout</a>
    </div>
    <div class="Topbar">
        <h2>Admin Dashboard</h2>
    </div>
    <div class="contentbg">
        <div class="content">
            <?php if ($page === 'dashboard'): ?>
                <h2>Dashboard</h2>
                <div class="cards">
                    <div class="card">
                        <h3>Total Students</h3>
                        <p><?php echo $studentsCount; ?></p>
                    </div>
                    <div class="card">
                        <h3>Guidance Sessions</h3>
                        <p><?php echo $guidanceCount; ?></p>
                    </div>
                    <div class="card">
                        <h3>Pending Forms</h3>
                        <p><?php echo $pendingCount; ?></p>
                    </div>
                </div>
                <div class="form-submission-control">
                    <h3>Form Submission Control</h3>
                    <form method="POST">
                        <input type="hidden" name="action" value="update_form_status">
                        <select name="form_status">
                            <option value="open" <?php echo $currentFormStatus === 'open' ? 'selected' : ''; ?>>Open</option>
                            <option value="closed" <?php echo $currentFormStatus === 'closed' ? 'selected' : ''; ?>>Closed</option>
                        </select>
                        <button type="submit" class="btn">Update</button>
                    </form>
                </div>
                <div class="section-grid">
                    <div class="panel">
                        <h3>Cases by Year Level</h3>
                        <canvas id="yearLevelChart"></canvas>
                    </div>
                    <div class="panel">
                        <h3>Students by Year</h3>
                        <canvas id="yearChart"></canvas>
                    </div>
                </div>

            <?php elseif ($page === 'students'): ?>
                <h2>Students</h2>
                
                <?php if (isset($_GET['deleted']) && $_GET['deleted'] == 'true'): ?>
                    <div class="success-message">Student deleted successfully!</div>
                <?php endif; ?>
                
                <?php if (isset($_GET['registered']) && $_GET['registered'] == 'true'): ?>
                    <div class="success-message">Student registered successfully!</div>
                <?php endif; ?>
                
                <?php if (isset($_GET['edited']) && $_GET['edited'] == 'true'): ?>
                    <div class="success-message">Student information updated successfully!</div>
                <?php endif; ?>
                
                <div style="margin-bottom: 20px;">
                    <button class="btn btn-register" onclick="openRegisterModal()">Register New Student</button>
                </div>
                
                <div class="sorting-controls">
                    <div>
                        <label for="sort">Sort by: </label>
                        <select id="sort" class="sort-select" onchange="updateSort(this.value)">
                            <option value="newest" <?php echo $sortOrder === 'newest' ? 'selected' : ''; ?>>Newest First</option>
                            <option value="oldest" <?php echo $sortOrder === 'oldest' ? 'selected' : ''; ?>>Oldest First</option>
                        </select>
                    </div>
                    <div class="items-per-page">Showing <?php echo $itemsPerPage; ?> items per page</div>
                </div>
                
                <form class="filter-form" method="GET">
                    <input type="hidden" name="page" value="students">
                    <input type="hidden" name="sort" value="<?php echo $sortOrder; ?>">
                    <input type="hidden" name="p" value="1">
                    <div class="form-group">
                        <label for="search">Search by Name</label>
                        <input type="text" name="search" class="search-input" value="<?php echo htmlspecialchars($search); ?>" placeholder="Enter name...">
                    </div>
                    <div class="form-group">
                        <label for="year">Year Level</label>
                        <select name="year">
                            <option value="">All</option>
                            <?php foreach ($years as $year): ?>
                                <option value="<?php echo htmlspecialchars($year); ?>" <?php echo $year === $yearFilter ? 'selected' : ''; ?>><?php echo htmlspecialchars($year); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="course">Course</label>
                        <select name="course">
                            <option value="">All</option>
                            <?php foreach ($courses as $course): ?>
                                <option value="<?php echo htmlspecialchars($course); ?>" <?php echo $course === $courseFilter ? 'selected' : ''; ?>><?php echo htmlspecialchars($course); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button type="submit" class="btn">Filter</button>
                </form>
                
                <div class="table-wrap">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Name</th>
                                <th>Year</th>
                                <th>Course</th>
                                <th>Email</th>
                                <th>Form Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($students)): ?>
                                <tr><td colspan="7">No students found.</td></tr>
                            <?php else: ?>
                                <?php foreach ($students as $student): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($student['id']); ?></td>
                                        <td><?php echo htmlspecialchars($student['name']); ?></td>
                                        <td><?php echo htmlspecialchars($student['year']); ?></td>
                                        <td><?php echo htmlspecialchars($student['course']); ?></td>
                                        <td><?php echo htmlspecialchars($student['email']); ?></td>
                                        <td><?php echo $student['form_status'] !== null ? ($student['form_status'] ? 'Approved' : 'Pending') : 'Not Submitted'; ?></td>
                                        <td>
                                            <button class="btn" onclick="openStudentModal(<?php echo $student['id']; ?>)">View</button>
                                            <button class="btn edit" onclick="openEditModal(<?php echo $student['id']; ?>)">Edit</button>
                                            <form method="POST" style="display:inline;" onsubmit="return confirmDeleteStudent('<?php echo htmlspecialchars(addslashes($student['name'])); ?>')">
                                                <input type="hidden" name="action" value="delete_student">
                                                <input type="hidden" name="student_id" value="<?php echo $student['id']; ?>">
                                                <button type="submit" class="btn reject">Delete</button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                
                <?php if ($totalPagesStudents > 1): ?>
                <div class="pagination">
                    <?php if ($currentPage > 1): ?>
                        <a href="?page=students&p=1&sort=<?php echo $sortOrder; ?>&search=<?php echo urlencode($search); ?>&year=<?php echo urlencode($yearFilter); ?>&course=<?php echo urlencode($courseFilter); ?>">First</a>
                        <a href="?page=students&p=<?php echo $currentPage - 1; ?>&sort=<?php echo $sortOrder; ?>&search=<?php echo urlencode($search); ?>&year=<?php echo urlencode($yearFilter); ?>&course=<?php echo urlencode($courseFilter); ?>">Prev</a>
                    <?php else: ?>
                        <span class="disabled">First</span>
                        <span class="disabled">Prev</span>
                    <?php endif; ?>
                    
                    <?php
                    $startPage = max(1, $currentPage - 2);
                    $endPage = min($totalPagesStudents, $startPage + 4);
                    if ($endPage - $startPage < 4) {
                        $startPage = max(1, $endPage - 4);
                    }
                    
                    for ($i = $startPage; $i <= $endPage; $i++):
                    ?>
                        <a href="?page=students&p=<?php echo $i; ?>&sort=<?php echo $sortOrder; ?>&search=<?php echo urlencode($search); ?>&year=<?php echo urlencode($yearFilter); ?>&course=<?php echo urlencode($courseFilter); ?>" <?php echo $i == $currentPage ? 'class="active"' : ''; ?>>
                            <?php echo $i; ?>
                        </a>
                    <?php endfor; ?>
                    
                    <?php if ($currentPage < $totalPagesStudents): ?>
                        <a href="?page=students&p=<?php echo $currentPage + 1; ?>&sort=<?php echo $sortOrder; ?>&search=<?php echo urlencode($search); ?>&year=<?php echo urlencode($yearFilter); ?>&course=<?php echo urlencode($courseFilter); ?>">Next</a>
                        <a href="?page=students&p=<?php echo $totalPagesStudents; ?>&sort=<?php echo $sortOrder; ?>&search=<?php echo urlencode($search); ?>&year=<?php echo urlencode($yearFilter); ?>&course=<?php echo urlencode($courseFilter); ?>">Last</a>
                    <?php else: ?>
                        <span class="disabled">Next</span>
                        <span class="disabled">Last</span>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
                
                <div class="items-per-page" style="text-align: center; margin-top: 10px;">
                    Showing <?php echo min($itemsPerPage, count($students)); ?> of <?php echo $totalStudents; ?> students
                </div>
                
                <!-- View Student Modal -->
                <div id="studentModal" class="modal">
                    <div class="modal-content">
                        <span class="close" onclick="closeStudentModal()">&times;</span>
                        <h3>Student Details</h3>
                        <div id="studentDetails"></div>
                    </div>
                </div>
                
                <!-- Edit Student Modal -->
                <div id="editModal" class="modal">
                    <div class="modal-content">
                        <span class="close" onclick="closeEditModal()">&times;</span>
                        <h3>Edit Student Information</h3>
                        <form id="editStudentForm" method="POST">
                            <input type="hidden" name="action" value="edit_student">
                            <input type="hidden" name="student_id" id="editStudentId">
                            <div class="form-group">
                                <label for="edit_first_name">First Name *</label>
                                <input type="text" id="edit_first_name" name="first_name" required>
                            </div>
                            <div class="form-group">
                                <label for="edit_middle_name">Middle Name</label>
                                <input type="text" id="edit_middle_name" name="middle_name">
                            </div>
                            <div class="form-group">
                                <label for="edit_last_name">Last Name *</label>
                                <input type="text" id="edit_last_name" name="last_name" required>
                            </div>
                            <div class="form-group">
                                <label for="edit_year_level">Year Level *</label>
                                <select id="edit_year_level" name="year_level" required>
                                    <option value="">Select Year Level</option>
                                    <option value="1">1st Year</option>
                                    <option value="2">2nd Year</option>
                                    <option value="3">3rd Year</option>
                                    <option value="4">4th Year</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label for="edit_course">Course *</label>
                                <select id="edit_course" name="course" required>
                                    <option value="">Select Course</option>
                                    <optgroup label="School of Teacher Education">
                                        <option value="BSEd-English">BSEd-English</option>
                                    </optgroup>
                                    <optgroup label="School of Computing Science">
                                        <option value="BSIT">BSIT</option>
                                    </optgroup>
                                    <optgroup label="School of Nursing">
                                        <option value="BSN">BSN</option>
                                    </optgroup>
                                    <optgroup label="School of Business and Management">
                                        <option value="BSHM">BSHM</option>
                                        <option value="BSTM">BSTM</option>
                                        <option value="BSEntrep">BSEntrep</option>
                                    </optgroup>
                                </select>
                            </div>
                            <div class="form-group">
                                <label for="edit_email">Email/Username *</label>
                                <input type="email" id="edit_email" name="email" required>
                            </div>
                            <div class="modal-buttons">
                                <button type="button" class="btn reject" onclick="closeEditModal()">Cancel</button>
                                <button type="submit" class="btn approve">Save Changes</button>
                            </div>
                        </form>
                    </div>
                </div>
                
                <!-- Register Student Modal -->
                <div id="registerModal" class="modal">
                    <div class="modal-content">
                        <span class="close" onclick="closeRegisterModal()">&times;</span>
                        <h3>Register New Student</h3>
                        <form method="POST">
                            <input type="hidden" name="action" value="register_student">
                            <div class="form-group">
                                <label for="username">Email/Username *</label>
                                <input type="email" name="username" required>
                            </div>
                            <div class="form-group">
                                <label for="password">Password</label>
                                <input type="password" name="password" placeholder="Default: student123">
                            </div>
                            <div class="form-group">
                                <label for="first_name">First Name *</label>
                                <input type="text" name="first_name" required>
                            </div>
                            <div class="form-group">
                                <label for="middle_name">Middle Name</label>
                                <input type="text" name="middle_name">
                            </div>
                            <div class="form-group">
                                <label for="last_name">Last Name *</label>
                                <input type="text" name="last_name" required>
                            </div>
                            <div class="form-group">
                                <label for="year_level">Year Level *</label>
                                <select name="year_level" required>
                                    <option value="">Select Year Level</option>
                                    <option value="1">1st Year</option>
                                    <option value="2">2nd Year</option>
                                    <option value="3">3rd Year</option>
                                    <option value="4">4th Year</option>
                                </select>
                            </div>
                           <div class="form-group">
                                <label for="course">Course *</label>
                                <select name="course" required>
                                    <option value="">Select Course</option>
                                    <optgroup label="School of Teacher Education">
                                        <option value="BSEd-English">BSEd-English</option>
                                    </optgroup>
                                    <optgroup label="School of Computing Science">
                                        <option value="BSIT">BSIT</option>
                                    </optgroup>
                                    <optgroup label="School of Nursing">
                                        <option value="BSN">BSN</option>
                                    </optgroup>
                                    <optgroup label="School of Business and Management">
                                        <option value="BSHM">BSHM</option>
                                        <option value="BSTM">BSTM</option>
                                        <option value="BSEntrep">BSEntrep</option>
                                    </optgroup>
                                </select>
                            </div>
                            <div class="modal-buttons">
                                <button type="button" class="btn reject" onclick="closeRegisterModal()">Cancel</button>
                                <button type="submit" class="btn btn-register">Register</button>
                            </div>
                        </form>
                    </div>
                </div>
                
                <script>
                    function openStudentModal(studentId) {
                        fetch('Admin-Dashboard.php?page=getStudentDetails&studentId=' + encodeURIComponent(studentId))
                            .then(response => response.json())
                            .then(data => {
                                if (data.error) {
                                    document.getElementById('studentDetails').innerHTML = `<p class="error">${data.error}</p>`;
                                } else {
                                    document.getElementById('studentDetails').innerHTML = `
                                        <img src="${data.ProfilePicture || 'https://cdn.pixabay.com/photo/2015/10/05/22/37/blank-profile-picture-973460_960_720.png'}" alt="Profile Picture" style="width:80px; height:80px; border-radius:50%; border:3px solid #4caf50; margin-bottom:10px; display: block; margin-left: auto; margin-right: auto;">
                                        <p><strong>Name:</strong> ${data.FirstName} ${data.MiddleName ? data.MiddleName + ' ' : ''}${data.LastName}</p>
                                        <p><strong>Year Level:</strong> ${data.YearLevel}</p>
                                        <p><strong>Course:</strong> ${data.Course}</p>
                                        <p><strong>Email:</strong> ${data.email}</p>
                                    `;
                                }
                                document.getElementById('studentModal').style.display = 'flex';
                            })
                            .catch(error => {
                                document.getElementById('studentDetails').innerHTML = `<p class="error">Error loading student details: ${error.message}</p>`;
                                document.getElementById('studentModal').style.display = 'flex';
                            });
                    }
                    
                    function openEditModal(studentId) {
                        fetch('Admin-Dashboard.php?page=getStudentDetails&studentId=' + encodeURIComponent(studentId))
                            .then(response => response.json())
                            .then(data => {
                                if (data.error) {
                                    alert(data.error);
                                } else {
                                    // Fill the form with current student data
                                    document.getElementById('editStudentId').value = data.StudentID;
                                    document.getElementById('edit_first_name').value = data.FirstName || '';
                                    document.getElementById('edit_middle_name').value = data.MiddleName || '';
                                    document.getElementById('edit_last_name').value = data.LastName || '';
                                    document.getElementById('edit_year_level').value = data.YearLevel || '';
                                    document.getElementById('edit_course').value = data.Course || '';
                                    document.getElementById('edit_email').value = data.email || '';
                                    
                                    // Show the edit modal
                                    document.getElementById('editModal').style.display = 'flex';
                                }
                            })
                            .catch(error => {
                                alert('Error loading student details: ' + error.message);
                            });
                    }
                    
                    function closeStudentModal() {
                        document.getElementById('studentModal').style.display = 'none';
                    }
                    
                    function closeEditModal() {
                        document.getElementById('editModal').style.display = 'none';
                    }
                    
                    function openRegisterModal() {
                        document.getElementById('registerModal').style.display = 'flex';
                    }
                    
                    function closeRegisterModal() {
                        document.getElementById('registerModal').style.display = 'none';
                    }
                    
                    function updateSort(sortValue) {
                        const url = new URL(window.location.href);
                        url.searchParams.set('sort', sortValue);
                        url.searchParams.set('p', 1); // Reset to first page when sorting
                        window.location.href = url.toString();
                    }
                    
                    function confirmDeleteStudent(studentName) {
                        return confirm(`Are you sure you want to delete student "${studentName}"?\n\nThis action will:\n• Delete the student's account\n• Remove all associated data\n• Cannot be undone!`);
                    }
                    
                    // Handle edit form submission with validation
                    document.getElementById('editStudentForm').addEventListener('submit', function(e) {
                        const firstName = document.getElementById('edit_first_name').value.trim();
                        const lastName = document.getElementById('edit_last_name').value.trim();
                        const yearLevel = document.getElementById('edit_year_level').value;
                        const course = document.getElementById('edit_course').value;
                        const email = document.getElementById('edit_email').value.trim();
                        
                        if (!firstName || !lastName || !yearLevel || !course || !email) {
                            e.preventDefault();
                            alert('Please fill in all required fields (marked with *).');
                            return false;
                        }
                        
                        if (!validateEmail(email)) {
                            e.preventDefault();
                            alert('Please enter a valid email address.');
                            return false;
                        }
                        
                        return confirm('Are you sure you want to update this student\'s information?');
                    });
                    
                    function validateEmail(email) {
                        const re = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
                        return re.test(email);
                    }
                </script>

            <?php elseif ($page === 'pendingForms'): ?>
                <h2>Pending Forms</h2>
                
                <div class="sorting-controls">
                    <div>
                        <label for="sort">Sort by: </label>
                        <select id="sort" class="sort-select" onchange="updateSort(this.value)">
                            <option value="newest" <?php echo $sortOrder === 'newest' ? 'selected' : ''; ?>>Newest First</option>
                            <option value="oldest" <?php echo $sortOrder === 'oldest' ? 'selected' : ''; ?>>Oldest First</option>
                        </select>
                    </div>
                    <div class="items-per-page">Showing <?php echo $itemsPerPage; ?> items per page</div>
                </div>
                
                <form class="filter-form" method="GET">
                    <input type="hidden" name="page" value="pendingForms">
                    <input type="hidden" name="sort" value="<?php echo $sortOrder; ?>">
                    <input type="hidden" name="p" value="1">
                    <div class="form-group">
                        <label for="form_search">Search by Name or Email</label>
                        <input type="text" name="form_search" class="search-input" value="<?php echo htmlspecialchars($formSearch); ?>" placeholder="Enter name or email...">
                    </div>
                    <div class="form-group">
                        <label for="form_status">Form Status</label>
                        <select name="form_status">
                            <option value="">All Forms</option>
                            <option value="pending" <?php echo $formStatusFilter === 'pending' ? 'selected' : ''; ?>>Pending Only</option>
                            <option value="approved" <?php echo $formStatusFilter === 'approved' ? 'selected' : ''; ?>>Approved Only</option>
                        </select>
                    </div>
                    <button type="submit" class="btn">Filter</button>
                </form>
                
                <div class="table-wrap">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Form ID</th>
                                <th>Student</th>
                                <th>Civil Status</th>
                                <th>Contact</th>
                                <th>Email</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($forms)): ?>
                                <tr><td colspan="7">No forms found.</td></tr>
                            <?php else: ?>
                                <?php foreach ($forms as $form): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($form['FormID']); ?></td>
                                        <td><?php echo htmlspecialchars($form['student']); ?></td>
                                        <td><?php echo htmlspecialchars($form['CivilStatus']); ?></td>
                                        <td><?php echo htmlspecialchars($form['Contactnum']); ?></td>
                                        <td><?php echo htmlspecialchars($form['Email']); ?></td>
                                        <td><?php echo $form['ApproveStat'] ? 'Approved' : 'Pending'; ?></td>
                                        <td>
                                            <?php if (!$form['ApproveStat']): ?>
                                                <form method="POST" style="display:inline;">
                                                    <input type="hidden" name="form_id" value="<?php echo $form['FormID']; ?>">
                                                    <input type="hidden" name="action" value="approve_form">
                                                    <button type="submit" class="btn approve" onclick="return confirm('Are you sure you want to approve this form?');">Approve</button>
                                                </form>
                                                <form method="POST" style="display:inline;">
                                                    <input type="hidden" name="form_id" value="<?php echo $form['FormID']; ?>">
                                                    <input type="hidden" name="action" value="reject_form">
                                                    <button type="submit" class="btn reject" onclick="return confirm('Are you sure you want to reject this form?');">Reject</button>
                                                </form>
                                            <?php else: ?>
                                                <form method="POST" style="display:inline;">
                                                    <input type="hidden" name="form_id" value="<?php echo $form['FormID']; ?>">
                                                    <input type="hidden" name="action" value="undo_form_approval">
                                                    <button type="submit" class="btn undo" onclick="return confirm('Are you sure you want to undo this approval?');">Undo Approval</button>
                                                </form>
                                            <?php endif; ?>
                                            <button class="btn" onclick="openFormModal(<?php echo $form['FormID']; ?>)">View</button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                
                <?php if ($totalPagesForms > 1): ?>
                <div class="pagination">
                    <?php if ($currentPage > 1): ?>
                        <a href="?page=pendingForms&p=1&sort=<?php echo $sortOrder; ?>&form_search=<?php echo urlencode($formSearch); ?>&form_status=<?php echo urlencode($formStatusFilter); ?>">First</a>
                        <a href="?page=pendingForms&p=<?php echo $currentPage - 1; ?>&sort=<?php echo $sortOrder; ?>&form_search=<?php echo urlencode($formSearch); ?>&form_status=<?php echo urlencode($formStatusFilter); ?>">Prev</a>
                    <?php else: ?>
                        <span class="disabled">First</span>
                        <span class="disabled">Prev</span>
                    <?php endif; ?>
                    
                    <?php
                    $startPage = max(1, $currentPage - 2);
                    $endPage = min($totalPagesForms, $startPage + 4);
                    if ($endPage - $startPage < 4) {
                        $startPage = max(1, $endPage - 4);
                    }
                    
                    for ($i = $startPage; $i <= $endPage; $i++):
                    ?>
                        <a href="?page=pendingForms&p=<?php echo $i; ?>&sort=<?php echo $sortOrder; ?>&form_search=<?php echo urlencode($formSearch); ?>&form_status=<?php echo urlencode($formStatusFilter); ?>" <?php echo $i == $currentPage ? 'class="active"' : ''; ?>>
                            <?php echo $i; ?>
                        </a>
                    <?php endfor; ?>
                    
                    <?php if ($currentPage < $totalPagesForms): ?>
                        <a href="?page=pendingForms&p=<?php echo $currentPage + 1; ?>&sort=<?php echo $sortOrder; ?>&form_search=<?php echo urlencode($formSearch); ?>&form_status=<?php echo urlencode($formStatusFilter); ?>">Next</a>
                        <a href="?page=pendingForms&p=<?php echo $totalPagesForms; ?>&sort=<?php echo $sortOrder; ?>&form_search=<?php echo urlencode($formSearch); ?>&form_status=<?php echo urlencode($formStatusFilter); ?>">Last</a>
                    <?php else: ?>
                        <span class="disabled">Next</span>
                        <span class="disabled">Last</span>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
                
                <div class="items-per-page" style="text-align: center; margin-top: 10px;">
                    Showing <?php echo min($itemsPerPage, count($forms)); ?> of <?php echo $totalForms; ?> forms
                    <?php if ($formStatusFilter === ''): ?>
                        <?php 
                            try {
                                $pendingCountQuery = "SELECT COUNT(*) FROM form WHERE ApproveStat = 0";
                                $approvedCountQuery = "SELECT COUNT(*) FROM form WHERE ApproveStat = 1";
                                $pendingCount = $pdo->query($pendingCountQuery)->fetchColumn();
                                $approvedCount = $pdo->query($approvedCountQuery)->fetchColumn();
                                echo "($pendingCount pending, $approvedCount approved)";
                            } catch (PDOException $e) {
                                // Silently fail for counts
                            }
                        ?>
                    <?php endif; ?>
                </div>
                
                <div id="formModal" class="modal">
                    <div class="modal-content">
                        <span class="close" onclick="closeFormModal()">&times;</span>
                        <h3>Form Details</h3>
                        <div id="formDetails"></div>
                    </div>
                </div>
                <script>
                    function openFormModal(formId) {
                        fetch('Admin-Dashboard.php?page=getFormDetails&formId=' + encodeURIComponent(formId))
                            .then(response => response.json())
                            .then(data => {
                                if (data.error) {
                                    document.getElementById('formDetails').innerHTML = `<p class="error">${data.error}</p>`;
                                } else {
                                    document.getElementById('formDetails').innerHTML = `
                                        <img src="${data.profilePicture || 'https://cdn.pixabay.com/photo/2015/10/05/22/37/blank-profile-picture-973460_960_720.png'}" alt="Profile Picture" style="width:80px; height:80px; border-radius:50%; border:3px solid #4caf50; margin-bottom:10px; display: block; margin-left: auto; margin-right: auto;">
                                        <p><strong>Student:</strong> ${data.student}</p>
                                        <p><strong>Civil Status:</strong> ${data.CivilStatus}</p>
                                        <p><strong>Contact:</strong> ${data.Contactnum}</p>
                                        <p><strong>Email:</strong> ${data.Email}</p>
                                        <p><strong>Address:</strong> ${data.Address}</p>
                                        <p><strong>Nationality:</strong> ${data.Nationality}</p>
                                        <p><strong>Religion:</strong> ${data.Religion}</p>
                                        <p><strong>Approved Date:</strong> ${data.Approvedate || 'N/A'}</p>
                                        <h4>Additional Information</h4>
                                        <p><strong>Living Arrangement:</strong> ${data.additional?.LivingArrangement || 'N/A'}</p>
                                        <p><strong>Financial Support:</strong> ${data.additional?.SourceofFinancial || 'N/A'}</p>
                                        <p><strong>Transportation:</strong> ${data.additional?.Transportation || 'N/A'}</p>
                                        <p><strong>Emergency Contact:</strong> ${data.additional?.EmergencyName || 'N/A'}</p>
                                        <p><strong>Emergency Address:</strong> ${data.additional?.EmergencyAddress || 'N/A'}</p>
                                        <p><strong>Emergency Number:</strong> ${data.additional?.EmergencyNumber || 'N/A'}</p>
                                        <h4>Marriage Information</h4>
                                        <p><strong>Spouse Name:</strong> ${data.marriage?.FirstName && data.marriage?.LastName ? data.marriage.FirstName + ' ' + data.marriage.LastName : 'N/A'}</p>
                                        <p><strong>Date of Birth:</strong> ${data.marriage?.DateOfBirth || 'N/A'}</p>
                                        <p><strong>Nationality:</strong> ${data.marriage?.Nationality || 'N/A'}</p>
                                        <p><strong>Number of Children:</strong> ${data.marriage?.NumberOfChildren ?? 'N/A'}</p>
                                        <p><strong>Date of Marriage:</strong> ${data.marriage?.DateOfMarriage || 'N/A'}</p>
                                    `;
                                }
                                document.getElementById('formModal').style.display = 'flex';
                            })
                            .catch(error => {
                                document.getElementById('formDetails').innerHTML = `<p class="error">Error loading form details: ${error.message}</p>`;
                                document.getElementById('formModal').style.display = 'flex';
                            });
                    }
                    function closeFormModal() {
                        document.getElementById('formModal').style.display = 'none';
                    }
                    function updateSort(sortValue) {
                        const url = new URL(window.location.href);
                        url.searchParams.set('sort', sortValue);
                        url.searchParams.set('p', 1); // Reset to first page when sorting
                        window.location.href = url.toString();
                    }
                </script>

            <?php elseif ($page === 'testingReports'): ?>
                <h2>Testing Reports</h2>
                <div class="table-wrap">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Student</th>
                                <th>Year</th>
                                <th>Course</th>
                                <th>Date</th>
                                <th>Test</th>
                                <th>Purpose</th>
                                <th>Result</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($testingReports)): ?>
                                <tr><td colspan="7">No testing reports found.</td></tr>
                            <?php else: ?>
                                <?php foreach ($testingReports as $report): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($report['student']); ?></td>
                                        <td><?php echo htmlspecialchars($report['year']); ?></td>
                                        <td><?php echo htmlspecialchars($report['course']); ?></td>
                                        <td><?php echo htmlspecialchars($report['date']); ?></td>
                                        <td><?php echo htmlspecialchars($report['test']); ?></td>
                                        <td><?php echo htmlspecialchars($report['purpose']); ?></td>
                                        <td><?php echo htmlspecialchars($report['result']); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

            <?php elseif ($page === 'guidanceReports'): ?>
                <h2>Guidance Reports</h2>
                <div class="table-wrap">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Student</th>
                                <th>Year</th>
                                <th>Course</th>
                                <th>Date</th>
                                <th>Counselor</th>
                                <th>Purpose</th>
                                <th>Remarks</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($guidanceReports)): ?>
                                <tr><td colspan="7">No guidance reports found.</td></tr>
                            <?php else: ?>
                                <?php foreach ($guidanceReports as $report): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($report['student']); ?></td>
                                        <td><?php echo htmlspecialchars($report['year']); ?></td>
                                        <td><?php echo htmlspecialchars($report['course']); ?></td>
                                        <td><?php echo htmlspecialchars($report['date']); ?></td>
                                        <td><?php echo htmlspecialchars($report['counselor']); ?></td>
                                        <td><?php echo htmlspecialchars($report['purpose']); ?></td>
                                        <td><?php echo htmlspecialchars($report['remarks']); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

            <?php elseif ($page === 'userManagement'): ?>
                <h2>User Management</h2>
                <div style="margin-bottom: 20px;">
                    <button class="btn btn-register" onclick="openAddUserModal()">Add New User</button>
                </div>
                <div class="table-wrap">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Username</th>
                                <th>Role</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($users)): ?>
                                <tr><td colspan="4">No users found.</td></tr>
                            <?php else: ?>
                                <?php foreach ($users as $user): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($user['id']); ?></td>
                                        <td><?php echo htmlspecialchars($user['name']); ?></td>
                                        <td><?php echo htmlspecialchars($user['role']); ?></td>
                                        <td>
                                            <?php if ($user['id'] != $adminId): ?>
                                                <form method="POST" style="display:inline;">
                                                    <input type="hidden" name="action" value="delete_user">
                                                    <input type="hidden" name="id" value="<?php echo $user['id']; ?>">
                                                    <button type="submit" class="btn reject">Delete</button>
                                                </form>
                                            <?php else: ?>
                                                <span style="color: #4caf50;">Current User</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <div id="addUserModal" class="modal">
                    <div class="modal-content">
                        <span class="close" onclick="closeAddUserModal()">&times;</span>
                        <h3>Add New User</h3>
                        <form method="POST">
                            <input type="hidden" name="action" value="add_user">
                            <div class="form-group">
                                <label for="name">Username</label>
                                <input type="text" name="name" required pattern="[a-zA-Z0-9_]{3,50}" title="Username must be 3-50 alphanumeric characters or underscores">
                            </div>
                            <div class="form-group">
                                <label for="password">Password</label>
                                <input type="password" name="password" placeholder="Default: default123">
                            </div>
                            <div class="form-group">
                                <label for="role">Role</label>
                                <select name="role" required>
                                    <option value="Admin">Admin</option>
                                    <option value="Staff">Staff</option>
                                </select>
                            </div>
                            <div class="modal-buttons">
                                <button type="button" class="btn reject" onclick="closeAddUserModal()">Cancel</button>
                                <button type="submit" class="btn btn-register">Add User</button>
                            </div>
                        </form>
                    </div>
                </div>
                <script>
                    function openAddUserModal() {
                        document.getElementById('addUserModal').style.display = 'flex';
                    }
                    function closeAddUserModal() {
                        document.getElementById('addUserModal').style.display = 'none';
                    }
                </script>

            <?php endif; ?>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script>
        const yearLevelCtx = document.getElementById('yearLevelChart')?.getContext('2d');
        if (yearLevelCtx) {
            new Chart(yearLevelCtx, {
                type: 'bar',
                data: {
                    labels: <?php echo json_encode(array_column($casesByYearLevel, 'YearLevel')); ?>,
                    datasets: [{ label: 'Cases', data: <?php echo json_encode(array_column($casesByYearLevel, 'Count')); ?>, backgroundColor: '#1c9f3f' }]
                },
                options: { scales: { y: { beginAtZero: true } } }
            });
        }

        const yearCtx = document.getElementById('yearChart')?.getContext('2d');
        if (yearCtx) {
            new Chart(yearCtx, {
                type: 'pie',
                data: {
                    labels: <?php echo json_encode(array_column($studentsByYear, 'YearLevel')); ?>,
                    datasets: [{ data: <?php echo json_encode(array_column($studentsByYear, 'Count')); ?>, backgroundColor: ['#1c9f3f', '#147730', '#0a5c1a', '#2ecc71'] }]
                }
            });
        }
    </script>
</body>
</html>