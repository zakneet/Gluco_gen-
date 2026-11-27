<?php
declare(strict_types=1);

namespace GlucoGen\Services;

final class Notifier
{
    /**
     * Stores an in app notification and optionally sends an email built from a template.
     */
    public static function notify(int $userId, string $category, string $title, string $body = '', ?string $link = null, ?string $emailTemplate = null, array $emailVars = []): void
    {
        Database::insert('notifications', [
            'user_id' => $userId, 'category' => $category, 'title' => mb_substr($title, 0, 190),
            'body' => mb_substr($body, 0, 1000), 'link' => $link,
        ]);
        if ($emailTemplate) {
            $u = Database::one('SELECT email, first_name FROM users WHERE id = ?', [$userId]);
            if ($u) {
                $emailVars['first_name'] = $emailVars['first_name'] ?? $u['first_name'];
                if ($link && empty($emailVars['app_url'])) {
                    $emailVars['app_url'] = self::absoluteUrl($link);
                }
                [$subject, $html] = EmailTemplates::render($emailTemplate, $emailVars);
                Mailer::send($userId, $u['email'], $subject, $html, $emailTemplate);
            }
        }
    }

    public static function absoluteUrl(string $path): string
    {
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        return $scheme . '://' . $host . url($path);
    }

    public static function unreadCount(int $userId): int
    {
        return (int) Database::value('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0', [$userId]);
    }

    public static function latest(int $userId, int $limit = 6): array
    {
        return Database::all('SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT ' . (int) $limit, [$userId]);
    }

    public static function categoryIcon(string $c): string
    {
        return ['rendez_vous' => 'calendar-days', 'teleconsultation' => 'video', 'rappel' => 'alarm-clock', 'rapport' => 'file-chart-column',
            'recommandation' => 'clipboard-check', 'systeme' => 'settings', 'donnees' => 'activity'][$c] ?? 'bell';
    }
}
