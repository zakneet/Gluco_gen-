<?php
declare(strict_types=1);

use GlucoGen\Services\Database;
use GlucoGen\Services\Auth;

function config(string $path, $default = null)
{
    $node = $GLOBALS['gg_config'];
    foreach (explode('.', $path) as $key) {
        if (!is_array($node) || !array_key_exists($key, $node)) {
            return $default;
        }
        $node = $node[$key];
    }
    return $node;
}

function db(): PDO
{
    return Database::pdo();
}

function e($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Application base path, e.g. "/glucogen" or "" */
function base_path(): string
{
    static $base = null;
    if ($base !== null) {
        return $base;
    }
    $configured = config('app.base_url');
    if ($configured !== null) {
        return $base = rtrim((string) $configured, '/');
    }
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/index.php');
    $up = static fn(string $p): string => rtrim(str_replace('\\', '/', dirname($p)), '/');
    $dir = $up($script);
    $sections = ['patient', 'doctor', 'admin', 'api', 'genomic', 'telemedicine', 'notifications', 'reports', 'appointments', 'database'];
    if (in_array(basename($dir), $sections, true)) {
        $dir = $up($dir);
    }
    return $base = ($dir === '.' ? '' : $dir);
}

function url(string $path = ''): string
{
    return base_path() . '/' . ltrim($path, '/');
}

function asset(string $path): string
{
    $file = GG_ROOT . '/assets/' . ltrim($path, '/');
    $v = is_file($file) ? (string) filemtime($file) : '1';
    return url('assets/' . ltrim($path, '/')) . '?v=' . $v;
}

function redirect(string $path): never
{
    header('Location: ' . (preg_match('#^https?://#', $path) ? $path : url($path)));
    exit;
}

function is_api_request(): bool
{
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    return str_contains($script, '/api/');
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function take_flashes(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $sent = $_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!is_string($sent) || empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $sent)) {
        if (is_api_request()) {
            json_response(['ok' => false, 'error' => 'Jeton de sécurité invalide. Rechargez la page.'], 403);
        }
        render_error_page(403, 'Session expirée', 'Le jeton de sécurité du formulaire est invalide ou a expiré. Rechargez la page puis recommencez.');
    }
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function input(string $key, $default = null)
{
    $v = $_POST[$key] ?? $_GET[$key] ?? $default;
    return is_string($v) ? trim($v) : $v;
}

function input_int(string $key, int $default = 0): int
{
    $v = $_POST[$key] ?? $_GET[$key] ?? null;
    return (is_string($v) && preg_match('/^\d{1,10}$/', $v)) ? (int) $v : $default;
}

function input_float(string $key): ?float
{
    $v = $_POST[$key] ?? null;
    if (!is_string($v) || trim($v) === '') {
        return null;
    }
    $v = str_replace(',', '.', trim($v));
    return is_numeric($v) ? (float) $v : null;
}

function json_response(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function render_error_page(int $code, string $title, string $message, ?string $debug = null): never
{
    if (!headers_sent()) {
        http_response_code($code);
    }
    $home = url('index.php');
    $css = asset('css/app.css');
    echo '<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<title>' . e($title) . ' | GlucoGen</title><link rel="stylesheet" href="' . e($css) . '"></head><body class="gg-error-body">'
        . '<main class="gg-error"><img src="' . e(url('assets/images/logo-mark.svg')) . '" alt="" width="64" height="64">'
        . '<p class="gg-error-code">Erreur ' . $code . '</p><h1>' . e($title) . '</h1><p>' . e($message) . '</p>'
        . ($debug ? '<pre class="gg-error-debug">' . e($debug) . '</pre>' : '')
        . '<a class="btn btn-gg-primary" href="' . e($home) . '">Retour à l’accueil</a></main></body></html>';
    exit;
}

function abort_forbidden(): never
{
    if (is_api_request()) {
        json_response(['ok' => false, 'error' => 'Accès refusé.'], 403);
    }
    render_error_page(403, 'Accès refusé', 'Vous n’avez pas l’autorisation de consulter cette ressource.');
}

function abort_not_found(): never
{
    if (is_api_request()) {
        json_response(['ok' => false, 'error' => 'Ressource introuvable.'], 404);
    }
    render_error_page(404, 'Page introuvable', 'La ressource demandée n’existe pas ou n’est plus disponible.');
}

function current_user(): ?array
{
    return Auth::user();
}

/* ---------- French formatting ---------- */

function fr_months(): array
{
    return ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
}

function fr_date(?string $dt, bool $withTime = false): string
{
    if (!$dt) {
        return 'Non renseigné';
    }
    $ts = strtotime($dt);
    if ($ts === false) {
        return e($dt);
    }
    $days = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
    $s = $days[(int) date('w', $ts)] . ' ' . date('j', $ts) . ' ' . fr_months()[(int) date('n', $ts) - 1] . ' ' . date('Y', $ts);
    return $withTime ? $s . ' à ' . date('H:i', $ts) : $s;
}

function fr_short_date(?string $dt, bool $withTime = false): string
{
    if (!$dt) {
        return 'Non renseigné';
    }
    $ts = strtotime($dt);
    return $ts === false ? '' : date($withTime ? 'd/m/Y H:i' : 'd/m/Y', $ts);
}

function time_ago(string $dt): string
{
    $diff = time() - strtotime($dt);
    if ($diff < 60) return 'à l’instant';
    if ($diff < 3600) return 'il y a ' . intdiv($diff, 60) . ' min';
    if ($diff < 86400) return 'il y a ' . intdiv($diff, 3600) . ' h';
    if ($diff < 86400 * 30) return 'il y a ' . intdiv($diff, 86400) . ' j';
    return fr_short_date($dt);
}

function age_from(?string $birth): ?int
{
    if (!$birth) return null;
    return (int) (new DateTime($birth))->diff(new DateTime('today'))->y;
}

function initials(string $first, string $last): string
{
    return mb_strtoupper(mb_substr($first, 0, 1) . mb_substr($last, 0, 1));
}

function num($v, int $dec = 1): string
{
    return $v === null || $v === '' ? 'n.d.' : number_format((float) $v, $dec, ',', ' ');
}

/** Human labels for stored enum values */
function label(string $group, ?string $value): string
{
    static $map = [
        'role' => ['patient' => 'Patient', 'doctor' => 'Médecin', 'admin' => 'Administrateur'],
        'appt_status' => ['en_attente' => 'En attente', 'confirme' => 'Confirmé', 'annule' => 'Annulé', 'termine' => 'Terminé', 'reporte' => 'Reporté'],
        'appt_type' => ['presentiel' => 'Présentiel', 'en_ligne' => 'En ligne'],
        'report_status' => ['genere' => 'Généré', 'en_revue' => 'En revue', 'revise' => 'Révisé', 'rejete' => 'Rejeté'],
        'reco_status' => ['proposee' => 'Proposée', 'approuvee' => 'Approuvée', 'rejetee' => 'Rejetée', 'completee' => 'Complétée', 'archivee' => 'Archivée'],
        'reco_origin' => ['ia' => 'Suggestion informative IA', 'medecin' => 'Recommandation du médecin'],
        'meas_source' => ['patient' => 'Saisie patient', 'medecin' => 'Saisie médecin', 'synthetique' => 'Donnée synthétique', 'appareil' => 'Appareil connecté'],
        'review' => ['non_verifie' => 'Non vérifiée', 'verifie' => 'Vérifiée par le médecin', 'a_controler' => 'À contrôler'],
        'seq_origin' => ['fasta' => 'Import FASTA', 'manuel' => 'Saisie manuelle', 'synthetique' => 'Synthétique'],
        'zygosity' => ['heterozygote' => 'Hétérozygote (simulé)', 'homozygote' => 'Homozygote (simulé)', 'non_determine' => 'Non déterminée'],
        'record_type' => ['antecedent' => 'Antécédent', 'note' => 'Note clinique', 'consultation' => 'Compte rendu de consultation', 'traitement_declare' => 'Traitement déclaré'],
        'notif' => ['rendez_vous' => 'Rendez-vous', 'teleconsultation' => 'Téléconsultation', 'rappel' => 'Rappel', 'rapport' => 'Rapport', 'recommandation' => 'Recommandation', 'systeme' => 'Système', 'donnees' => 'Données'],
        'sex' => ['F' => 'Femme', 'M' => 'Homme', 'autre' => 'Autre'],
    ];
    return $map[$group][$value ?? ''] ?? (string) $value;
}

function status_badge(string $group, ?string $value): string
{
    $tone = [
        'en_attente' => 'amber', 'confirme' => 'teal', 'annule' => 'rose', 'termine' => 'slate', 'reporte' => 'blue',
        'genere' => 'blue', 'en_revue' => 'amber', 'revise' => 'teal', 'rejete' => 'rose',
        'proposee' => 'amber', 'approuvee' => 'teal', 'rejetee' => 'rose', 'completee' => 'slate', 'archivee' => 'slate',
        'non_verifie' => 'amber', 'verifie' => 'teal', 'a_controler' => 'rose',
        'active' => 'teal', 'inactive' => 'rose',
    ][$value ?? ''] ?? 'slate';
    $text = $group === 'raw' ? (string) $value : label($group, $value);
    return '<span class="gg-badge gg-badge-' . $tone . '">' . e($text) . '</span>';
}

function icon(string $name, string $class = ''): string
{
    return '<i data-lucide="' . e($name) . '" class="gg-icon ' . e($class) . '" aria-hidden="true"></i>';
}

function client_ip(): string
{
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? 'cli'), 0, 45);
}

function log_activity(string $event, ?string $entityType = null, ?int $entityId = null, array $meta = []): void
{
    \GlucoGen\Services\ActivityLog::record($event, $entityType, $entityId, $meta);
}
