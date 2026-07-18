<?php
require_once 'config/database.php';

$errors = [];
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $full_name = trim($_POST['full_name']);
    $username  = trim($_POST['username']);
    $email     = trim($_POST['email']);
    $password  = $_POST['password'];
    $confirm   = $_POST['confirm_password'];
    $role      = $_POST['role'];
    $phone     = trim($_POST['phone']);
    $location  = trim($_POST['location']);

    if (empty($full_name)) $errors[] = 'Full name is required.';
    if (empty($username))  $errors[] = 'Username is required.';
    if (!empty($username) && !preg_match('/^[a-zA-Z0-9_]{3,20}$/', $username))
        $errors[] = 'Username must be 3-20 characters: letters, numbers, underscores only.';
    if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL))
        $errors[] = 'Valid email is required.';
    if (strlen($password) < 6) $errors[] = 'Password must be at least 6 characters.';
    if ($password !== $confirm) $errors[] = 'Passwords do not match.';
    if (!in_array($role, ['citizen','chw','admin'])) $errors[] = 'Invalid role.';

    if (empty($errors)) {
        // Check username and email separately so the user knows exactly which one is taken
        $stmt = $conn->prepare("SELECT username, email FROM users WHERE username=? OR email=?");
        $stmt->bind_param("ss", $username, $email);
        $stmt->execute();
        $result = $stmt->get_result();

        $username_taken = false;
        $email_taken = false;

        while ($row = $result->fetch_assoc()) {
            if (strcasecmp($row['username'], $username) === 0) {
                $username_taken = true;
            }
            if (strcasecmp($row['email'], $email) === 0) {
                $email_taken = true;
            }
        }

        if ($username_taken) {
            $errors[] = 'That username is already taken. Please choose another.';
        }
        if ($email_taken) {
            $errors[] = 'An account with that email already exists.';
        }

        if (empty($errors)) {
            $hashed = password_hash($password, PASSWORD_DEFAULT);
            $ins = $conn->prepare(
                "INSERT INTO users (full_name, username, email, password, role, phone, location)
                 VALUES (?, ?, ?, ?, ?, ?, ?)"
            );
            $ins->bind_param("sssssss",
                $full_name, $username, $email,
                $hashed, $role, $phone, $location
            );
            try {
                if ($ins->execute()) {
                    $success = 'Account created! <a href="login.php">Login here</a>.';
                } else {
                    $errors[] = 'Registration failed. Try again.';
                }
            } catch (mysqli_sql_exception $e) {
                // Safety net: catches the rare case where two people submit
                // the same username/email at the exact same moment (race condition)
                // — only works if the DB column has a UNIQUE constraint (see note below)
                if (strpos($e->getMessage(), 'username') !== false) {
                    $errors[] = 'That username was just taken. Please choose another.';
                } elseif (strpos($e->getMessage(), 'email') !== false) {
                    $errors[] = 'An account with that email already exists.';
                } else {
                    $errors[] = 'Registration failed. Try again.';
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Register — AfyaLink</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
  body { background:#f4f9f4; }
  .card { border:none; border-radius:12px; box-shadow:0 2px 16px rgba(0,0,0,.08); }
  .btn-primary { background:#1D9E75; border-color:#1D9E75; }
  .btn-primary:hover { background:#0F6E56; border-color:#0F6E56; }
  .brand { color:#1D9E75; font-weight:700; letter-spacing:1px; }
  .form-text-hint { font-size: 0.8rem; color: #6c757d; }
</style>
</head>
<body>
<div class="container py-5">
  <div class="row justify-content-center">
    <div class="col-md-7">
      <div class="text-center mb-4">
        <h2 class="brand">AfyaLink</h2>
        <p class="text-muted">Community Health Awareness System</p>
      </div>
      <div class="card p-4">
        <h5 class="mb-3">Create Account</h5>

        <?php if ($success): ?>
          <div class="alert alert-success"><?= $success ?></div>
        <?php endif; ?>
        <?php if ($errors): ?>
          <div class="alert alert-danger">
            <?php foreach($errors as $e): ?>
              <div><?= htmlspecialchars($e) ?></div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

        <form method="POST" action="" id="registerForm">
          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label">Full name</label>
              <input type="text" name="full_name" class="form-control"
                     value="<?= htmlspecialchars($_POST['full_name'] ?? '') ?>" required>
            </div>
            <div class="col-md-6">
              <label class="form-label">Username</label>
              <input type="text" name="username" id="username" class="form-control"
                     value="<?= htmlspecialchars($_POST['username'] ?? '') ?>"
                     pattern="[a-zA-Z0-9_]{3,20}" required>
              <div class="form-text-hint">3-20 characters, letters/numbers/underscore only</div>
              <div id="usernameStatus" class="form-text-hint"></div>
            </div>
            <div class="col-md-6">
              <label class="form-label">Email address</label>
              <input type="email" name="email" class="form-control"
                     value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" required>
            </div>
            <div class="col-md-6">
              <label class="form-label">Phone number</label>
              <input type="text" name="phone" class="form-control"
                     value="<?= htmlspecialchars($_POST['phone'] ?? '') ?>">
            </div>
            <div class="col-md-6">
              <label class="form-label">Password</label>
              <input type="password" name="password" class="form-control" required>
            </div>
            <div class="col-md-6">
              <label class="form-label">Confirm password</label>
              <input type="password" name="confirm_password" class="form-control" required>
            </div>
            <div class="col-md-6">
              <label class="form-label">Role</label>
              <select name="role" class="form-select" required>
                <option value="citizen" <?= ($_POST['role']??'')==='citizen'?'selected':'' ?>>Citizen</option>
                <option value="chw"     <?= ($_POST['role']??'')==='chw'?'selected':'' ?>>Community Health Worker</option>
                <option value="admin"   <?= ($_POST['role']??'')==='admin'?'selected':'' ?>>Administrator</option>
              </select>
            </div>
            <div class="col-md-6">
              <label class="form-label">Location (ward/district)</label>
              <input type="text" name="location" class="form-control"
                     value="<?= htmlspecialchars($_POST['location'] ?? '') ?>">
            </div>
            <div class="col-12">
              <button type="submit" class="btn btn-primary w-100">Register</button>
            </div>
          </div>
        </form>
        <p class="text-center mt-3 mb-0 text-muted small">
          Already have an account? <a href="login.php">Login</a>
        </p>
      </div>
    </div>
  </div>
</div>

<script>
// Optional: live username availability check (calls check_username.php)
// Remove this block if you don't want to build the AJAX endpoint yet.
const usernameInput = document.getElementById('username');
const usernameStatus = document.getElementById('usernameStatus');
let debounceTimer;

usernameInput.addEventListener('input', () => {
  clearTimeout(debounceTimer);
  const value = usernameInput.value.trim();
  if (value.length < 3) {
    usernameStatus.textContent = '';
    return;
  }
  debounceTimer = setTimeout(() => {
    fetch('check_username.php?username=' + encodeURIComponent(value))
      .then(res => res.json())
      .then(data => {
        if (data.taken) {
          usernameStatus.textContent = '✗ Username already taken';
          usernameStatus.style.color = '#dc3545';
        } else {
          usernameStatus.textContent = '✓ Username available';
          usernameStatus.style.color = '#198754';
        }
      })
      .catch(() => { usernameStatus.textContent = ''; });
  }, 400);
});
</script>

</body>
</html>