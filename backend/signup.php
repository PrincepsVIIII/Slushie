<?php
/**
 * ============================================================================
 * User Account Creation & Validation (backend/signup.php)
 * ============================================================================
 * 
 * Pure backend PHP script that handles user registration, validation, and
 * session management.
 * 
 * CORE SECURITY & ARCHITECTURAL PRINCIPLES DEMONSTRATED:
 * 1. Session & State Management: Uses PHP sessions and sets PHPSESSID cookie.
 * 2. Password Hashing: Bcrypt hashing via password_hash() ($2y$, 60+ chars).
 * 3. SQL Injection Prevention: Exclusively uses PDO Prepared Statements.
 * 4. Case-Insensitive Duplicate Detection: LOWER(TRIM(username)) normalization.
 * 5. Server-Side Validation: Never trusts frontend; validates length and matching.
 * 6. Data Integrity: Strict transactional logic prevents partial/empty DB rows.
 */

// ----------------------------------------------------------------------------
// 1. Session Initialization & State Check
// ----------------------------------------------------------------------------
// WHY START SESSION HERE?
// PHP sessions rely on a unique identifier stored in a cookie called "PHPSESSID".
// Calling session_start() instructs PHP to either create a new session ID and
// send the Set-Cookie: PHPSESSID header, or resume an existing session.
if (session_status() === PHP_SESSION_NONE) {
    // Fall back to system temporary directory if default session save path is not writable
    $savePath = session_save_path();
    if (empty($savePath) || !@is_dir($savePath) || !@is_writable($savePath)) {
        $tempDir = sys_get_temp_dir();
        if (@is_dir($tempDir) && @is_writable($tempDir)) {
            @session_save_path($tempDir);
        }
    }
    session_start();
}

// WHY CHECK IF THE USER IS ALREADY SIGNED IN?
// If a user has already authenticated, allowing them to access or resubmit the
// signup endpoint creates state confusion and security ambiguity. We immediately
// redirect authenticated users to the Overview page or inform them of their status.
if (!empty($_SESSION['user_id']) || !empty($_SESSION['username'])) {
    if (!headers_sent()) {
        header("Location: overview.php");
    }
    echo "You are already signed in.";
    exit();
}

// ----------------------------------------------------------------------------
// 2. Database Connection
// ----------------------------------------------------------------------------
// We require the PDO database connection helper. If $pdo was already initialized
// in the calling scope (such as in an automated test harness), we reuse it.
if (!isset($pdo) || !($pdo instanceof PDO)) {
    $pdo = require __DIR__ . '/db.php';
}

// Initialize error and state variables
$errorMessage = '';
$error = '';

// Determine request method (defaults to GET if not set in CLI)
$requestMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';

// ----------------------------------------------------------------------------
// 3. Process Account Creation Request (POST or populated $_POST)
// ----------------------------------------------------------------------------
if ($requestMethod === 'POST' || !empty($_POST)) {

    // SUPPORT FOR JSON PAYLOADS:
    // If the request was sent as application/json (e.g. from an API call, modern
    // frontend fetch request, or test runner), read and decode the raw input.
    if (empty($_POST)) {
        $rawInput = file_get_contents('php://input');
        if (!empty($rawInput)) {
            $jsonData = json_decode($rawInput, true);
            if (is_array($jsonData)) {
                $_POST = $jsonData;
            }
        }
    }

    // ------------------------------------------------------------------------
    // Step 3A: Retrieve Inputs
    // ------------------------------------------------------------------------
    // Safely extract user inputs using null-coalescing operators.
    // Check common confirmation field names to maintain broad compatibility.
    $rawUsername = $_POST['username'] ?? $_POST['user'] ?? '';
    $password = $_POST['password'] ?? $_POST['pass'] ?? '';
    $confirmPassword = $_POST['confirm_password'] 
        ?? $_POST['confirmPassword'] 
        ?? $_POST['password_confirm'] 
        ?? $_POST['cpassword'] 
        ?? '';

    // ------------------------------------------------------------------------
    // Step 3B: Username Normalization (LOWER & TRIM)
    // ------------------------------------------------------------------------
    // WHY LOWER AND TRIM?
    // Users might enter usernames with leading/trailing spaces (e.g., " signupdev ")
    // or different casing (e.g., "SIGNUPDEV" vs "signupdev").
    // Normalizing the input with trim() and strtolower() before querying the database
    // ensures case-insensitive and whitespace-padded duplicates are caught.
    $formattedUsername = strtolower(trim($rawUsername));

    // ------------------------------------------------------------------------
    // Step 3C: Backend Input Validation
    // ------------------------------------------------------------------------
    // WHY NEVER TRUST FRONTEND VALIDATION?
    // Client-side HTML5 attributes and JavaScript checks can be effortlessly
    // bypassed using developer tools, Postman, or curl. The server MUST independently
    // validate all input rules to maintain data integrity.
    $minPasswordLength = 8;

    if ($formattedUsername === '') {
        $errorMessage = "Username is required.";
    } elseif ($password === '') {
        $errorMessage = "Password is required.";
    } elseif ($confirmPassword === '') {
        $errorMessage = "Please confirm your password.";
    } elseif (strlen($password) < $minPasswordLength) {
        // Enforce strong minimum password length requirement
        $errorMessage = "Password must be at least {$minPasswordLength} characters long.";
    } elseif ($password !== $confirmPassword) {
        // Enforce password confirmation match
        $errorMessage = "Passwords do not match.";
    } else {
        // --------------------------------------------------------------------
        // Step 3D: Duplicate Username Check with Prepared Statements
        // --------------------------------------------------------------------
        // WHY USE PREPARED STATEMENTS?
        // Prepared statements separate the SQL command structure from user data.
        // Even if a malicious user inputs "x'); DROP TABLE users; --", the database
        // treats the input solely as a literal string value, preventing SQL injection.
        //
        // In the SQL query below, LOWER(TRIM(username)) ensures that even if existing
        // rows in the database have mixed casing or spaces, the check accurately catches them.
        $duplicateQuery = "SELECT id FROM users WHERE LOWER(TRIM(username)) = :username LIMIT 1";
        $duplicateStmt = $pdo->prepare($duplicateQuery);
        $duplicateStmt->execute([':username' => $formattedUsername]);
        $existingUser = $duplicateStmt->fetch();

        if ($existingUser) {
            // EXACT ERROR MESSAGE REQUIRED BY SPECIFICATION:
            $errorMessage = "That username is already taken.";
        } else {
            // ----------------------------------------------------------------
            // Step 3E: Secure Password Hashing
            // ----------------------------------------------------------------
            // WHY NEVER STORE PLAIN TEXT PASSWORDS?
            // If the database is compromised, plaintext passwords expose users across
            // all services where they reuse passwords.
            //
            // WHY password_hash() WITH BCRYPT?
            // password_hash($password, PASSWORD_BCRYPT) creates a 60-character hash
            // beginning with "$2y$". It automatically generates a cryptographically secure
            // random salt and applies an adaptive work factor (key stretching), making
            // rainbow table attacks and brute force cracking virtually impossible.
            $hashedPassword = password_hash($password, PASSWORD_BCRYPT);

            // ----------------------------------------------------------------
            // Step 3F: Safe Insertion into Database
            // ----------------------------------------------------------------
            // Using prepared statements for the insert operation ensures total
            // immunity against SQL injection during account creation.
            $insertQuery = "INSERT INTO users (username, password) VALUES (:username, :password)";
            $insertStmt = $pdo->prepare($insertQuery);
            $insertStmt->execute([
                ':username' => $formattedUsername,
                ':password' => $hashedPassword,
            ]);

            // Retrieve the auto-generated primary key ID for this new user
            $newUserId = $pdo->lastInsertId();

            // ----------------------------------------------------------------
            // Step 3G: Session & Security Verification (Auto-Login)
            // ----------------------------------------------------------------
            // WHY REGENERATE SESSION ID?
            // session_regenerate_id(true) issues a brand new PHPSESSID cookie and
            // deletes the old session file. This prevents "Session Fixation" attacks,
            // where an attacker attempts to force a known session ID onto the user.
            if (session_status() === PHP_SESSION_NONE) {
                $savePath = session_save_path();
                if (empty($savePath) || !@is_dir($savePath) || !@is_writable($savePath)) {
                    $tempDir = sys_get_temp_dir();
                    if (@is_dir($tempDir) && @is_writable($tempDir)) {
                        @session_save_path($tempDir);
                    }
                }
                session_start();
            }
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_regenerate_id(true);
            }

            // Store user identity in session storage to log the user in immediately
            $_SESSION['user_id'] = $newUserId;
            $_SESSION['username'] = $formattedUsername;

            // Check if the client expects a JSON response
            $isJson = (
                (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false) ||
                (isset($_SERVER['CONTENT_TYPE']) && strpos($_SERVER['CONTENT_TYPE'], 'application/json') !== false)
            );

            if ($isJson) {
                header('Content-Type: application/json');
                echo json_encode([
                    'success'  => true,
                    'redirect' => 'overview.php',
                    'user_id'  => $newUserId,
                    'username' => $formattedUsername,
                ]);
                exit();
            }

            // Redirect successful signups directly to the Overview page
            // without requiring a separate login step.
            if (!headers_sent()) {
                header("Location: overview.php");
            }
            echo "Redirecting to overview.php";
            exit();
        }
    }

    // ------------------------------------------------------------------------
    // Step 3H: Failed Signup Handling (Data Integrity Safeguard)
    // ------------------------------------------------------------------------
    // If validation failed or duplicate username was found:
    // Notice that NO INSERT query was executed above. This guarantees that failed
    // signups (such as empty inputs or mismatched passwords) do NOT insert
    // partial, malformed, or empty rows into the database.
    $error = $errorMessage;

    // Check if the client requested JSON response
    $isJson = (
        (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false) ||
        (isset($_SERVER['CONTENT_TYPE']) && strpos($_SERVER['CONTENT_TYPE'], 'application/json') !== false)
    );

    if ($isJson) {
        http_response_code(400);
        header('Content-Type: application/json');
        echo json_encode([
            'success' => false,
            'error'   => $errorMessage,
        ]);
        exit();
    }

    // Return pure backend plain text error message
    http_response_code(400);
    echo $errorMessage;
    exit();
}

// ----------------------------------------------------------------------------
// 4. Default Response for Non-POST Requests (Pure Backend)
// ----------------------------------------------------------------------------
echo "Backend signup endpoint. Submit a POST request with username, password, and confirm_password to register.";
