<?php

declare(strict_types=1);

namespace WcMs;

final class Auth
{
    public function __construct(private Config $config)
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
    }

    public function isAuthenticated(): bool
    {
        return ($_SESSION['wc_ms_authenticated'] ?? false) === true;
    }

    public function login(string $password): bool
    {
        $hash = (string) $this->config->get('ADMIN_PASSWORD_HASH', '');
        $plainFallback = (string) $this->config->get('ADMIN_PASSWORD', '');
        $valid = $hash !== '' ? password_verify($password, $hash) : ($plainFallback !== '' && hash_equals($plainFallback, $password));

        if ($valid) {
            session_regenerate_id(true);
            $_SESSION['wc_ms_authenticated'] = true;
            $_SESSION['wc_ms_csrf'] = bin2hex(random_bytes(32));
        }

        return $valid;
    }

    public function logout(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        session_destroy();
    }

    public function csrfToken(): string
    {
        if (empty($_SESSION['wc_ms_csrf'])) {
            $_SESSION['wc_ms_csrf'] = bin2hex(random_bytes(32));
        }

        return (string) $_SESSION['wc_ms_csrf'];
    }

    public function verifyCsrf(string $token): void
    {
        if (!hash_equals($this->csrfToken(), $token)) {
            throw new \RuntimeException('Неверный CSRF токен');
        }
    }
}
