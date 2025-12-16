<?php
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
    die("Database connection failed. Please contact the administrator.");
}

// Fetch admin/staff info
$stmt = $pdo->prepare("SELECT AccountID, UserName, Role FROM account WHERE UserName = ? AND IsActive = 1");
$stmt->execute([$_SESSION['username']]);
$admin = $stmt->fetch(PDO::FETCH_ASSOC);
$adminId = $admin ? $admin['AccountID'] : 0;
$adminName = $admin ? htmlspecialchars($admin['UserName']) : 'Unknown User';
$adminRole = $admin ? htmlspecialchars($admin['Role']) : 'Staff';

// Handle page navigation
$page = isset($_GET['page']) ? filter_var($_GET['page'], FILTER_SANITIZE_STRING) : 'dashboard';

// Initialize variables to prevent undefined errors
$studentsCount = $guidanceCount = $pendingCount = 0;
$casesByYearLevel = $studentsByYear = [];
$students = $forms = $testingReports = $guidanceReports = $users = [];
$courses = $years = [];
$totalStudents = $totalPagesStudents = $totalForms = $totalPagesForms = 0;
$totalTestingReports = $totalPagesTesting = $totalGuidanceReports = $totalPagesGuidance = 0;
$itemsPerPage = 10;
$currentPage = 1;
$offset = 0;
$sortOrder = 'newest';
$orderBy = 'DESC';
$search = $yearFilter = $courseFilter = $formStatusFilter = $formSearch = '';
$testingSearch = $guidanceSearch = '';

// Handle AJAX requests for modal data
if (isset($_GET['ajax']) && $_GET['ajax'] === 'true') {
    header('Content-Type: application/json');
    
    if (isset($_GET['getStudentDetails']) && isset($_GET['studentId'])) {
        try {
            $studentId = filter_var($_GET['studentId'], FILTER_VALIDATE_INT);
            if ($studentId === false || $studentId <= 0) {
                throw new Exception('Invalid student ID.');
            }

            $stmt = $pdo->prepare("SELECT s.StudentID, CONCAT(s.LastName, ', ', s.FirstName, ' ', s.MiddleName) as name, 
                                   s.YearLevel, s.Course, a.UserName as email 
                                   FROM student s 
                                   JOIN account a ON s.AccountID = a.AccountID 
                                   WHERE s.StudentID = ?");
            $stmt->execute([$studentId]);
            $student = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$student) {
                throw new Exception('Student not found.');
            }

            // Get form information if exists
            $stmt = $pdo->prepare("SELECT f.*, ai.ProfilePicture 
                                   FROM form f 
                                   LEFT JOIN additionalinformation ai ON f.AID = ai.AID 
                                   WHERE f.StudentID = ?");
            $stmt->execute([$studentId]);
            $form = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($form) {
                $student['profilePicture'] = $form['ProfilePicture'] && file_exists($form['ProfilePicture']) ? $form['ProfilePicture'] : null;
                
                // Get additional information
                if ($form['AID']) {
                    $stmt = $pdo->prepare("SELECT * FROM additionalinformation WHERE AID = ?");
                    $stmt->execute([$form['AID']]);
                    $student['additional'] = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
                } else {
                    $student['additional'] = [];
                }
                
                // Get marriage information
                if ($form['MarriageID']) {
                    $stmt = $pdo->prepare("SELECT * FROM marriageinformation WHERE MarriageID = ?");
                    $stmt->execute([$form['MarriageID']]);
                    $student['marriage'] = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
                } else {
                    $student['marriage'] = [];
                }
                
                $student['form'] = $form;
            } else {
                $student['form'] = [];
                $student['additional'] = [];
                $student['marriage'] = [];
                $student['profilePicture'] = null;
            }

            echo json_encode($student);
        } catch (Exception $e) {
            echo json_encode(['error' => $e->getMessage()]);
        }
        exit();
    }
    
    if (isset($_GET['getFormDetails']) && isset($_GET['formId'])) {
        try {
            $formId = filter_var($_GET['formId'], FILTER_VALIDATE_INT);
            if ($formId === false || $formId <= 0) {
                throw new Exception('Invalid form ID.');
            }
            
            $stmt = $pdo->prepare("SELECT f.*, s.StudentID, CONCAT(s.LastName, ', ', s.FirstName, ' ', s.MiddleName) as student, 
                                   ai.ProfilePicture 
                                   FROM form f 
                                   JOIN student s ON f.StudentID = s.StudentID 
                                   LEFT JOIN additionalinformation ai ON f.AID = ai.AID 
                                   WHERE f.FormID = ?");
            $stmt->execute([$formId]);
            $form = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$form) {
                throw new Exception('Form not found.');
            }
            
            $form['profilePicture'] = $form['ProfilePicture'] && file_exists($form['ProfilePicture']) ? $form['ProfilePicture'] : null;
            
            // Get additional information
            if ($form['AID']) {
                $stmt = $pdo->prepare("SELECT * FROM additionalinformation WHERE AID = ?");
                $stmt->execute([$form['AID']]);
                $form['additional'] = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
            } else {
                $form['additional'] = [];
            }
            
            // Get marriage information
            if ($form['MarriageID']) {
                $stmt = $pdo->prepare("SELECT * FROM marriageinformation WHERE MarriageID = ?");
                $stmt->execute([$form['MarriageID']]);
                $form['marriage'] = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
            } else {
                $form['marriage'] = [];
            }
            
            echo json_encode($form);
        } catch (Exception $e) {
            echo json_encode(['error' => $e->getMessage()]);
        }
        exit();
    }
    
    if (isset($_GET['getTestingDetails']) && isset($_GET['trid'])) {
        try {
            $trid = filter_var($_GET['trid'], FILTER_VALIDATE_INT);
            if ($trid === false || $trid <= 0) {
                throw new Exception('Invalid testing record ID.');
            }
            $stmt = $pdo->prepare("SELECT * FROM testingrecord WHERE TRID = ?");
            $stmt->execute([$trid]);
            $record = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$record) {
                throw new Exception('Testing record not found.');
            }
            echo json_encode($record);
        } catch (Exception $e) {
            echo json_encode(['error' => $e->getMessage()]);
        }
        exit();
    }
    
    if (isset($_GET['getGuidanceDetails']) && isset($_GET['grid'])) {
        try {
            $grid = filter_var($_GET['grid'], FILTER_VALIDATE_INT);
            if ($grid === false || $grid <= 0) {
                throw new Exception('Invalid guidance record ID.');
            }
            $stmt = $pdo->prepare("SELECT * FROM guidancerecord WHERE GRID = ?");
            $stmt->execute([$grid]);
            $record = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$record) {
                throw new Exception('Guidance record not found.');
            }
            echo json_encode($record);
        } catch (Exception $e) {
            echo json_encode(['error' => $e->getMessage()]);
        }
        exit();
    }
    
    // If no valid AJAX request, return error
    echo json_encode(['error' => 'Invalid AJAX request']);
    exit();
}

// Only run the main page logic if not an AJAX request
try {
    // Fetch dashboard counts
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
    $casesByYearLevel = $pdo->query("SELECT 
        s.YearLevel, 
        COUNT(*) as Count 
        FROM guidancerecord g 
        JOIN student s ON g.StudentID = s.StudentID 
        GROUP BY s.YearLevel")->fetchAll(PDO::FETCH_ASSOC);
    if (!$casesByYearLevel) {
        $casesByYearLevel = array_map(fn($level) => ['YearLevel' => $level, 'Count' => 0], ['1', '2', '3', '4']);
    }
} catch (PDOException $e) {
    $casesByYearLevel = array_map(fn($level) => ['YearLevel' => $level, 'Count' => 0], ['1', '2', '3', '4']);
    error_log("Cases by year level query failed: " . $e->getMessage());
}

// Fetch students by year
try {
    $studentsByYear = $pdo->query("SELECT YearLevel, COUNT(*) as Count FROM student GROUP BY YearLevel")->fetchAll(PDO::FETCH_ASSOC);
    if (!$studentsByYear) {
        $studentsByYear = array_map(fn($level) => ['YearLevel' => $level, 'Count' => 0], ['1', '2', '3', '4']);
    }
} catch (PDOException $e) {
    $studentsByYear = array_map(fn($level) => ['YearLevel' => $level, 'Count' => 0], ['1', '2', '3', '4']);
    error_log("Students by year query failed: " . $e->getMessage());
}

// Pagination settings
$itemsPerPage = 10;
$currentPage = isset($_GET['p']) && is_numeric($_GET['p']) ? max(1, intval($_GET['p'])) : 1;
$offset = ($currentPage - 1) * $itemsPerPage;

// Sorting settings
$sortOrder = isset($_GET['sort']) && in_array($_GET['sort'], ['newest', 'oldest']) ? $_GET['sort'] : 'newest';
$orderBy = $sortOrder === 'newest' ? 'DESC' : 'ASC';

// Handle student search and filters
$search = ($page === 'students' || $page === 'forms') && isset($_GET['search']) ? filter_var($_GET['search'], FILTER_SANITIZE_STRING) : '';
$yearFilter = ($page === 'students' || $page === 'forms') && isset($_GET['year']) ? filter_var($_GET['year'], FILTER_SANITIZE_STRING) : '';
$courseFilter = ($page === 'students' || $page === 'forms') && isset($_GET['course']) ? filter_var($_GET['course'], FILTER_SANITIZE_STRING) : '';

// Student query with pagination and sorting - Always fetch students for dropdowns
if ($page === 'students' || $page === 'forms' || $page === 'dashboard' || $page === 'testingReports' || $page === 'guidanceReports') {
    $studentQuery = "SELECT s.StudentID as id, CONCAT(s.LastName, ', ', s.FirstName, ' ', s.MiddleName) as name, 
                     s.YearLevel as year, s.Course as course, a.UserName as email, 
                     f.ApproveStat as form_status, f.FormID as form_id
                     FROM student s 
                     JOIN account a ON s.AccountID = a.AccountID 
                     LEFT JOIN form f ON s.StudentID = f.StudentID WHERE 1=1";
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

    // Group by student to avoid duplicates
    $studentQuery .= " GROUP BY s.StudentID";

    // Add sorting for student list
    $studentQuery .= " ORDER BY s.StudentID $orderBy";

    // Count total distinct students
    try {
        $stmt = $pdo->prepare($studentCountQuery);
        $stmt->execute($studentParams);
        $totalStudents = $stmt->fetchColumn();
        $totalPagesStudents = ceil($totalStudents / $itemsPerPage);
    } catch (PDOException $e) {
        error_log("Student count query failed: " . $e->getMessage());
        $totalStudents = 0;
        $totalPagesStudents = 1;
    }

    // Add pagination to student query
    $studentQuery .= " LIMIT $itemsPerPage OFFSET $offset";

    try {
        $stmt = $pdo->prepare($studentQuery);
        $stmt->execute($studentParams);
        $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("Student query failed: " . $e->getMessage());
        $students = [];
    }
}

// Fetch courses and years
try {
    $courses = $pdo->query("SELECT DISTINCT s.Course 
                            FROM student s 
                            WHERE s.Course != '' ORDER BY s.Course")->fetchAll(PDO::FETCH_COLUMN);
    if (!$courses) $courses = [];
} catch (PDOException $e) {
    $courses = [];
    error_log("Courses query failed: " . $e->getMessage());
}

try {
    $years = $pdo->query("SELECT DISTINCT s.YearLevel 
                          FROM student s 
                          WHERE s.YearLevel != '' ORDER BY s.YearLevel")->fetchAll(PDO::FETCH_COLUMN);
    if (!$years) $years = [];
} catch (PDOException $e) {
    $years = [];
    error_log("Years query failed: " . $e->getMessage());
}

// Fetch all students for dropdown (used in testing/guidance modals)
$allStudents = [];
try {
    $stmt = $pdo->prepare("SELECT s.StudentID as id, 
        CONCAT(s.LastName, ', ', s.FirstName, ' ', s.MiddleName) as name
        FROM student s 
        ORDER BY s.LastName, s.FirstName");
    $stmt->execute();
    $allStudents = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log("Student dropdown query failed: " . $e->getMessage());
    $allStudents = [];
}

// Form filtering for forms section
$formStatusFilter = isset($_GET['form_status']) ? $_GET['form_status'] : '';
$formSearch = isset($_GET['form_search']) ? $_GET['form_search'] : '';

// Fetch all forms (pending and approved) with filters
if ($page === 'pendingForms' || $page === 'forms' || $page === 'dashboard') {
    $formQuery = "SELECT f.FormID, s.StudentID, CONCAT(s.LastName, ', ', s.FirstName, ' ', s.MiddleName) as student, 
                  f.Approvedate, f.ApproveStat, f.CivilStatus, f.Contactnum, f.Email, f.Address, 
                  f.Nationality, f.Religion 
                  FROM form f JOIN student s ON f.StudentID = s.StudentID WHERE 1=1";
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
    $formQuery .= " ORDER BY f.FormID $orderBy";

    // Count total forms
    try {
        $stmt = $pdo->prepare($formCountQuery);
        $stmt->execute($formParams);
        $totalForms = $stmt->fetchColumn();
        $totalPagesForms = ceil($totalForms / $itemsPerPage);
    } catch (PDOException $e) {
        error_log("Form count query failed: " . $e->getMessage());
        $totalForms = 0;
        $totalPagesForms = 1;
    }

    // Add pagination to form query
    $formQuery .= " LIMIT $itemsPerPage OFFSET $offset";

    try {
        $stmt = $pdo->prepare($formQuery);
        $stmt->execute($formParams);
        $forms = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("Form query failed: " . $e->getMessage());
        $forms = [];
    }
}

// Testing Reports with pagination and filtering
if ($page === 'testingReports' || $page === 'dashboard') {
    $testingSearch = $page === 'testingReports' && isset($_GET['testing_search']) ? filter_var($_GET['testing_search'], FILTER_SANITIZE_STRING) : '';
    $testingQuery = "SELECT s.StudentID, CONCAT(s.LastName, ', ', s.FirstName, ' ', s.MiddleName) as student, 
                     s.YearLevel as year, s.Course as course, t.DateTaken as date, t.TestName as test, 
                     t.Purpose as purpose, t.Result as result, t.TRID as id
                     FROM testingrecord t JOIN student s ON t.StudentID = s.StudentID WHERE 1=1";
    $testingCountQuery = "SELECT COUNT(*) FROM testingrecord t JOIN student s ON t.StudentID = s.StudentID WHERE 1=1";
    $testingParams = [];

    if ($testingSearch) {
        $testingQuery .= " AND (s.LastName LIKE ? OR s.FirstName LIKE ? OR s.MiddleName LIKE ? OR t.TestName LIKE ? OR t.Purpose LIKE ? OR t.Result LIKE ?)";
        $testingCountQuery .= " AND (s.LastName LIKE ? OR s.FirstName LIKE ? OR s.MiddleName LIKE ? OR t.TestName LIKE ? OR t.Purpose LIKE ? OR t.Result LIKE ?)";
        $testingParams = array_fill(0, 6, "%$testingSearch%");
    }

    // Add sorting for testing reports
    $testingQuery .= " ORDER BY t.DateTaken $orderBy";

    // Count total testing reports
    try {
        $stmt = $pdo->prepare($testingCountQuery);
        $stmt->execute($testingParams);
        $totalTestingReports = $stmt->fetchColumn();
        $totalPagesTesting = ceil($totalTestingReports / $itemsPerPage);
    } catch (PDOException $e) {
        error_log("Testing count query failed: " . $e->getMessage());
        $totalTestingReports = 0;
        $totalPagesTesting = 1;
    }

    // Add pagination to testing query
    $testingQuery .= " LIMIT $itemsPerPage OFFSET $offset";

    try {
        $stmt = $pdo->prepare($testingQuery);
        $stmt->execute($testingParams);
        $testingReports = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("Testing query failed: " . $e->getMessage());
        $testingReports = [];
    }
}

// Guidance Reports with pagination and filtering
if ($page === 'guidanceReports' || $page === 'dashboard') {
    $guidanceSearch = $page === 'guidanceReports' && isset($_GET['guidance_search']) ? filter_var($_GET['guidance_search'], FILTER_SANITIZE_STRING) : '';
    $guidanceQuery = "SELECT s.StudentID, CONCAT(s.LastName, ', ', s.FirstName, ' ', s.MiddleName) as student, 
                      s.YearLevel as year, s.Course as course, g.Date as date, a.UserName as counselor, 
                      g.Purpose as purpose, g.Remarks as remarks, g.GRID as id
                      FROM guidancerecord g 
                      JOIN student s ON g.StudentID = s.StudentID 
                      JOIN account a ON g.AccountID = a.AccountID WHERE 1=1";
    $guidanceCountQuery = "SELECT COUNT(*) FROM guidancerecord g 
                           JOIN student s ON g.StudentID = s.StudentID 
                           JOIN account a ON g.AccountID = a.AccountID WHERE 1=1";
    $guidanceParams = [];

    if ($guidanceSearch) {
        $guidanceQuery .= " AND (s.LastName LIKE ? OR s.FirstName LIKE ? OR s.MiddleName LIKE ? OR g.Purpose LIKE ? OR g.Remarks LIKE ?)";
        $guidanceCountQuery .= " AND (s.LastName LIKE ? OR s.FirstName LIKE ? OR s.MiddleName LIKE ? OR g.Purpose LIKE ? OR g.Remarks LIKE ?)";
        $guidanceParams = array_fill(0, 5, "%$guidanceSearch%");
    }

    // Add sorting for guidance reports
    $guidanceQuery .= " ORDER BY g.Date $orderBy";

    // Count total guidance reports
    try {
        $stmt = $pdo->prepare($guidanceCountQuery);
        $stmt->execute($guidanceParams);
        $totalGuidanceReports = $stmt->fetchColumn();
        $totalPagesGuidance = ceil($totalGuidanceReports / $itemsPerPage);
    } catch (PDOException $e) {
        error_log("Guidance count query failed: " . $e->getMessage());
        $totalGuidanceReports = 0;
        $totalPagesGuidance = 1;
    }

    // Add pagination to guidance query
    $guidanceQuery .= " LIMIT $itemsPerPage OFFSET $offset";

    try {
        $stmt = $pdo->prepare($guidanceQuery);
        $stmt->execute($guidanceParams);
        $guidanceReports = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("Guidance query failed: " . $e->getMessage());
        $guidanceReports = [];
    }
}

// Fetch users for User Management (admin only)
if ($page === 'userManagement' || $page === 'dashboard') {
    if (strtolower($adminRole) === 'admin') {
        try {
            $userQuery = "SELECT AccountID as id, UserName as name, Role as role 
                          FROM account WHERE Role IN ('Admin', 'Staff') AND IsActive = 1";
            $stmt = $pdo->prepare($userQuery);
            $stmt->execute();
            $users = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Users query failed: " . $e->getMessage());
            $users = [];
        }
    }
}

require_once 'vendor/autoload.php';
use NotificationAPI\NotificationAPI;

// Handle all form actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $error_message = '';
    
    // Form approval actions
    if (in_array($_POST['action'], ['approve_form', 'reject_form', 'undo_form_approval'])) {
        $formId = filter_var($_POST['form_id'] ?? 0, FILTER_VALIDATE_INT);
        if ($formId === false || $formId <= 0) {
            $error_message = "Invalid form ID.";
        } else {
            try {
                $pdo->beginTransaction();
                if ($_POST['action'] === 'approve_form') {
                    $stmt = $pdo->prepare("UPDATE form SET ApproveStat = 1, Approvedate = ? WHERE FormID = ?");
                    $stmt->execute([date('Y-m-d'), $formId]);
                    error_log("Approved form: formId=$formId");

                    $stmt = $pdo->prepare("SELECT Email, Contactnum FROM form WHERE FormID = ?");
                    $stmt->execute([$formId]);
                    $formDetails = $stmt->fetch(PDO::FETCH_ASSOC);
                    if ($formDetails) {
                        $email = $formDetails['Email'];
                        $contact = $formDetails['Contactnum'];
                        $phone = '+63' . substr($contact, 1);

                        $notificationapi = new NotificationAPI(
                            "8tzrict1toxad6v7ghfpe52l4i",
                            "wr1wd99a4fp4oyhahsyfaq5yea7hb0cnyu66gp9wn6ca5maegfutbszw64"
                        );

                        $notificationapi->send([
                            'type' => 'approval',
                            'to' => ['id' => $email, 'email' => $email, 'number' => $phone],
                            'templateId' => 'template_one'
                        ]);
                    }
                } elseif ($_POST['action'] === 'reject_form') {
                    $stmt = $pdo->prepare("SELECT StudentID, Email, Contactnum FROM form WHERE FormID = ?");
                    $stmt->execute([$formId]);
                    $formDetails = $stmt->fetch(PDO::FETCH_ASSOC);
                    if ($formDetails) {
                        $email = $formDetails['Email'];
                        $contact = $formDetails['Contactnum'];
                        $phone = '+63' . substr($contact, 1);

                        $stmt = $pdo->prepare("DELETE FROM form WHERE FormID = ?");
                        $stmt->execute([$formId]);
                        $_SESSION['form_rejected_' . $formDetails['StudentID']] = true;
                        error_log("Rejected form: formId=$formId");

                        $notificationapi = new NotificationAPI(
                            "8tzrict1toxad6v7ghfpe52l4i",
                            "wr1wd99a4fp4oyhahsyfaq5yea7hb0cnyu66gp9wn6ca5maegfutbszw64"
                        );

                        $notificationapi->send([
                            'type' => 'approval',
                            'to' => ['id' => $email, 'email' => $email, 'number' => $phone],
                            'templateId' => 'template_two'
                        ]);
                    } else {
                        $error_message = "Form not found.";
                    }
                } elseif ($_POST['action'] === 'undo_form_approval') {
                    $stmt = $pdo->prepare("UPDATE form SET ApproveStat = 0, Approvedate = NULL WHERE FormID = ?");
                    $stmt->execute([$formId]);
                    error_log("Undid form approval: formId=$formId");
                }
                $pdo->commit();
                header("Location: Staff.php?page=pendingForms");
                exit();
            } catch (Exception $e) {
                $pdo->rollBack();
                $error_message = "Database error: " . $e->getMessage();
            }
        }
    }
    
    // User Management actions (admin only)
    if (strtolower($adminRole) === 'admin') {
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
                    header("Location: Staff.php?page=userManagement");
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
                header("Location: Staff.php?page=userManagement");
                exit();
            }
        }
    }
    
    // Testing records actions
    if ($_POST['action'] === 'add_testing' || $_POST['action'] === 'edit_testing') {
        $studentId = filter_var($_POST['studentId'] ?? 0, FILTER_VALIDATE_INT);
        $test = filter_var($_POST['test'] ?? '', FILTER_SANITIZE_STRING);
        $purpose = filter_var($_POST['purpose'] ?? '', FILTER_SANITIZE_STRING);
        $result = filter_var($_POST['result'] ?? '', FILTER_SANITIZE_STRING);
        $date = filter_var($_POST['date'] ?? '', FILTER_SANITIZE_STRING);
        
        if ($studentId <= 0 || empty($test) || empty($purpose) || empty($result) || empty($date)) {
            $error_message = "All fields are required for testing records.";
        } else {
            // Check if studentId exists in student table
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM student WHERE StudentID = ?");
            $stmt->execute([$studentId]);
            if ($stmt->fetchColumn() == 0) {
                $error_message = "Invalid Student ID: Student does not exist.";
            } else {
                try {
                    $pdo->beginTransaction();
                    if ($_POST['action'] === 'add_testing') {
                        $stmt = $pdo->prepare("INSERT INTO testingrecord (StudentID, TestName, Purpose, Result, DateTaken) VALUES (?, ?, ?, ?, ?)");
                        $stmt->execute([$studentId, $test, $purpose, $result, $date]);
                        error_log("Inserted testing record: studentId=$studentId");
                    } else {
                        $trid = filter_var($_POST['trid'] ?? 0, FILTER_VALIDATE_INT);
                        if ($trid <= 0) {
                            $error_message = "Invalid testing record ID.";
                        } else {
                            $stmt = $pdo->prepare("UPDATE testingrecord SET StudentID = ?, TestName = ?, Purpose = ?, Result = ?, DateTaken = ? WHERE TRID = ?");
                            $stmt->execute([$studentId, $test, $purpose, $result, $date, $trid]);
                            error_log("Updated testing record: trid=$trid");
                        }
                    }
                    $pdo->commit();
                    header("Location: Staff.php?page=testingReports");
                    exit();
                } catch (PDOException $e) {
                    $pdo->rollBack();
                    $error_message = "Database error: " . $e->getMessage();
                }
            }
        }
    } 
    
    // Guidance records actions
    elseif ($_POST['action'] === 'add_guidance' || $_POST['action'] === 'edit_guidance') {
        $studentId = filter_var($_POST['studentId'] ?? 0, FILTER_VALIDATE_INT);
        $purpose = filter_var($_POST['purpose'] ?? '', FILTER_SANITIZE_STRING);
        $remarks = filter_var($_POST['remarks'] ?? '', FILTER_SANITIZE_STRING);
        $date = filter_var($_POST['date'] ?? '', FILTER_SANITIZE_STRING);
        
        if ($studentId <= 0 || empty($purpose) || empty($remarks) || empty($date)) {
            $error_message = "All fields are required for guidance records.";
        } else {
            // Check if studentId exists
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM student WHERE StudentID = ?");
            $stmt->execute([$studentId]);
            if ($stmt->fetchColumn() == 0) {
                $error_message = "Invalid Student ID: Student does not exist.";
            } else {
                try {
                    $pdo->beginTransaction();
                    if ($_POST['action'] === 'add_guidance') {
                        $stmt = $pdo->prepare("INSERT INTO guidancerecord (StudentID, AccountID, Purpose, Remarks, Date) VALUES (?, ?, ?, ?, ?)");
                        $stmt->execute([$studentId, $adminId, $purpose, $remarks, $date]);
                        error_log("Inserted guidance record: studentId=$studentId");
                    } else {
                        $grid = filter_var($_POST['grid'] ?? 0, FILTER_VALIDATE_INT);
                        if ($grid <= 0) {
                            $error_message = "Invalid guidance record ID.";
                        } else {
                            $stmt = $pdo->prepare("UPDATE guidancerecord SET StudentID = ?, Purpose = ?, Remarks = ?, Date = ? WHERE GRID = ?");
                            $stmt->execute([$studentId, $purpose, $remarks, $date, $grid]);
                            error_log("Updated guidance record: grid=$grid");
                        }
                    }
                    $pdo->commit();
                    header("Location: Staff.php?page=guidanceReports");
                    exit();
                } catch (PDOException $e) {
                    $pdo->rollBack();
                    $error_message = "Database error: " . $e->getMessage();
                }
            }
        }
    } 
    
    // Delete testing record
    elseif ($_POST['action'] === 'delete_testing') {
        $trid = filter_var($_POST['trid'] ?? 0, FILTER_VALIDATE_INT);
        if ($trid <= 0) {
            $error_message = "Invalid testing record ID.";
        } else {
            try {
                $stmt = $pdo->prepare("DELETE FROM testingrecord WHERE TRID = ?");
                $stmt->execute([$trid]);
                error_log("Deleted testing record: trid=$trid");
                header("Location: Staff.php?page=testingReports");
                exit();
            } catch (PDOException $e) {
                $error_message = "Database error: " . $e->getMessage();
            }
        }
    } 
    
    // Delete guidance record
    elseif ($_POST['action'] === 'delete_guidance') {
        $grid = filter_var($_POST['grid'] ?? 0, FILTER_VALIDATE_INT);
        if ($grid <= 0) {
            $error_message = "Invalid guidance record ID.";
        } else {
            try {
                $stmt = $pdo->prepare("DELETE FROM guidancerecord WHERE GRID = ?");
                $stmt->execute([$grid]);
                error_log("Deleted guidance record: grid=$grid");
                header("Location: Staff.php?page=guidanceReports");
                exit();
            } catch (PDOException $e) {
                $error_message = "Database error: " . $e->getMessage();
            }
        }
    }
    
    if ($error_message) {
        echo "<script>alert('$error_message');</script>";
    }
}

// The HTML starts here...
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Staff Dashboard</title>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&display=swap">
    <link rel="stylesheet" href="dash.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        /* All CSS styles remain the same as before */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0,0,0,0.4);
            justify-content: center;
            align-items: center;
            z-index: 1000;
        }
        .modal-content {
            background-color: #fff;
            padding: 20px;
            border: 1px solid #888;
            border-radius: 5px;
            width: 80%;
            max-width: 500px;
            margin: auto;
            box-shadow: 0 4px 8px rgba(0,0,0,0.2);
            position: relative;
            max-height: 80vh;
            overflow-y: auto;
        }
        .close {
            position: absolute;
            right: 20px;
            top: 10px;
            color: #aaa;
            font-size: 28px;
            font-weight: bold;
            cursor: pointer;
        }
        .close:hover,
        .close:focus {
            color: #000;
            text-decoration: none;
            cursor: pointer;
        }
        
        /* Additional styles from Admin Dashboard */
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
            background-color: #1c9f3f;
            color: white;
            border-color: #1c9f3f;
        }
        
        .pagination .disabled {
            color: #ccc;
            pointer-events: none;
        }
        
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
        
        .success-message {
            background-color: #d4edda;
            color: #155724;
            padding: 10px;
            border-radius: 5px;
            margin-bottom: 20px;
            border: 1px solid #c3e6cb;
        }
        
        .info-message {
            background-color: #d1ecf1;
            color: #0c5460;
            padding: 10px;
            border-radius: 5px;
            margin-bottom: 20px;
            border: 1px solid #bee5eb;
        }
        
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
        
        .btn.edit {
            background: #ffc107;
            color: #212529;
        }
        
        .btn.edit:hover {
            background: #e0a800;
        }
        
        .modal-buttons {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            margin-top: 20px;
        }
        
        .modal-buttons .btn {
            min-width: 80px;
        }
        
        .btn.approve {
            background: #28a745;
            color: white;
        }
        
        .btn.approve:hover {
            background: #218838;
        }
        
        .btn.reject {
            background: #dc3545;
            color: white;
        }
        
        .btn.reject:hover {
            background: #c82333;
        }
        
        .btn.undo {
            background: #6c757d;
            color: white;
        }
        
        .btn.undo:hover {
            background: #5a6268;
        }
        
        .btn-register {
            background: #17a2b8;
            color: white;
        }
        
        .btn-register:hover {
            background: #138496;
        }
    </style>
</head>
<body>
    <div class="sidebar">
        <div class="account">
            <img src="https://cdn.pixabay.com/photo/2015/10/05/22/37/blank-profile-picture-973460_960_720.png" alt="Profile">
            <div class="acc-inf">
                <h3><?php echo $adminName; ?></h3>
                <p><?php echo $adminRole; ?></p>
            </div>
        </div>
        <div class="sideopt">
            <a href="?page=dashboard" <?php echo $page === 'dashboard' ? 'class="active"' : ''; ?>>Dashboard</a>
            <a href="?page=students" <?php echo $page === 'students' ? 'class="active"' : ''; ?>>Students</a>
            <a href="?page=pendingForms" <?php echo $page === 'pendingForms' ? 'class="active"' : ''; ?>>Forms</a>
            <a href="?page=testingReports" <?php echo $page === 'testingReports' ? 'class="active"' : ''; ?>>Testing Reports</a>
            <a href="?page=guidanceReports" <?php echo $page === 'guidanceReports' ? 'class="active"' : ''; ?>>Guidance Reports</a>
            <?php if (strtolower($adminRole) === 'admin'): ?>
                <a href="?page=userManagement" <?php echo $page === 'userManagement' ? 'class="active"' : ''; ?>>User Management</a>
            <?php endif; ?>
        </div>
        <a href="?action=logout" class="logout">Logout</a>
    </div>

    <div class="Topbar">
        <h2>Guidance Office Staff Dashboard</h2>
    </div>

    <div class="contentbg">
        <div class="content">
            <?php if ($page === 'dashboard'): ?>
                <h2>Dashboard Overview</h2>
                <div class="cards">
                    <div class="card">
                        <h3>Students with Forms</h3>
                        <p><?php echo $studentsCount; ?></p>
                    </div>
                    <div class="card">
                        <h3>Guidance Records</h3>
                        <p><?php echo $guidanceCount; ?></p>
                    </div>
                    <div class="card">
                        <h3>Pending Forms</h3>
                        <p><?php echo $pendingCount; ?></p>
                    </div>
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
                <script>
                    const yearLevelCtx = document.getElementById('yearLevelChart').getContext('2d');
                    new Chart(yearLevelCtx, {
                        type: 'bar',
                        data: {
                            labels: <?php echo json_encode(array_column($casesByYearLevel, 'YearLevel')); ?>,
                            datasets: [{ label: 'Cases', data: <?php echo json_encode(array_column($casesByYearLevel, 'Count')); ?>, backgroundColor: '#1c9f3f' }]
                        },
                        options: { scales: { y: { beginAtZero: true } } }
                    });

                    const yearCtx = document.getElementById('yearChart').getContext('2d');
                    new Chart(yearCtx, {
                        type: 'pie',
                        data: {
                            labels: <?php echo json_encode(array_column($studentsByYear, 'YearLevel')); ?>,
                            datasets: [{ data: <?php echo json_encode(array_column($studentsByYear, 'Count')); ?>, backgroundColor: ['#1c9f3f', '#147730', '#0a5c1a', '#2ecc71'] }]
                        }
                    });
                </script>

            <?php elseif ($page === 'students'): ?>
                <h2>Students</h2>
                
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
                                        <td><?php echo $student['form_status'] !== null ? ($student['form_status'] ? 'Approved' : 'Pending') : 'No Form'; ?></td>
                                        <td>
                                            <button class="btn" onclick="openStudentModal(<?php echo $student['id']; ?>)">View</button>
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
                
                <!-- Student Modal -->
                <div id="studentModal" class="modal">
                    <div class="modal-content">
                        <span class="close" onclick="closeModal('studentModal')">&times;</span>
                        <h3>Student Details</h3>
                        <div id="studentDetails"></div>
                    </div>
                </div>

            <?php elseif ($page === 'pendingForms'): ?>
                <h2>Forms</h2>
                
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
                
                <!-- Form Modal -->
                <div id="formModal" class="modal">
                    <div class="modal-content">
                        <span class="close" onclick="closeModal('formModal')">&times;</span>
                        <h3>Form Details</h3>
                        <div id="formDetails"></div>
                    </div>
                </div>

            <?php elseif ($page === 'testingReports'): ?>
                <h2>Testing Reports</h2>
                
                <button class="btn" onclick="openReportModal('add_testing')">Add Testing Record</button>
                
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
                    <input type="hidden" name="page" value="testingReports">
                    <input type="hidden" name="sort" value="<?php echo $sortOrder; ?>">
                    <input type="hidden" name="p" value="1">
                    <div class="form-group">
                        <label for="testing_search">Search</label>
                        <input type="text" name="testing_search" class="search-input" value="<?php echo htmlspecialchars($testingSearch); ?>" placeholder="Search testing reports...">
                    </div>
                    <button type="submit" class="btn">Search</button>
                </form>
                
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
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($testingReports)): ?>
                                <tr><td colspan="8">No testing reports found.</td></tr>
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
                                        <td>
                                            <button class="btn edit" onclick="openReportModal('edit_testing', <?php echo $report['id']; ?>)">Edit</button>
                                            <form method="POST" style="display:inline;" onsubmit="return confirm('Are you sure you want to delete this testing record?');">
                                                <input type="hidden" name="action" value="delete_testing">
                                                <input type="hidden" name="trid" value="<?php echo $report['id']; ?>">
                                                <button type="submit" class="btn reject">Delete</button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                
                <?php if ($totalPagesTesting > 1): ?>
                <div class="pagination">
                    <?php if ($currentPage > 1): ?>
                        <a href="?page=testingReports&p=1&sort=<?php echo $sortOrder; ?>&testing_search=<?php echo urlencode($testingSearch); ?>">First</a>
                        <a href="?page=testingReports&p=<?php echo $currentPage - 1; ?>&sort=<?php echo $sortOrder; ?>&testing_search=<?php echo urlencode($testingSearch); ?>">Prev</a>
                    <?php else: ?>
                        <span class="disabled">First</span>
                        <span class="disabled">Prev</span>
                    <?php endif; ?>
                    
                    <?php
                    $startPage = max(1, $currentPage - 2);
                    $endPage = min($totalPagesTesting, $startPage + 4);
                    if ($endPage - $startPage < 4) {
                        $startPage = max(1, $endPage - 4);
                    }
                    
                    for ($i = $startPage; $i <= $endPage; $i++):
                    ?>
                        <a href="?page=testingReports&p=<?php echo $i; ?>&sort=<?php echo $sortOrder; ?>&testing_search=<?php echo urlencode($testingSearch); ?>" <?php echo $i == $currentPage ? 'class="active"' : ''; ?>>
                            <?php echo $i; ?>
                        </a>
                    <?php endfor; ?>
                    
                    <?php if ($currentPage < $totalPagesTesting): ?>
                        <a href="?page=testingReports&p=<?php echo $currentPage + 1; ?>&sort=<?php echo $sortOrder; ?>&testing_search=<?php echo urlencode($testingSearch); ?>">Next</a>
                        <a href="?page=testingReports&p=<?php echo $totalPagesTesting; ?>&sort=<?php echo $sortOrder; ?>&testing_search=<?php echo urlencode($testingSearch); ?>">Last</a>
                    <?php else: ?>
                        <span class="disabled">Next</span>
                        <span class="disabled">Last</span>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
                
                <div class="items-per-page" style="text-align: center; margin-top: 10px;">
                    Showing <?php echo min($itemsPerPage, count($testingReports)); ?> of <?php echo $totalTestingReports; ?> testing reports
                </div>

            <?php elseif ($page === 'guidanceReports'): ?>
                <h2>Guidance Reports</h2>
                
                <button class="btn" onclick="openReportModal('add_guidance')">Add Guidance Record</button>
                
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
                    <input type="hidden" name="page" value="guidanceReports">
                    <input type="hidden" name="sort" value="<?php echo $sortOrder; ?>">
                    <input type="hidden" name="p" value="1">
                    <div class="form-group">
                        <label for="guidance_search">Search</label>
                        <input type="text" name="guidance_search" class="search-input" value="<?php echo htmlspecialchars($guidanceSearch); ?>" placeholder="Search guidance reports...">
                    </div>
                    <button type="submit" class="btn">Search</button>
                </form>
                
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
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($guidanceReports)): ?>
                                <tr><td colspan="8">No guidance reports found.</td></tr>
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
                                        <td>
                                            <button class="btn edit" onclick="openReportModal('edit_guidance', <?php echo $report['id']; ?>)">Edit</button>
                                            <form method="POST" style="display:inline;" onsubmit="return confirm('Are you sure you want to delete this guidance record?');">
                                                <input type="hidden" name="action" value="delete_guidance">
                                                <input type="hidden" name="grid" value="<?php echo $report['id']; ?>">
                                                <button type="submit" class="btn reject">Delete</button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                
                <?php if ($totalPagesGuidance > 1): ?>
                <div class="pagination">
                    <?php if ($currentPage > 1): ?>
                        <a href="?page=guidanceReports&p=1&sort=<?php echo $sortOrder; ?>&guidance_search=<?php echo urlencode($guidanceSearch); ?>">First</a>
                        <a href="?page=guidanceReports&p=<?php echo $currentPage - 1; ?>&sort=<?php echo $sortOrder; ?>&guidance_search=<?php echo urlencode($guidanceSearch); ?>">Prev</a>
                    <?php else: ?>
                        <span class="disabled">First</span>
                        <span class="disabled">Prev</span>
                    <?php endif; ?>
                    
                    <?php
                    $startPage = max(1, $currentPage - 2);
                    $endPage = min($totalPagesGuidance, $startPage + 4);
                    if ($endPage - $startPage < 4) {
                        $startPage = max(1, $endPage - 4);
                    }
                    
                    for ($i = $startPage; $i <= $endPage; $i++):
                    ?>
                        <a href="?page=guidanceReports&p=<?php echo $i; ?>&sort=<?php echo $sortOrder; ?>&guidance_search=<?php echo urlencode($guidanceSearch); ?>" <?php echo $i == $currentPage ? 'class="active"' : ''; ?>>
                            <?php echo $i; ?>
                        </a>
                    <?php endfor; ?>
                    
                    <?php if ($currentPage < $totalPagesGuidance): ?>
                        <a href="?page=guidanceReports&p=<?php echo $currentPage + 1; ?>&sort=<?php echo $sortOrder; ?>&guidance_search=<?php echo urlencode($guidanceSearch); ?>">Next</a>
                        <a href="?page=guidanceReports&p=<?php echo $totalPagesGuidance; ?>&sort=<?php echo $sortOrder; ?>&guidance_search=<?php echo urlencode($guidanceSearch); ?>">Last</a>
                    <?php else: ?>
                        <span class="disabled">Next</span>
                        <span class="disabled">Last</span>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
                
                <div class="items-per-page" style="text-align: center; margin-top: 10px;">
                    Showing <?php echo min($itemsPerPage, count($guidanceReports)); ?> of <?php echo $totalGuidanceReports; ?> guidance reports
                </div>

            <?php elseif ($page === 'userManagement'): ?>
                <?php if (strtolower($adminRole) !== 'admin'): ?>
                    <div class="info-message">
                        <h3>Access Denied</h3>
                        <p>You need admin privileges to access the User Management page.</p>
                    </div>
                <?php else: ?>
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
                                                    <form method="POST" style="display:inline;" onsubmit="return confirm('Are you sure you want to delete this user?');">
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
                            <span class="close" onclick="closeModal('addUserModal')">&times;</span>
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
                                    <button type="button" class="btn reject" onclick="closeModal('addUserModal')">Cancel</button>
                                    <button type="submit" class="btn btn-register">Add User</button>
                                </div>
                            </form>
                        </div>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- Testing/Guidance Record Modal -->
    <div id="reportModal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeModal('reportModal')">&times;</span>
            <h3 id="modalTitle">Add Record</h3>
            <form id="reportForm" method="POST" action="Staff.php">
                <input type="hidden" name="action" id="reportAction">
                <input type="hidden" name="trid" id="trid">
                <input type="hidden" name="grid" id="grid">
                <div class="form-group">
                    <label for="studentId">Student</label>
                    <select name="studentId" id="studentId" required>
                        <option value="">Select Student</option>
                        <?php foreach ($allStudents as $student): ?>
                            <option value="<?php echo htmlspecialchars($student['id']); ?>">
                                <?php echo htmlspecialchars($student['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="date">Date</label>
                    <input type="date" name="date" id="date" required max="<?php echo date('Y-m-d'); ?>">
                </div>
                <div id="testingFields" style="display:none;">
                    <div class="form-group">
                        <label for="test">Test Name</label>
                        <input type="text" name="test" id="test">
                    </div>
                    <div class="form-group">
                        <label for="result">Result</label>
                        <input type="text" name="result" id="result">
                    </div>
                </div>
                <div class="form-group">
                    <label for="purpose">Purpose</label>
                    <input type="text" name="purpose" id="purpose" required>
                </div>
                <div id="guidanceFields" style="display:none;">
                    <div class="form-group">
                        <label for="remarks">Remarks</label>
                        <textarea name="remarks" id="remarks" rows="4" style="width:100%; padding:8px; border:1px solid #ccc; border-radius:5px;"></textarea>
                    </div>
                </div>
                <div class="modal-buttons">
                    <button type="button" class="btn reject" onclick="closeModal('reportModal')">Cancel</button>
                    <button type="submit" class="btn">Submit</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        // All JavaScript functions remain the same as before
        function openStudentModal(studentId) {
            console.log('Opening student modal for ID:', studentId);
            
            // Show loading state
            document.getElementById('studentDetails').innerHTML = '<p>Loading student details...</p>';
            document.getElementById('studentModal').style.display = 'flex';
            
            // Fetch student details via AJAX
            fetch(`Staff.php?ajax=true&getStudentDetails=true&studentId=${studentId}`)
                .then(response => {
                    if (!response.ok) {
                        throw new Error('Network response was not ok');
                    }
                    return response.json();
                })
                .then(data => {
                    console.log('Student data received:', data);
                    if (data.error) {
                        document.getElementById('studentDetails').innerHTML = `<p class="error">${data.error}</p>`;
                    } else {
                        let html = `
                            <img src="${data.profilePicture || 'https://cdn.pixabay.com/photo/2015/10/05/22/37/blank-profile-picture-973460_960_720.png'}" alt="Profile Picture" style="width:80px; height:80px; border-radius:50%; border:3px solid #4caf50; margin-bottom:10px; display: block; margin-left: auto; margin-right: auto;">
                            <p><strong>Name:</strong> ${data.name || 'N/A'}</p>
                            <p><strong>Year Level:</strong> ${data.YearLevel || 'N/A'}</p>
                            <p><strong>Course:</strong> ${data.Course || 'N/A'}</p>
                            <p><strong>Email:</strong> ${data.email || 'N/A'}</p>
                        `;
                        
                        // Add form information if available
                        if (data.form && Object.keys(data.form).length > 0) {
                            html += `
                                <h4 style="margin-top: 20px; border-top: 1px solid #eee; padding-top: 10px;">Form Information</h4>
                                <p><strong>Civil Status:</strong> ${data.form.CivilStatus || 'N/A'}</p>
                                <p><strong>Contact:</strong> ${data.form.Contactnum || 'N/A'}</p>
                                <p><strong>Address:</strong> ${data.form.Address || 'N/A'}</p>
                                <p><strong>Nationality:</strong> ${data.form.Nationality || 'N/A'}</p>
                                <p><strong>Religion:</strong> ${data.form.Religion || 'N/A'}</p>
                            `;
                        }
                        
                        // Add additional information if available
                        if (data.additional && Object.keys(data.additional).length > 0) {
                            html += `
                                <h4 style="margin-top: 20px; border-top: 1px solid #eee; padding-top: 10px;">Additional Information</h4>
                                <p><strong>Living Arrangement:</strong> ${data.additional.LivingArrangement || 'N/A'}</p>
                                <p><strong>Financial Support:</strong> ${data.additional.SourceofFinancial || 'N/A'}</p>
                                <p><strong>Transportation:</strong> ${data.additional.Transportation || 'N/A'}</p>
                                <p><strong>Emergency Contact:</strong> ${data.additional.EmergencyName || 'N/A'}</p>
                                <p><strong>Emergency Address:</strong> ${data.additional.EmergencyAddress || 'N/A'}</p>
                                <p><strong>Emergency Number:</strong> ${data.additional.EmergencyNumber || 'N/A'}</p>
                            `;
                        }
                        
                        // Add marriage information if available
                        if (data.marriage && Object.keys(data.marriage).length > 0) {
                            html += `
                                <h4 style="margin-top: 20px; border-top: 1px solid #eee; padding-top: 10px;">Marriage Information</h4>
                                <p><strong>Spouse Name:</strong> ${data.marriage.FirstName || ''} ${data.marriage.LastName || 'N/A'}</p>
                                <p><strong>Date of Birth:</strong> ${data.marriage.DateOfBirth || 'N/A'}</p>
                                <p><strong>Nationality:</strong> ${data.marriage.Nationality || 'N/A'}</p>
                                <p><strong>Number of Children:</strong> ${data.marriage.NumberOfChildren || 'N/A'}</p>
                                <p><strong>Date of Marriage:</strong> ${data.marriage.DateOfMarriage || 'N/A'}</p>
                            `;
                        }
                        
                        document.getElementById('studentDetails').innerHTML = html;
                    }
                })
                .catch(error => {
                    console.error('Error loading student details:', error);
                    document.getElementById('studentDetails').innerHTML = `<p class="error">Failed to load student details: ${error.message}</p>`;
                });
        }

        function openFormModal(formId) {
            console.log('Opening form modal for ID:', formId);
            
            // Show loading state
            document.getElementById('formDetails').innerHTML = '<p>Loading form details...</p>';
            document.getElementById('formModal').style.display = 'flex';
            
            // Fetch form details via AJAX
            fetch(`Staff.php?ajax=true&getFormDetails=true&formId=${formId}`)
                .then(response => {
                    if (!response.ok) {
                        throw new Error('Network response was not ok');
                    }
                    return response.json();
                })
                .then(data => {
                    console.log('Form data received:', data);
                    if (data.error) {
                        document.getElementById('formDetails').innerHTML = `<p class="error">${data.error}</p>`;
                    } else {
                        let html = `
                            <img src="${data.profilePicture || 'https://cdn.pixabay.com/photo/2015/10/05/22/37/blank-profile-picture-973460_960_720.png'}" alt="Profile Picture" style="width:80px; height:80px; border-radius:50%; border:3px solid #4caf50; margin-bottom:10px; display: block; margin-left: auto; margin-right: auto;">
                            <p><strong>Form ID:</strong> ${data.FormID || 'N/A'}</p>
                            <p><strong>Student:</strong> ${data.student || 'N/A'}</p>
                            <p><strong>Civil Status:</strong> ${data.CivilStatus || 'N/A'}</p>
                            <p><strong>Contact:</strong> ${data.Contactnum || 'N/A'}</p>
                            <p><strong>Email:</strong> ${data.Email || 'N/A'}</p>
                            <p><strong>Address:</strong> ${data.Address || 'N/A'}</p>
                            <p><strong>Nationality:</strong> ${data.Nationality || 'N/A'}</p>
                            <p><strong>Religion:</strong> ${data.Religion || 'N/A'}</p>
                            <p><strong>Approval Status:</strong> ${data.ApproveStat ? 'Approved' : 'Pending'}</p>
                            <p><strong>Approval Date:</strong> ${data.Approvedate || 'N/A'}</p>
                        `;
                        
                        // Add additional information if available
                        if (data.additional && Object.keys(data.additional).length > 0) {
                            html += `
                                <h4 style="margin-top: 20px; border-top: 1px solid #eee; padding-top: 10px;">Additional Information</h4>
                                <p><strong>Living Arrangement:</strong> ${data.additional.LivingArrangement || 'N/A'}</p>
                                <p><strong>Financial Support:</strong> ${data.additional.SourceofFinancial || 'N/A'}</p>
                                <p><strong>Transportation:</strong> ${data.additional.Transportation || 'N/A'}</p>
                                <p><strong>Emergency Contact:</strong> ${data.additional.EmergencyName || 'N/A'}</p>
                                <p><strong>Emergency Address:</strong> ${data.additional.EmergencyAddress || 'N/A'}</p>
                                <p><strong>Emergency Number:</strong> ${data.additional.EmergencyNumber || 'N/A'}</p>
                            `;
                        }
                        
                        // Add marriage information if available
                        if (data.marriage && Object.keys(data.marriage).length > 0) {
                            html += `
                                <h4 style="margin-top: 20px; border-top: 1px solid #eee; padding-top: 10px;">Marriage Information</h4>
                                <p><strong>Spouse Name:</strong> ${data.marriage.FirstName || ''} ${data.marriage.LastName || 'N/A'}</p>
                                <p><strong>Date of Birth:</strong> ${data.marriage.DateOfBirth || 'N/A'}</p>
                                <p><strong>Nationality:</strong> ${data.marriage.Nationality || 'N/A'}</p>
                                <p><strong>Number of Children:</strong> ${data.marriage.NumberOfChildren || 'N/A'}</p>
                                <p><strong>Date of Marriage:</strong> ${data.marriage.DateOfMarriage || 'N/A'}</p>
                            `;
                        }
                        
                        document.getElementById('formDetails').innerHTML = html;
                    }
                })
                .catch(error => {
                    console.error('Error loading form details:', error);
                    document.getElementById('formDetails').innerHTML = `<p class="error">Failed to load form details: ${error.message}</p>`;
                });
        }

        function openReportModal(action, id = null) {
            console.log(`Opening report modal: action=${action}, id=${id}`);
            const isTesting = action.includes('testing');
            const isAdd = action.includes('add');
            document.getElementById('modalTitle').textContent = `${isAdd ? 'Add' : 'Edit'} ${isTesting ? 'Testing' : 'Guidance'} Record`;
            document.getElementById('reportAction').value = action;
            document.getElementById('testingFields').style.display = isTesting ? 'block' : 'none';
            document.getElementById('guidanceFields').style.display = isTesting ? 'none' : 'block';
            document.getElementById('reportForm').reset();
            
            if (!isAdd && id) {
                const endpoint = isTesting ? 'getTestingDetails' : 'getGuidanceDetails';
                const paramName = isTesting ? 'trid' : 'grid';
                
                fetch(`Staff.php?ajax=true&${endpoint}=true&${paramName}=${id}`)
                    .then(res => res.json())
                    .then(data => {
                        if (data.error) {
                            alert(data.error);
                            return;
                        }
                        document.getElementById('studentId').value = data.StudentID || '';
                        document.getElementById('date').value = data.DateTaken || data.Date || '';
                        document.getElementById('purpose').value = data.Purpose || '';
                        if (isTesting) {
                            document.getElementById('test').value = data.TestName || '';
                            document.getElementById('result').value = data.Result || '';
                            document.getElementById('trid').value = id;
                        } else {
                            document.getElementById('remarks').value = data.Remarks || '';
                            document.getElementById('grid').value = id;
                        }
                        document.getElementById('reportModal').style.display = 'flex';
                    })
                    .catch(err => {
                        console.error('Error loading record details:', err);
                        alert('Failed to load record details.');
                    });
            } else {
                document.getElementById('reportModal').style.display = 'flex';
            }
        }

        function closeModal(modalId) {
            document.getElementById(modalId).style.display = 'none';
        }

        function openAddUserModal() {
            document.getElementById('addUserModal').style.display = 'flex';
        }

        function updateSort(sortValue) {
            const url = new URL(window.location.href);
            url.searchParams.set('sort', sortValue);
            url.searchParams.set('p', 1);
            window.location.href = url.toString();
        }

        // Initialize charts on dashboard
        document.addEventListener('DOMContentLoaded', function() {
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
        });
    </script>
</body>
</html>