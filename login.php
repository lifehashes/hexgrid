<?php
require_once __DIR__ . '/php/hxgrd_auth.php';
$candidateReturn = $_GET['return'] ?? $_SESSION['hxgrd_return_to'] ?? '../index.php';
if ($candidateReturn === '../hexgrid.php' || $candidateReturn === 'hexgrid.php') {
    $candidateReturn = '../index.php';
}
$returnTarget = hxgrd_sanitize_return_path($candidateReturn, '../index.php');
$authError = $_SESSION['auth_error'] ?? null;
unset($_SESSION['auth_error']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <title>ChronoHex // Operator Login</title>
  <link rel="stylesheet" href="styles.css">
</head>
<body>
  <form action="php/hxgrd_auth.php" method="POST">
    <input type="hidden" name="return" value="<?php echo htmlspecialchars($returnTarget, ENT_QUOTES); ?>">
    <?php if ($authError): ?>
      <p><?php echo htmlspecialchars($authError, ENT_QUOTES); ?></p>
    <?php endif; ?>
    <input type="text" name="identifier" placeholder="Operator ID or Email" required>
    <input type="password" name="password" placeholder="Passkey" required>
    <button type="submit">AUTHENTICATE</button>
  </form>
</body>
</html>