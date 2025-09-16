<?php
session_start();

// Database configuration
$host = 'localhost';
$dbname = 'student_management';
$username = 'root';
$password = '';

// Initialize variables
$error = '';
$success = '';
$students = [];
$last_login = '';
$recent_logs = [];

// Try to connect to database
try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // Create tables if they don't exist
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS users (
            id INT AUTO_INCREMENT PRIMARY KEY,
            username VARCHAR(50) NOT NULL UNIQUE,
            password VARCHAR(255) NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )
    ");
    
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS students (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(100) NOT NULL,
            age INT NOT NULL,
            grade VARCHAR(10) NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )
    ");
} catch (PDOException $e) {
    $error = "Database connection failed: " . $e->getMessage();
}

// Function to log activities
function logActivity($activity) {
    if (isset($_SESSION['username'])) {
        $log = "[" . date('Y-m-d H:i:s') . "] " . $_SESSION['username'] . ": " . $activity . PHP_EOL;
        file_put_contents('logs.txt', $log, FILE_APPEND | LOCK_EX);
    }
}

// Get recent logs
if (file_exists('logs.txt')) {
    $all_logs = file('logs.txt');
    $recent_logs = array_slice(array_reverse($all_logs), 0, 5);
}

// Handle authentication
if (isset($_POST['login']) || isset($_POST['register'])) {
    $username = trim($_POST['username']);
    $userpass = trim($_POST['password']);
    
    if (empty($username) || empty($userpass)) {
        $error = "Please enter both username and password!";
    } else {
        if (isset($_POST['register'])) {
            // Registration
            $stmt = $pdo->prepare("SELECT id FROM users WHERE username = ?");
            $stmt->execute([$username]);
            
            if ($stmt->rowCount() > 0) {
                $error = "Username already exists!";
            } else {
                $hashedPassword = password_hash($userpass, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare("INSERT INTO users (username, password) VALUES (?, ?)");
                
                if ($stmt->execute([$username, $hashedPassword])) {
                    $success = "Registration successful! Please login.";
                } else {
                    $error = "Registration failed!";
                }
            }
        } else {
            // Login
            $stmt = $pdo->prepare("SELECT id, username, password FROM users WHERE username = ?");
            $stmt->execute([$username]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($user && password_verify($userpass, $user['password'])) {
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['username'] = $user['username'];
                
                // Set last login cookie
                setcookie('last_login', time(), time() + (30 * 24 * 60 * 60));
                
                // Log activity
                $log = "[" . date('Y-m-d H:i:s') . "] " . $username . ": Logged in" . PHP_EOL;
                file_put_contents('logs.txt', $log, FILE_APPEND | LOCK_EX);
                
                header('Location: ' . $_SERVER['PHP_SELF']);
                exit();
            } else {
                $error = "Invalid username or password!";
            }
        }
    }
}

// Check if user is logged in
if (isset($_SESSION['user_id'])) {
    // Get last login time from cookie
    if (isset($_COOKIE['last_login'])) {
        $last_login = date('Y-m-d H:i:s', $_COOKIE['last_login']);
    }
    
    // Get all students
    try {
        $stmt = $pdo->query("SELECT * FROM students ORDER BY id DESC");
        $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        $error = "Error fetching students: " . $e->getMessage();
    }
    
    // Handle student actions (add, edit, delete)
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (isset($_POST['add_student'])) {
            $name = trim($_POST['name']);
            $age = trim($_POST['age']);
            $grade = trim($_POST['grade']);
            
            // Validation
            if (empty($name) || empty($age) || empty($grade)) {
                $error = "All fields are required!";
            } elseif (!is_numeric($age)) {
                $error = "Age must be a number!";
            } else {
                // Add student
                try {
                    $stmt = $pdo->prepare("INSERT INTO students (name, age, grade) VALUES (?, ?, ?)");
                    if ($stmt->execute([htmlspecialchars($name), $age, htmlspecialchars($grade)])) {
                        $success = "Student added successfully!";
                        logActivity("Added student: $name");
                        // Refresh the page to show the new student
                        header('Location: ' . $_SERVER['PHP_SELF']);
                        exit();
                    } else {
                        $error = "Failed to add student!";
                    }
                } catch (PDOException $e) {
                    $error = "Error adding student: " . $e->getMessage();
                }
            }
        } elseif (isset($_POST['edit_student'])) {
            $id = $_POST['id'];
            $name = trim($_POST['name']);
            $age = trim($_POST['age']);
            $grade = trim($_POST['grade']);
            
            // Validation
            if (empty($name) || empty($age) || empty($grade)) {
                $error = "All fields are required!";
            } elseif (!is_numeric($age)) {
                $error = "Age must be a number!";
            } else {
                // Update student
                try {
                    $stmt = $pdo->prepare("UPDATE students SET name=?, age=?, grade=? WHERE id=?");
                    if ($stmt->execute([htmlspecialchars($name), $age, htmlspecialchars($grade), $id])) {
                        $success = "Student updated successfully!";
                        logActivity("Updated student: $name");
                        // Refresh the page to show updated data
                        header('Location: ' . $_SERVER['PHP_SELF']);
                        exit();
                    } else {
                        $error = "Failed to update student!";
                    }
                } catch (PDOException $e) {
                    $error = "Error updating student: " . $e->getMessage();
                }
            }
        } elseif (isset($_POST['export_json'])) {
            // Export to JSON
            header('Content-Type: application/json');
            header('Content-Disposition: attachment; filename="students.json"');
            echo json_encode($students);
            exit();
        }
    }
    
    // Handle delete action
    if (isset($_GET['delete'])) {
        $id = $_GET['delete'];
        
        try {
            // Get student name before deleting for logging
            $stmt = $pdo->prepare("SELECT name FROM students WHERE id=?");
            $stmt->execute([$id]);
            $student = $stmt->fetch(PDO::FETCH_ASSOC);
            
            // Delete student
            $stmt = $pdo->prepare("DELETE FROM students WHERE id=?");
            if ($stmt->execute([$id])) {
                $success = "Student deleted successfully!";
                logActivity("Deleted student: " . $student['name']);
                // Refresh the page to show updated data
                header('Location: ' . $_SERVER['PHP_SELF']);
                exit();
            } else {
                $error = "Failed to delete student!";
            }
        } catch (PDOException $e) {
            $error = "Error deleting student: " . $e->getMessage();
        }
    }
    
    // Handle logout
    if (isset($_GET['logout'])) {
        logActivity("Logged out");
        session_destroy();
        header('Location: ' . $_SERVER['PHP_SELF']);
        exit();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Management System</title>
    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            line-height: 1.6;
            color: #333;
            background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%);
            min-height: 100vh;
            padding: 20px;
        }
        .container {
            max-width: 1200px;
            margin: 0 auto;
            background: #fff;
            padding: 30px;
            border-radius: 10px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
        }
        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            padding-bottom: 20px;
            border-bottom: 2px solid #eee;
        }
        h1 {
            color: #2c3e50;
            font-size: 2.5rem;
        }
        .btn {
            display: inline-block;
            padding: 10px 20px;
            background: #3498db;
            color: #fff;
            text-decoration: none;
            border-radius: 5px;
            border: none;
            cursor: pointer;
            font-size: 16px;
            transition: background 0.3s;
        }
        .btn:hover {
            background: #2980b9;
        }
        .btn-danger {
            background: #e74c3c;
        }
        .btn-danger:hover {
            background: #c0392b;
        }
        .btn-success {
            background: #2ecc71;
        }
        .btn-success:hover {
            background: #27ae60;
        }
        .btn-logout {
            background: #7f8c8d;
        }
        .btn-logout:hover {
            background: #636e72;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 30px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.05);
        }
        table, th, td {
            border: 1px solid #ddd;
        }
        th, td {
            padding: 15px;
            text-align: left;
        }
        th {
            background-color: #3498db;
            color: white;
            font-weight: 600;
        }
        tr:nth-child(even) {
            background-color: #f8f9fa;
        }
        tr:hover {
            background-color: #f1f3f5;
        }
        .form-group {
            margin-bottom: 20px;
        }
        label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: #2c3e50;
        }
        input[type="text"], input[type="number"], input[type="password"] {
            width: 100%;
            padding: 12px;
            border: 1px solid #ddd;
            border-radius: 5px;
            font-size: 16px;
            transition: border 0.3s;
        }
        input:focus {
            border-color: #3498db;
            outline: none;
            box-shadow: 0 0 5px rgba(52, 152, 219, 0.5);
        }
        .alert {
            padding: 15px;
            margin-bottom: 25px;
            border-radius: 5px;
            font-weight: 500;
        }
        .alert-error {
            background: #ffebee;
            color: #c62828;
            border: 1px solid #ef9a9a;
        }
        .alert-success {
            background: #e8f5e9;
            color: #2e7d32;
            border: 1px solid #a5d6a7;
        }
        .card {
            border: 1px solid #e0e0e0;
            border-radius: 8px;
            padding: 25px;
            margin-bottom: 30px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.05);
            background: #fff;
        }
        .card-header {
            font-weight: bold;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 2px solid #3498db;
            color: #2c3e50;
            font-size: 1.5rem;
        }
        .login-container {
            max-width: 400px;
            margin: 100px auto;
            background: white;
            padding: 30px;
            border-radius: 10px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
        }
        .welcome-info {
            background: #e3f2fd;
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 20px;
        }
        .actions {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
        }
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
        .modal-content {
            background: white;
            padding: 30px;
            border-radius: 10px;
            width: 500px;
            max-width: 90%;
        }
        .log-list {
            list-style: none;
        }
        .log-list li {
            padding: 10px;
            border-bottom: 1px solid #eee;
        }
        .log-list li:last-child {
            border-bottom: none;
        }
        @media (max-width: 768px) {
            .header {
                flex-direction: column;
                gap: 15px;
                text-align: center;
            }
            .actions {
                flex-direction: column;
            }
            table {
                display: block;
                overflow-x: auto;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <?php if (!isset($_SESSION['user_id'])): ?>
            <!-- Login Form -->
            <div class="login-container">
                <h2 style="text-align: center; margin-bottom: 20px;">Student Management System</h2>
                
                <?php if ($error): ?>
                    <div class="alert alert-error"><?php echo $error; ?></div>
                <?php endif; ?>
                
                <?php if ($success): ?>
                    <div class="alert alert-success"><?php echo $success; ?></div>
                <?php endif; ?>
                
                <form method="POST">
                    <div class="form-group">
                        <label for="username">Username:</label>
                        <input type="text" id="username" name="username" required>
                    </div>
                    <div class="form-group">
                        <label for="password">Password:</label>
                        <input type="password" id="password" name="password" required>
                    </div>
                    <button type="submit" name="login" class="btn" style="width: 100%;">Login</button>
                    <button type="submit" name="register" class="btn btn-success" style="width: 100%; margin-top: 10px;">Register</button>
                </form>
            </div>
        <?php else: ?>
            <!-- Main Application -->
            <div class="header">
                <h1>Student Management System</h1>
                <div>
                    <div class="welcome-info">
                        Welcome, <?php echo htmlspecialchars($_SESSION['username']); ?>!
                        <?php if ($last_login): ?>
                            <div>Last login: <?php echo $last_login; ?></div>
                        <?php endif; ?>
                    </div>
                    <a href="?logout=1" class="btn btn-logout">Logout</a>
                </div>
            </div>

            <?php if ($error): ?>
                <div class="alert alert-error"><?php echo $error; ?></div>
            <?php endif; ?>

            <?php if ($success): ?>
                <div class="alert alert-success"><?php echo $success; ?></div>
            <?php endif; ?>

            <div class="card">
                <div class="card-header">Add New Student</div>
                <form method="POST">
                    <div class="form-group">
                        <label for="name">Name:</label>
                        <input type="text" id="name" name="name" required>
                    </div>
                    <div class="form-group">
                        <label for="age">Age:</label>
                        <input type="number" id="age" name="age" required>
                    </div>
                    <div class="form-group">
                        <label for="grade">Grade:</label>
                        <input type="text" id="grade" name="grade" required>
                    </div>
                    <button type="submit" name="add_student" class="btn btn-success">Add Student</button>
                </form>
            </div>

            <div class="card">
                <div class="card-header">Student List</div>
                <?php if (count($students) > 0): ?>
                    <table>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Name</th>
                                <th>Age</th>
                                <th>Grade</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($students as $student): ?>
                                <tr>
                                    <td><?php echo $student['id']; ?></td>
                                    <td><?php echo htmlspecialchars($student['name']); ?></td>
                                    <td><?php echo $student['age']; ?></td>
                                    <td><?php echo htmlspecialchars($student['grade']); ?></td>
                                    <td>
                                        <button onclick="editStudent(<?php echo $student['id']; ?>, '<?php echo htmlspecialchars($student['name']); ?>', <?php echo $student['age']; ?>, '<?php echo htmlspecialchars($student['grade']); ?>')" class="btn">Edit</button>
                                        <a href="?delete=<?php echo $student['id']; ?>" onclick="return confirm('Are you sure you want to delete this student?')" class="btn btn-danger">Delete</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <form method="POST">
                        <button type="submit" name="export_json" class="btn">Export to JSON</button>
                    </form>
                <?php else: ?>
                    <p>No students found. Add some students using the form above.</p>
                <?php endif; ?>
            </div>

            <div class="card">
                <div class="card-header">Recent Activities</div>
                <?php if (count($recent_logs) > 0): ?>
                    <ul class="log-list">
                        <?php foreach ($recent_logs as $log): ?>
                            <li><?php echo htmlspecialchars($log); ?></li>
                        <?php endforeach; ?>
                    </ul>
                <?php else: ?>
                    <p>No activities found.</p>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- Edit Student Modal -->
    <div id="editModal" class="modal">
        <div class="modal-content">
            <h2 style="margin-bottom: 20px;">Edit Student</h2>
            <form method="POST" id="editForm">
                <input type="hidden" name="id" id="edit_id">
                <div class="form-group">
                    <label for="edit_name">Name:</label>
                    <input type="text" id="edit_name" name="name" required>
                </div>
                <div class="form-group">
                    <label for="edit_age">Age:</label>
                    <input type="number" id="edit_age" name="age" required>
                </div>
                <div class="form-group">
                    <label for="edit_grade">Grade:</label>
                    <input type="text" id="edit_grade" name="grade" required>
                </div>
                <div style="display: flex; gap: 10px;">
                    <button type="submit" name="edit_student" class="btn btn-success">Update Student</button>
                    <button type="button" onclick="document.getElementById('editModal').style.display='none'" class="btn btn-danger">Cancel</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function editStudent(id, name, age, grade) {
            document.getElementById('edit_id').value = id;
            document.getElementById('edit_name').value = name;
            document.getElementById('edit_age').value = age;
            document.getElementById('edit_grade').value = grade;
            document.getElementById('editModal').style.display = 'flex';
        }
        
        // Close modal if clicked outside
        window.onclick = function(event) {
            const modal = document.getElementById('editModal');
            if (event.target === modal) {
                modal.style.display = 'none';
            }
        };
    </script>
</body>
</html>