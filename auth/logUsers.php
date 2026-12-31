<?php
session_start();
include(__DIR__ . '/../connection/connection.php');
header('Content-Type: application/json');

const LOGIN_MAX_FAILURES = 5;
const LOGIN_WINDOW_MINUTES = 15;

// Sign-in form protection (CSRF): the sign-in page asks for a token (GET ?csrf=1) and sends it back with both steps,
// so another website cannot sign a visitor in under someone else's account. Same session key as the portal's
// csrf_token() (includes/auth.php), so the token carries on after sign-in.
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && isset($_GET['csrf'])) {
    header('Cache-Control: no-store');
    echo json_encode(['csrf' => $_SESSION['csrf_token']]);
    exit;
}
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && in_array($_POST['task'] ?? '', ['checkUser', 'logUsers'], true)
    && !hash_equals((string) $_SESSION['csrf_token'], (string) ($_POST['csrf_token'] ?? ''))) {
    http_response_code(403);
    echo json_encode(['status' => 'expired', 'message' => 'This page was open too long. Please try again.', 'csrf' => $_SESSION['csrf_token']]);
    exit;
}

// Step 1 of the two-step sign-in (index.html): is there an active account with this username? Answers only
// found / not found, never names or other details, and allows 15 checks per 10 minutes per browser session so the
// step cannot be used to test a list of usernames quickly.
if (isset($_POST['task']) && $_POST['task'] === 'checkUser') {
    $username = trim((string) ($_POST['username'] ?? ''));
    $window = $_SESSION['np_user_checks'] ?? ['n' => 0, 'since' => time()];
    if (time() - $window['since'] > 600) {
        $window = ['n' => 0, 'since' => time()];
    }
    if ($window['n'] >= 15) {
        echo json_encode(['status' => 'error', 'message' => 'Too many attempts. Please wait a few minutes and try again.']);
        exit;
    }
    $window['n']++;
    $_SESSION['np_user_checks'] = $window;

    if ($username === '' || mb_strlen($username) > 100) {
        echo json_encode(['status' => 'error', 'message' => 'Enter your username.']);
        exit;
    }
    try {
        $stmt = $pdo->prepare("SELECT 1 FROM staff WHERE username = :username AND status = 'ACTIVE' LIMIT 1");
        $stmt->execute([':username' => $username]);
        if ($stmt->fetchColumn()) {
            echo json_encode(['status' => 'found']);
        } else {
            echo json_encode(['status' => 'error', 'message' => "We couldn't find an active account with that username."]);
        }
    } catch (Exception $e) {
        echo json_encode(['status' => 'error', 'message' => 'Server error occurred.']);
    }
    exit;
}

if (isset($_POST['task']) && $_POST['task'] == 'logUsers') {

    $username = is_string($_POST['username'] ?? null) ? trim($_POST['username']) : '';
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';

    try {

        // Sign-in lock: 5 wrong passwords for a username from one address within 15 minutes. The attempt is saved before
        // the password is checked, so requests sent at the same moment cannot get past the limit.
        $attemptKey = [mb_substr($username, 0, 64), (string) ($_SERVER['REMOTE_ADDR'] ?? '')];
        $pdo->exec('DELETE FROM login_attempts WHERE attempted_at < NOW() - INTERVAL ' . LOGIN_WINDOW_MINUTES . ' MINUTE');
        $pdo->prepare('INSERT INTO login_attempts (username, ip, attempted_at) VALUES (?, ?, NOW())')->execute($attemptKey);
        $attemptId = (int) $pdo->lastInsertId();
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM login_attempts WHERE username = ? AND ip = ? AND id < ?');
        $stmt->execute([...$attemptKey, $attemptId]);
        if ((int) $stmt->fetchColumn() >= LOGIN_MAX_FAILURES) {
            // Tries made while locked are not kept, so they do not extend the lock.
            $pdo->prepare('DELETE FROM login_attempts WHERE id = ?')->execute([$attemptId]);
            http_response_code(429);
            echo json_encode(['status' => 'error', 'message' => 'Too many failed sign-ins. Please try again in ' . LOGIN_WINDOW_MINUTES . ' minutes.']);
            exit;
        }

        $stmt = $pdo->prepare("
            SELECT s.staffID, s.username, s.passcode, s.branchID, s.rank, b.closure_status
            FROM staff s
            LEFT JOIN branch b ON b.branchID = s.branchID
            WHERE s.username = :username
              AND s.status = 'ACTIVE'
            LIMIT 1
        ");

        $stmt->bindParam(':username', $username, PDO::PARAM_STR);
        $stmt->execute();

        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user && password_verify($password, (string) $user['passcode'])) {
            $pdo->prepare('DELETE FROM login_attempts WHERE username = ? AND ip = ?')->execute($attemptKey);

            if ($user['rank'] == 1 || in_array((int) ($user['closure_status'] ?? 0), [1, 5], true)) {
                session_regenerate_id(true);

                $_SESSION['username'] = $user['username'];
                $_SESSION['staffID'] = $user['staffID'];
                $_SESSION['branchID'] = $user['branchID'];
                $_SESSION['LAST_ACTIVITY'] = time();
                unset($_SESSION['landing_page'], $_SESSION['landing_flash']);

                echo json_encode([
                    "status" => "success",
                    "message" => "Login successful"
                ]);

            } else {

                echo json_encode([
                    "status" => "error",
                    "message" => "Your branch is closed by the administrator."
                ]);

            }

        } else {

            echo json_encode([
                "status" => "error",
                "message" => "Incorrect username or password."
            ]);

        }

    } catch (Exception $e) {

        echo json_encode([
            "status" => "error",
            "message" => "Server error occurred."
        ]);

    }

}
