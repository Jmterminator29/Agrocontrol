<?php if(!defined('AGROCONTROL_VIEW')){http_response_code(404);exit;} ?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="theme-color" content="#225c46">
    <title>Iniciar sesión | AgroControl</title>
    <link rel="icon" href="assets/favicon.ico" sizes="any">
    <link rel="apple-touch-icon" href="assets/favicon-192.png">
    <link rel="stylesheet" href="assets/login.css?v=2.1">
</head>
<body class="login-page">
    <main class="login-card" aria-labelledby="login-title">
        <img class="login-logo" src="assets/logo.png" alt="AgroControl" width="260" height="87">
        <h1 id="login-title">Iniciar sesión</h1>
        <?php if($login_error): ?>
            <div class="login-error" role="alert"><?=e($login_error)?></div>
        <?php endif; ?>
        <form method="post" action="index.php" class="login-form">
            <?=token()?>
            <div class="login-field">
                <label for="login-user">Usuario</label>
                <input id="login-user" name="username" autocomplete="username" required autofocus maxlength="60">
            </div>
            <div class="login-field">
                <label for="login-password">Contraseña</label>
                <div class="password-wrap">
                    <input id="login-password" name="password" type="password" autocomplete="current-password" required maxlength="72">
                    <button type="button" class="password-toggle" data-password-toggle aria-label="Mostrar contraseña" aria-pressed="false">
                        <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6S2 12 2 12Z"/><circle cx="12" cy="12" r="2.5"/>
                        </svg>
                    </button>
                </div>
            </div>
            <button type="submit" class="login-submit">Ingresar</button>
        </form>
        <footer class="login-footer">AgroControl &middot; <?=e(date('Y'))?></footer>
    </main>
    <script src="assets/app.js?v=2.2" defer></script>
</body>
</html>
