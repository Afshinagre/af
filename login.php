<?php
require_once 'config/database.php';

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = trim($_POST['email']);
    $password = $_POST['password'];

    if (empty($email) || empty($password)) {
        $error = 'Email and password are required.';
    } else {
        $stmt = $conn->prepare(
            "SELECT id, full_name, password, role FROM users WHERE email = ?"
        );
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $stmt->bind_result($id, $full_name, $hashed, $role);
        $stmt->fetch();

        if ($id && password_verify($password, $hashed)) {
            $_SESSION['user_id']   = $id;
            $_SESSION['full_name'] = $full_name;
            $_SESSION['role']      = $role;

            switch ($role) {
                case 'admin':   header("Location: admin/dashboard.php");   break;
                case 'chw':     header("Location: chw/dashboard.php");     break;
                default:        header("Location: citizen/dashboard.php"); break;
            }
            exit;
        } else {
            $error = 'Invalid email or password.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Login — AfyaLink</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
  body { background:#f4f9f4; }
  .card { border:none; border-radius:12px; box-shadow:0 2px 16px rgba(0,0,0,.08); }
  .btn-primary { background:#1D9E75; border-color:#1D9E75; }
  .btn-primary:hover { background:#0F6E56; border-color:#0F6E56; }
  .brand { color:#1D9E75; font-weight:700; letter-spacing:1px; }
</style>
</head>
<body>
<div class="container py-5">
  <div class="row justify-content-center">
    <div class="col-md-5">
      <div class="text-center mb-4">
        <h2 class="brand">AfyaLink</h2>
        <p class="text-muted">Community Health Awareness System</p>
      </div>
      <div class="card p-4">
        <h5 class="mb-3">Sign In</h5>

        <?php if ($error): ?>
          <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <form method="POST" action="">
          <div class="mb-3">
            <label class="form-label">Email address</label>
            <input type="email" name="email" class="form-control"
                   value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" required autofocus>
          </div>
          <div class="mb-3">
            <label class="form-label">Password</label>
            <input type="password" name="password" class="form-control" required>
          </div>
          <button type="submit" class="btn btn-primary w-100">Login</button>
        </form>
        <p class="text-center mt-3 mb-0 text-muted small">
          No account? <a href="register.php">Register here</a>
        </p>
      </div>
    </div>
  </div>
</div>
</body>
</html>