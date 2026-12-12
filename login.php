<?php

$register = $action === 'register' || field($_GET, 'mode') === 'register';
$username = strtolower(trim(field($_POST, 'username')));
$password = field($_POST, 'password');
$userId = null;

if ($action === 'register') {
    $validName = ctype_alnum(str_replace('_', 'a', $username));
    $passwordLength = strlen($password);

    if (!$validName || strlen($username) < 3 || strlen($username) > 30) {
        $error = 'В логине должно быть от 3 до 30 латинских букв, цифр или знаков подчёркивания.';
    } elseif (iconv_strlen($password, 'UTF-8') < 6) {
        $error = 'Введите пароль от 6 символов.';
    } elseif ($passwordLength > 72 || str_contains($password, "\0")) {
        $error = 'Пароль слишком длинный или содержит недопустимый символ.';
    } else {
        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        $statement = $database->prepare('
            INSERT INTO users (username, password_hash)
            VALUES (?, ?)
            ON DUPLICATE KEY UPDATE id = id
        ');
        $statement->execute([$username, $passwordHash]);

        if ($statement->rowCount() === 1) {
            $userId = (int) $database->lastInsertId();
        } else {
            $error = 'Этот логин уже занят.';
        }
    }
}

if ($action === 'login') {
    $statement = $database->prepare('SELECT id, password_hash FROM users WHERE username = ?');
    $statement->execute([$username]);
    $account = $statement->fetch();

    $validPassword = strlen($password) <= 72 && !str_contains($password, "\0");

    if ($account && $validPassword && password_verify($password, $account['password_hash'])) {
        $userId = (int) $account['id'];
    } else {
        $error = 'Неверный логин или пароль.';
    }
}

if ($userId !== null) {
    session_regenerate_id(true);
    unset($_SESSION['csrf']);
    $_SESSION['user_id'] = $userId;
    $_SESSION['username'] = $username;
    go();
}

require $projectFolder . '/header.php';
?>

<section>
  <?php if ($register): ?>
    <h2>Регистрация</h2>
  <?php else: ?>
    <h2>Вход</h2>
  <?php endif; ?>

  <?php if ($error): ?>
    <p class="error-message" role="alert"><?= html($error) ?></p>
  <?php endif; ?>

  <form method="post">
    <input type="hidden" name="csrf" value="<?= html($csrfToken) ?>">

    <label for="username">Логин</label>
    <input id="username" name="username" value="<?= html($username) ?>" autocomplete="username" required>

    <label for="password">Пароль</label>
    <?php if ($register): ?>
      <input id="password" name="password" type="password" autocomplete="new-password" required>
      <p class="hint">Логин от 3 символов. Пароль от 6 символов.</p>
      <button class="main-button" name="action" value="register">Создать аккаунт</button>
    <?php else: ?>
      <input id="password" name="password" type="password" autocomplete="current-password" required>
      <button class="main-button" name="action" value="login">Войти</button>
    <?php endif; ?>
  </form>

  <?php if ($register): ?>
    <p><a href="./">Войти</a></p>
  <?php else: ?>
    <p><a href="?mode=register">Зарегистрироваться</a></p>
  <?php endif; ?>
</section>

</main>
</body>
</html>
