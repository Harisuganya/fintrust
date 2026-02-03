<?php
session_start();

// Database configuration
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'fintrust_db');

// Create database connection
$conn = null;
try {
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    if ($conn->connect_error) {
        throw new Exception("Connection failed: " . $conn->connect_error);
    }
    $conn->set_charset("utf8mb4");
} catch (Exception $e) {
    // Connection error - will handle gracefully
    $db_error = $e->getMessage();
}

// Handle AJAX requests
if (isset($_GET['action'])) {
    header('Content-Type: application/json');
    
    if (!$conn || $conn->connect_error) {
        echo json_encode(['success' => false, 'message' => 'Database connection failed. Please configure database.']);
        exit;
    }

    switch ($_GET['action']) {
        case 'register':
            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                $name = trim($_POST['name'] ?? '');
                $email = trim($_POST['email'] ?? '');
                $password = $_POST['password'] ?? '';

                if (empty($name) || empty($email) || empty($password)) {
                    echo json_encode(['success' => false, 'message' => 'Please fill all fields.']);
                    exit;
                }

                // Check for duplicate email
                $stmt = $conn->prepare("SELECT id FROM users WHERE email = ?");
                $stmt->bind_param("s", $email);
                $stmt->execute();
                $result = $stmt->get_result();
                
                if ($result->num_rows > 0) {
                    echo json_encode(['success' => false, 'message' => 'Email already registered.']);
                    exit;
                }

                // Insert new user (in production, use password_hash)
                $stmt = $conn->prepare("INSERT INTO users (name, email, password) VALUES (?, ?, ?)");
                $stmt->bind_param("sss", $name, $email, $password);
                
                if ($stmt->execute()) {
                    echo json_encode(['success' => true, 'message' => 'Registration successful!']);
                } else {
                    echo json_encode(['success' => false, 'message' => 'Registration failed. Try again.']);
                }
                $stmt->close();
            }
            break;

        case 'login':
            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                $email = trim($_POST['email'] ?? '');
                $password = $_POST['password'] ?? '';

                if (empty($email) || empty($password)) {
                    echo json_encode(['success' => false, 'message' => 'Please fill all fields.']);
                    exit;
                }

                // Admin login check
                if ($email === 'admin@fintrust.in' && $password === 'admin123') {
                    $_SESSION['logged_in_user'] = 'admin';
                    $_SESSION['user_email'] = $email;
                    $_SESSION['role'] = 'admin';
                    echo json_encode(['success' => true, 'message' => 'Admin login successful!', 'role' => 'admin']);
                    exit;
                }

                // Regular user login
                $stmt = $conn->prepare("SELECT name, email FROM users WHERE email = ? AND password = ?");
                $stmt->bind_param("ss", $email, $password);
                $stmt->execute();
                $result = $stmt->get_result();
                
                if ($result->num_rows > 0) {
                    $user = $result->fetch_assoc();
                    $_SESSION['logged_in_user'] = $user['name'];
                    $_SESSION['user_email'] = $user['email'];
                    $_SESSION['role'] = 'user';
                    echo json_encode(['success' => true, 'message' => 'Login successful!', 'role' => 'user']);
                } else {
                    echo json_encode(['success' => false, 'message' => 'Invalid email or password.']);
                }
                $stmt->close();
            }
            break;

        case 'saveFeedback':
            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                $name = trim($_POST['name'] ?? '');
                $message = trim($_POST['message'] ?? '');

                if (empty($name) || empty($message)) {
                    echo json_encode(['success' => false, 'message' => 'Please fill all fields.']);
                    exit;
                }

                $stmt = $conn->prepare("INSERT INTO feedback (name, message) VALUES (?, ?)");
                $stmt->bind_param("ss", $name, $message);
                
                if ($stmt->execute()) {
                    echo json_encode(['success' => true, 'message' => 'Thanks for your feedback!']);
                } else {
                    echo json_encode(['success' => false, 'message' => 'Failed to save feedback.']);
                }
                $stmt->close();
            }
            break;

        case 'predictLoan':
            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                $applicantName = trim($_POST['applicantName'] ?? '');
                $gender = $_POST['gender'] ?? '';
                $married = $_POST['married'] ?? '';
                $dependents = intval($_POST['dependents'] ?? 0);
                $education = $_POST['education'] ?? '';
                $selfEmployed = $_POST['selfEmployed'] ?? '';
                $applicantIncome = floatval($_POST['applicantIncome'] ?? 0);
                $coapplicantIncome = floatval($_POST['coapplicantIncome'] ?? 0);
                $loanAmount = floatval($_POST['loanAmount'] ?? 0);
                $loanTerm = intval($_POST['loanTerm'] ?? 0);
                $creditHistory = $_POST['creditHistory'] ?? '';
                $propertyArea = $_POST['propertyArea'] ?? '';

                if (empty($applicantName) || $applicantIncome <= 0 || $loanAmount <= 0) {
                    echo json_encode(['success' => false, 'message' => 'Please fill all required fields.']);
                    exit;
                }

                // Simple loan prediction logic (replace with ML model in production)
                $totalIncome = $applicantIncome + $coapplicantIncome;
                $loanToIncomeRatio = $loanAmount / $totalIncome;
                
                $approved = true;
                $reason = '';

                if ($creditHistory === 'Bad') {
                    $approved = false;
                    $reason = 'Poor credit history';
                } elseif ($loanToIncomeRatio > 5) {
                    $approved = false;
                    $reason = 'Loan amount too high relative to income';
                } elseif ($totalIncome < 2000) {
                    $approved = false;
                    $reason = 'Insufficient income';
                }

                $prediction = $approved ? 'Approved' : 'Rejected';
                $userEmail = $_SESSION['user_email'] ?? null;

                // Save to database
                $stmt = $conn->prepare("INSERT INTO loan_applications (user_email, applicant_name, gender, married, dependents, education, self_employed, applicant_income, coapplicant_income, loan_amount, loan_amount_term, credit_history, property_area, prediction_result) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->bind_param("ssssissdddisss", $userEmail, $applicantName, $gender, $married, $dependents, $education, $selfEmployed, $applicantIncome, $coapplicantIncome, $loanAmount, $loanTerm, $creditHistory, $propertyArea, $prediction);
                $stmt->execute();
                $stmt->close();

                echo json_encode([
                    'success' => true, 
                    'prediction' => $prediction,
                    'reason' => $reason,
                    'message' => $approved ? 'Congratulations! Loan Approved.' : 'Sorry! Loan Rejected. ' . $reason
                ]);
            }
            break;

        case 'loadAdminData':
            if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
                echo json_encode(['success' => false, 'message' => 'Unauthorized access.']);
                exit;
            }

            $users = [];
            $feedbacks = [];
            $applications = [];

            $result = $conn->query("SELECT id, name, email, created_at FROM users ORDER BY created_at DESC");
            while ($row = $result->fetch_assoc()) {
                $users[] = $row;
            }

            $result = $conn->query("SELECT id, name, message, created_at FROM feedback ORDER BY created_at DESC");
            while ($row = $result->fetch_assoc()) {
                $feedbacks[] = $row;
            }

            $result = $conn->query("SELECT * FROM loan_applications ORDER BY created_at DESC LIMIT 50");
            while ($row = $result->fetch_assoc()) {
                $applications[] = $row;
            }

            echo json_encode(['success' => true, 'users' => $users, 'feedbacks' => $feedbacks, 'applications' => $applications]);
            break;

        case 'logout':
            session_unset();
            session_destroy();
            echo json_encode(['success' => true, 'message' => 'Logged out successfully.']);
            break;

        default:
            echo json_encode(['success' => false, 'message' => 'Invalid action.']);
    }
    exit;
}

// Close connection at script end
if ($conn) {
    $conn->close();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>FinTrust — Smart Loan Prediction Portal</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600;700;800&display=swap" rel="stylesheet">
<style>
:root {
  --teal: #00c2a8;
  --dark: #0e0e0e;
  --light: #f5f5f5;
  --card-dark: #181818;
  --card-light: #fff;
  --text-dark: #f5f5f5;
  --text-light: #111;
  --gradient: linear-gradient(135deg, #00c2a8, #007d6e);
}

* { box-sizing: border-box; margin: 0; padding: 0; }
body {
  font-family: "Poppins", sans-serif;
  background: var(--dark);
  color: var(--text-dark);
  transition: background 0.3s, color 0.3s;
}
html { scroll-behavior: smooth; }

header {
  background: var(--gradient);
  text-align: center;
  color: white;
  padding: 40px 15px;
  position: relative;
}
.title {
  font-weight: 800;
  letter-spacing: 3px;
  font-size: 2.6em;
  text-transform: uppercase;
  margin-bottom: 10px;
}
.fintrust {
  display: inline-block;
  background: linear-gradient(90deg, #fff, #00ffcc, #00c2a8, #fff);
  background-size: 200% auto;
  -webkit-background-clip: text;
  -webkit-text-fill-color: transparent;
  background-clip: text;
  animation: glow 5s linear infinite, shine 4s ease-in-out infinite;
}
.subtitle {
  font-size: 1rem;
  font-weight: 400;
  color: #e0e0e0;
  letter-spacing: 1px;
}
@keyframes glow {
  0%,100% { text-shadow: 0 0 10px #00c2a8, 0 0 20px #00ffcc; }
  50% { text-shadow: 0 0 20px #00ffcc, 0 0 30px #00c2a8; }
}
@keyframes shine { 
  0%{filter:brightness(1);}
  50%{filter:brightness(1.5);}
  100%{filter:brightness(1);} 
}

#themeToggle {
  position: fixed;
  top: 20px;
  right: 20px;
  background: var(--gradient);
  color: white;
  border: none;
  border-radius: 50%;
  width: 50px;
  height: 50px;
  font-size: 22px;
  cursor: pointer;
  box-shadow: 0 0 15px rgba(0,0,0,0.4);
  z-index: 999;
  transition: transform 0.3s;
}
#themeToggle:hover { transform: scale(1.1); }

nav {
  background: #121212;
  text-align: center;
  padding: 12px 0;
  position: sticky;
  top: 0;
  z-index: 500;
  box-shadow: 0 2px 5px rgba(0,0,0,0.3);
  display: none;
}
nav.show {
  display: block;
}
nav a {
  color: white;
  text-decoration: none;
  margin: 0 15px;
  font-weight: 600;
  transition: 0.3s;
  display: inline-block;
  padding: 5px 10px;
}
nav a:hover { color: var(--teal); }

.container { 
  width: 90%; 
  max-width: 900px; 
  margin: 30px auto; 
  padding-bottom: 50px;
}
.card {
  background: var(--card-dark);
  padding: 25px;
  border-radius: 14px;
  box-shadow: 0 0 18px rgba(0,0,0,0.5);
  margin-bottom: 25px;
  transition: 0.4s;
}
.card:hover { box-shadow: 0 0 25px rgba(0,194,168,0.4); }
h2 { 
  color: var(--teal); 
  border-bottom: 2px solid var(--teal); 
  display: inline-block; 
  padding-bottom: 5px;
  margin-bottom: 20px;
}

input, select, textarea {
  width: 100%;
  padding: 12px;
  margin: 8px 0;
  border: 1px solid #333;
  border-radius: 8px;
  outline: none;
  background-color: #2a2a2a;
  color: var(--text-dark);
  font-family: "Poppins", sans-serif;
  transition: border 0.3s;
}
input:focus, select:focus, textarea:focus {
  border-color: var(--teal);
}
button {
  width: 100%;
  padding: 12px;
  margin: 10px 0;
  border: none;
  border-radius: 8px;
  background: var(--gradient);
  color: white;
  font-weight: 600;
  font-size: 1rem;
  cursor: pointer;
  transition: 0.3s;
  font-family: "Poppins", sans-serif;
}
button:hover { opacity: 0.85; transform: translateY(-2px); }

table { 
  width: 100%; 
  border-collapse: collapse; 
  color: var(--text-dark); 
  margin-top: 15px;
  overflow-x: auto;
  display: block;
}
th, td { 
  padding: 12px; 
  border-bottom: 1px solid #333; 
  text-align: left;
}
th { 
  background-color: #1a1a1a; 
  font-weight: 600;
  position: sticky;
  top: 0;
}

.progress-bar { 
  background: #333; 
  border-radius: 10px; 
  height: 10px; 
  margin: 10px 0; 
  overflow: hidden;
}
.progress-fill { 
  height: 10px; 
  background: var(--teal); 
  width: 0%; 
  border-radius: 10px; 
  transition: width 0.5s ease-in-out;
}

footer { 
  text-align: center; 
  background: #121212; 
  padding: 25px; 
  color: #aaa; 
  margin-top: 50px;
}
footer span { color: var(--teal); font-weight: 600; }

#chatbot { 
  position: fixed; 
  bottom: 20px; 
  right: 20px; 
  background: var(--teal); 
  color: #111; 
  padding: 14px 18px; 
  border-radius: 50%; 
  font-size: 24px; 
  box-shadow: 0 0 15px rgba(0,0,0,0.4); 
  cursor: pointer; 
  z-index: 999;
  transition: transform 0.3s;
}
#chatbot:hover { transform: scale(1.15); }

#chatWindow { 
  display: none; 
  position: fixed; 
  bottom: 90px; 
  right: 20px; 
  width: 340px; 
  height: 450px; 
  background: #1e1e1e; 
  border-radius: 15px; 
  overflow: hidden; 
  box-shadow: 0 0 25px rgba(0,0,0,0.6); 
  z-index: 999;
  flex-direction: column;
}
#chatHeader { 
  background: var(--gradient); 
  color: white; 
  text-align: center; 
  padding: 15px; 
  font-weight: bold; 
  display: flex; 
  justify-content: space-between; 
  align-items: center;
}
#chatHeader button { 
  width: auto; 
  margin: 0; 
  padding: 5px 12px; 
  font-size: 0.9rem; 
  background: rgba(255,255,255,0.2); 
  border: 1px solid rgba(255,255,255,0.5);
  transition: background 0.3s;
}
#chatHeader button:hover {
  background: rgba(255,255,255,0.3);
}
#chatBody { 
  padding: 15px; 
  height: 320px; 
  overflow-y: auto; 
  color: white; 
  font-size: 14px; 
  background-color: #252525;
  flex: 1;
}
#chatInputArea { 
  display: flex; 
  background: #121212; 
  padding: 10px;
}
#chatInput { 
  flex: 1; 
  padding: 10px; 
  border-radius: 8px; 
  border: none; 
  background-color: #333; 
  color: white;
  font-family: "Poppins", sans-serif;
}
#sendBtn { 
  margin-left: 8px; 
  background: var(--teal); 
  border: none; 
  border-radius: 8px; 
  padding: 10px 15px; 
  color: #111; 
  font-weight: 600;
  cursor: pointer;
}

.light-theme {
  --dark: #f5f5f5;
  --card-dark: #fff;
  --text-dark: #111;
}
.light-theme body { background: var(--dark); color: var(--text-dark); }
.light-theme .card { background: var(--card-dark); box-shadow: 0 0 18px rgba(0,0,0,0.1); }
.light-theme input, .light-theme select, .light-theme textarea {
  background-color: #f9f9f9;
  border: 1px solid #ccc;
  color: #111;
}
.light-theme th { background-color: #f0f0f0; color: #111; }
.light-theme td { color: #111; }
.light-theme nav { background: #e0e0e0; }
.light-theme nav a { color: #111; }
.light-theme footer { background: #e0e0e0; color: #555; }
.light-theme #chatWindow { background: #f0f0f0; }
.light-theme #chatBody { background-color: #fff; color: #111; }
.light-theme #chatInput { background-color: #f9f9f9; color: #111; }

.section { display: none; }
.section.active { display: block; }

.result-box {
  padding: 20px;
  border-radius: 10px;
  margin-top: 15px;
  text-align: center;
  font-size: 1.2em;
  font-weight: 600;
}
.result-approved {
  background: linear-gradient(135deg, #00c853, #00e676);
  color: white;
}
.result-rejected {
  background: linear-gradient(135deg, #d32f2f, #f44336);
  color: white;
}

.form-row {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 15px;
}

@media (max-width: 600px) {
  .form-row {
    grid-template-columns: 1fr;
  }
  .title { font-size: 2em; }
  nav a { margin: 0 8px; font-size: 0.9em; }
}
</style>
</head>
<body>

<button id="themeToggle">🌙</button>

<header>
  <h1 class="title"><span class="fintrust">FinTrust</span></h1>
  <p class="subtitle">Smart Loan Prediction Portal</p>
</header>

<nav>
  <a href="#" onclick="showSection('home')">Home</a>
  <a href="#" onclick="showSection('login')">Login</a>
  <a href="#" onclick="showSection('register')">Register</a>
  <a href="#" onclick="showSection('predict')">Loan Prediction</a>
  <a href="#" onclick="showSection('feedback')">Feedback</a>
  <a href="#" onclick="showSection('admin')" id="adminLink" style="display:none;">Admin Panel</a>
  <a href="#" onclick="logout()" id="logoutLink" style="display:none;">Logout</a>
</nav>

<div class="container">
  
  <div id="home" class="section">
    <div class="card">
      <h2>Welcome to FinTrust</h2>
      <p>Your trusted partner in smart loan predictions. Our advanced system helps you determine loan eligibility quickly and accurately.</p>
      <h3 style="margin-top: 20px;">Features:</h3>
      <ul style="line-height: 2;">
        <li>✅ Instant Loan Eligibility Prediction</li>
        <li>✅ Secure User Authentication</li>
        <li>✅ Personalized Dashboard</li>
        <li>✅ Admin Panel for Management</li>
        <li>✅ Dark/Light Theme Toggle</li>
      </ul>
    </div>
  </div>

  <div id="login" class="section active">
    <div class="card">
      <h2>Login</h2>
      <form id="loginForm">
        <input type="email" name="email" placeholder="Email" required>
        <input type="password" name="password" placeholder="Password" required>
        <button type="submit">Login</button>
      </form>
      <p style="margin-top: 15px; text-align: center;">Don't have an account? <a href="#" onclick="showSection('register')" style="color: var(--teal);">Register here</a></p>
      <p style="margin-top: 10px; text-align: center; font-size: 0.9em; color: #888;">Admin: admin@fintrust.in / admin123</p>
    </div>
  </div>

  <div id="register" class="section">
    <div class="card">
      <h2>Register</h2>
      <form id="registerForm">
        <input type="text" name="name" placeholder="Full Name" required>
        <input type="email" name="email" placeholder="Email" required>
        <input type="password" name="password" placeholder="Password" required>
        <button type="submit">Register</button>
      </form>
      <p style="margin-top: 15px; text-align: center;">Already have an account? <a href="#" onclick="showSection('login')" style="color: var(--teal);">Login here</a></p>
    </div>
  </div>

  <div id="predict" class="section">
    <div class="card">
      <h2>Loan Prediction</h2>
      <form id="loanForm">
        <input type="text" name="applicantName" placeholder="Applicant Name" required>
        
        <div class="form-row">
          <select name="gender" required>
            <option value="">Select Gender</option>
            <option value="Male">Male</option>
            <option value="Female">Female</option>
            <option value="Other">Other</option>
          </select>
          
          <select name="married" required>
            <option value="">Marital Status</option>
            <option value="Yes">Married</option>
            <option value="No">Single</option>
          </select>
        </div>

        <div class="form-row">
          <input type="number" name="dependents" placeholder="Number of Dependents" min="0" required>
          
          <select name="education" required>
            <option value="">Education</option>
            <option value="Graduate">Graduate</option>
            <option value="Not Graduate">Not Graduate</option>
          </select>
        </div>

        <select name="selfEmployed" required>
          <option value="">Self Employed?</option>
          <option value="Yes">Yes</option>
          <option value="No">No</option>
        </select>

        <div class="form-row">
          <input type="number" name="applicantIncome" placeholder="Applicant Income (₹)" step="0.01" required>
          <input type="number" name="coapplicantIncome" placeholder="Co-applicant Income (₹)" step="0.01">
        </div>

        <div class="form-row">
          <input type="number" name="loanAmount" placeholder="Loan Amount (₹)" step="0.01" required>
          <input type="number" name="loanTerm" placeholder="Loan Term (months)" required>
        </div>

        <div class="form-row">
          <select name="creditHistory" required>
            <option value="">Credit History</option>
            <option value="Good">Good</option>
            <option value="Bad">Bad</option>
          </select>
          
          <select name="propertyArea" required>
            <option value="">Property Area</option>
            <option value="Urban">Urban</option>
            <option value="Semiurban">Semi-Urban</option>
            <option value="Rural">Rural</option>
          </select>
        </div>

        <button type="submit">Predict Loan Eligibility</button>
      </form>
      <div id="predictionResult"></div>
    </div>
  </div>

  <div id="feedback" class="section">
    <div class="card">
      <h2>Feedback</h2>
      <form id="feedbackForm">
        <input type="text" name="name" placeholder="Your Name" required>
        <textarea name="message" rows="5" placeholder="Your Feedback" required></textarea>
        <button type="submit">Submit Feedback</button>
      </form>
    </div>
  </div>

  <div id="admin" class="section">
    <div class="card">
      <h2>Admin Dashboard</h2>
      
      <h3 style="color: var(--teal); margin-top: 20px;">Registered Users</h3>
      <div style="overflow-x: auto;">
        <table id="usersTable">
          <thead>
            <tr>
              <th>ID</th>
              <th>Name</th>
              <th>Email</th>
              <th>Registered</th>
            </tr>
          </thead>
          <tbody></tbody>
        </table>
      </div>

      <h3 style="color: var(--teal); margin-top: 30px;">Feedback</h3>
      <div style="overflow-x: auto;">
        <table id="feedbackTable">
          <thead>
            <tr>
              <th>ID</th>
              <th>Name</th>
              <th>Message</th>
              <th>Date</th>
            </tr>
          </thead>
          <tbody></tbody>
        </table>
      </div>

      <h3 style="color: var(--teal); margin-top: 30px;">Loan Applications</h3>
      <div style="overflow-x: auto;">
        <table id="applicationsTable">
          <thead>
            <tr>
              <th>ID</th>
              <th>Name</th>
              <th>Loan Amount</th>
              <th>Income</th>
              <th>Result</th>
              <th>Date</th>
            </tr>
          </thead>
          <tbody></tbody>
        </table>
      </div>
    </div>
  </div>

</div>

<footer>
  <p>&copy; 2025 <span>FinTrust</span>. All Rights Reserved.</p>
  <p style="margin-top: 5px; font-size: 0.9em;">Smart Loan Prediction Portal</p>
</footer>

<div id="chatbot">💬</div>
<div id="chatWindow">
  <div id="chatHeader">
    <span>FinTrust Assistant</span>
    <button onclick="toggleChat()">✕</button>
  </div>
  <div id="chatBody">
    <p><strong>Bot:</strong> Hello! Welcome to FinTrust. How can I help you today?</p>
  </div>
  <div id="chatInputArea">
    <input type="text" id="chatInput" placeholder="Type your message...">
    <button id="sendBtn" onclick="sendMessage()">Send</button>
  </div>
</div>

<script>
// Theme Toggle
const themeToggle = document.getElementById('themeToggle');
const body = document.body;

themeToggle.addEventListener('click', () => {
  body.classList.toggle('light-theme');
  themeToggle.textContent = body.classList.contains('light-theme') ? '☀️' : '🌙';
  localStorage.setItem('theme', body.classList.contains('light-theme') ? 'light' : 'dark');
});

// Load saved theme
if (localStorage.getItem('theme') === 'light') {
  body.classList.add('light-theme');
  themeToggle.textContent = '☀️';
}

// Section Navigation
function showSection(sectionId) {
  document.querySelectorAll('.section').forEach(sec => sec.classList.remove('active'));
  document.getElementById(sectionId).classList.add('active');
  
  if (sectionId === 'admin') {
    loadAdminData();
  }
}

// AJAX Helper
function ajaxRequest(action, formData, callback) {
  fetch(`?action=${action}`, {
    method: 'POST',
    body: formData
  })
  .then(res => res.json())
  .then(callback)
  .catch(err => {
    console.error('Error:', err);
    alert('An error occurred. Please try again.');
  });
}

// Registration
document.getElementById('registerForm').addEventListener('submit', function(e) {
  e.preventDefault();
  const formData = new FormData(this);
  
  ajaxRequest('register', formData, function(data) {
    alert(data.message);
    if (data.success) {
      document.getElementById('registerForm').reset();
      showSection('login');
    }
  });
});

// Login
document.getElementById('loginForm').addEventListener('submit', function(e) {
  e.preventDefault();
  const formData = new FormData(this);
  
  ajaxRequest('login', formData, function(data) {
    alert(data.message);
    if (data.success) {
      document.getElementById('loginForm').reset();
      
      // Show navigation bar after successful login
      document.querySelector('nav').classList.add('show');
      
      if (data.role === 'admin') {
        document.getElementById('adminLink').style.display = 'inline-block';
      }
      
      document.getElementById('logoutLink').style.display = 'inline-block';
      showSection('home');
    }
  });
});

// Loan Prediction
document.getElementById('loanForm').addEventListener('submit', function(e) {
  e.preventDefault();
  const formData = new FormData(this);
  
  ajaxRequest('predictLoan', formData, function(data) {
    const resultDiv = document.getElementById('predictionResult');
    
    if (data.success) {
      const resultClass = data.prediction === 'Approved' ? 'result-approved' : 'result-rejected';
      resultDiv.innerHTML = `
        <div class="result-box ${resultClass}">
          <p>${data.message}</p>
          ${data.reason ? `<p style="font-size: 0.9em; margin-top: 10px;">Reason: ${data.reason}</p>` : ''}
        </div>
      `;
      
      if (data.prediction === 'Approved') {
        document.getElementById('loanForm').reset();
      }
    } else {
      alert(data.message);
    }
  });
});

// Feedback
document.getElementById('feedbackForm').addEventListener('submit', function(e) {
  e.preventDefault();
  const formData = new FormData(this);
  
  ajaxRequest('saveFeedback', formData, function(data) {
    alert(data.message);
    if (data.success) {
      document.getElementById('feedbackForm').reset();
    }
  });
});

// Load Admin Data
function loadAdminData() {
  fetch('?action=loadAdminData')
    .then(res => res.json())
    .then(data => {
      if (!data.success) {
        alert(data.message);
        showSection('login');
        return;
      }

      // Users Table
      const usersTable = document.querySelector('#usersTable tbody');
      usersTable.innerHTML = '';
      data.users.forEach(user => {
        usersTable.innerHTML += `
          <tr>
            <td>${user.id}</td>
            <td>${user.name}</td>
            <td>${user.email}</td>
            <td>${user.created_at}</td>
          </tr>
        `;
      });

      // Feedback Table
      const feedbackTable = document.querySelector('#feedbackTable tbody');
      feedbackTable.innerHTML = '';
      data.feedbacks.forEach(fb => {
        feedbackTable.innerHTML += `
          <tr>
            <td>${fb.id}</td>
            <td>${fb.name}</td>
            <td>${fb.message}</td>
            <td>${fb.created_at}</td>
          </tr>
        `;
      });

      // Applications Table
      const appsTable = document.querySelector('#applicationsTable tbody');
      appsTable.innerHTML = '';
      data.applications.forEach(app => {
        appsTable.innerHTML += `
          <tr>
            <td>${app.id}</td>
            <td>${app.applicant_name}</td>
            <td>₹${parseFloat(app.loan_amount).toLocaleString()}</td>
            <td>₹${parseFloat(app.applicant_income).toLocaleString()}</td>
            <td>${app.prediction_result}</td>
            <td>${app.created_at}</td>
          </tr>
        `;
      });
    })
    .catch(err => console.error('Error:', err));
}

// Logout
function logout() {
  if (confirm('Are you sure you want to logout?')) {
    fetch('?action=logout')
      .then(res => res.json())
      .then(data => {
        alert(data.message);
        document.getElementById('adminLink').style.display = 'none';
        document.getElementById('logoutLink').style.display = 'none';
        
        // Hide navigation bar after logout
        document.querySelector('nav').classList.remove('show');
        
        showSection('login');
      });
  }
}

// Chatbot
const chatbot = document.getElementById('chatbot');
const chatWindow = document.getElementById('chatWindow');
const chatBody = document.getElementById('chatBody');
const chatInput = document.getElementById('chatInput');

chatbot.addEventListener('click', toggleChat);

function toggleChat() {
  chatWindow.style.display = chatWindow.style.display === 'none' || !chatWindow.style.display ? 'flex' : 'none';
}

function sendMessage() {
  const message = chatInput.value.trim();
  if (!message) return;
  
  chatBody.innerHTML += `<p><strong>You:</strong> ${message}</p>`;
  chatInput.value = '';
  
  setTimeout(() => {
    let botResponse = 'I\'m here to help! You can register, login, or check loan eligibility.';
    
    if (message.toLowerCase().includes('loan')) {
      botResponse = 'To check loan eligibility, please login and go to the Loan Prediction section.';
    } else if (message.toLowerCase().includes('register')) {
      botResponse = 'You can register by clicking on the Register link in the navigation menu.';
    } else if (message.toLowerCase().includes('admin')) {
      botResponse = 'Admin login: admin@fintrust.in with password: admin123';
    }
    
    chatBody.innerHTML += `<p><strong>Bot:</strong> ${botResponse}</p>`;
    chatBody.scrollTop = chatBody.scrollHeight;
  }, 500);
  
  chatBody.scrollTop = chatBody.scrollHeight;
}

chatInput.addEventListener('keypress', function(e) {
  if (e.key === 'Enter') {
    sendMessage();
  }
});
</script>

</body>
</html>