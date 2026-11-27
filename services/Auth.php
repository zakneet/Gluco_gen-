<?php
declare(strict_types=1);

namespace GlucoGen\Services;

final class Auth
{
    private static ?array $cache = null;

    public static function attempt(string $email, string $password): array
    {
        $email = mb_strtolower(trim($email));
        // Basic brute force throttle per session
        $_SESSION['login_fail'] = $_SESSION['login_fail'] ?? ['n' => 0, 't' => time()];
        if ($_SESSION['login_fail']['n'] >= 5 && time() - $_SESSION['login_fail']['t'] < 300) {
            return [false, 'Trop de tentatives. Patientez quelques minutes avant de réessayer.'];
        }
        $user = Database::one('SELECT * FROM users WHERE email = ?', [$email]);
        if (!$user || !password_verify($password, $user['password_hash'])) {
            $_SESSION['login_fail'] = ['n' => $_SESSION['login_fail']['n'] + 1, 't' => time()];
            ActivityLog::record('connexion_echec', 'user', $user['id'] ?? null, ['email_domaine' => substr(strrchr($email, '@') ?: '', 1)]);
            return [false, 'Adresse e-mail ou mot de passe incorrect.'];
        }
        if ($user['status'] !== 'active') {
            return [false, 'Ce compte est désactivé. Contactez l’administrateur de la plateforme.'];
        }
        if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
            Database::exec('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $user['id']]);
        }
        session_regenerate_id(true);
        $_SESSION['uid'] = (int) $user['id'];
        $_SESSION['role'] = $user['role'];
        unset($_SESSION['login_fail'], $_SESSION['csrf']);
        Database::exec('UPDATE users SET last_login_at = NOW() WHERE id = ?', [$user['id']]);
        self::$cache = null;
        ActivityLog::record('connexion', 'user', (int) $user['id']);
        return [true, null];
    }

    public static function logout(): void
    {
        if (!empty($_SESSION['uid'])) {
            ActivityLog::record('deconnexion', 'user', (int) $_SESSION['uid']);
        }
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
        }
        session_destroy();
    }

    public static function user(): ?array
    {
        if (empty($_SESSION['uid'])) {
            return null;
        }
        if (self::$cache === null) {
            $u = Database::one('SELECT id, email, role, first_name, last_name, phone, status, created_at FROM users WHERE id = ?', [$_SESSION['uid']]);
            if (!$u || $u['status'] !== 'active') {
                $_SESSION = [];
                return null;
            }
            $u['id'] = (int) $u['id'];
            if ($u['role'] === 'doctor') {
                $u['doctor_id'] = (int) Database::value('SELECT id FROM doctors WHERE user_id = ?', [$u['id']]);
            }
            if ($u['role'] === 'patient') {
                $u['patient_id'] = (int) Database::value('SELECT id FROM patients WHERE user_id = ?', [$u['id']]);
            }
            self::$cache = $u;
        }
        return self::$cache;
    }

    /** Ensure a logged in user with one of the given roles. Returns the user. */
    public static function require(string ...$roles): array
    {
        $u = self::user();
        if (!$u) {
            if (is_api_request()) {
                json_response(['ok' => false, 'error' => 'Authentification requise.'], 401);
            }
            flash('info', 'Connectez-vous pour accéder à votre espace.');
            redirect('login.php');
        }
        if ($roles && !in_array($u['role'], $roles, true)) {
            abort_forbidden();
        }
        return $u;
    }

    public static function homeFor(string $role): string
    {
        return match ($role) {
            'doctor' => 'doctor/dashboard.php',
            'admin' => 'admin/dashboard.php',
            default => 'patient/dashboard.php',
        };
    }

    public static function validatePassword(string $pwd): ?string
    {
        if (mb_strlen($pwd) < 10) return 'Le mot de passe doit contenir au moins 10 caractères.';
        if (!preg_match('/[A-Z]/', $pwd) || !preg_match('/[a-z]/', $pwd) || !preg_match('/\d/', $pwd)) {
            return 'Le mot de passe doit contenir une majuscule, une minuscule et un chiffre.';
        }
        return null;
    }
}
