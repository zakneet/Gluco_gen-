<?php
declare(strict_types=1);

namespace GlucoGen\Services;

/** Responsive HTML email templates. All values are escaped. */
final class EmailTemplates
{
    public static function render(string $template, array $v): array
    {
        $first = e($v['first_name'] ?? '');
        $doctor = e($v['doctor'] ?? '');
        $date = e($v['date'] ?? '');
        $time = e($v['time'] ?? '');
        $link = (string) ($v['meet_url'] ?? '');
        $appUrl = (string) ($v['app_url'] ?? '');

        [$subject, $title, $paragraphs, $cta] = match ($template) {
            'rdv_confirme' => [
                'Votre rendez-vous est confirmé',
                'Rendez-vous confirmé',
                ["Bonjour $first,", "Votre rendez-vous avec le Dr $doctor est confirmé.", "<strong>Date :</strong> $date<br><strong>Heure :</strong> $time<br><strong>Type :</strong> " . e($v['type'] ?? '')],
                $appUrl ? ['Voir mes rendez-vous', $appUrl] : null,
            ],
            'teleconsultation' => [
                'Votre consultation en ligne est confirmée',
                'Consultation en ligne confirmée',
                [
                    "Bonjour $first,",
                    "Votre consultation en ligne avec le Dr $doctor est confirmée.",
                    "<strong>Date :</strong> $date<br><strong>Heure :</strong> $time<br><strong>Médecin :</strong> Dr $doctor",
                    'Pour rejoindre votre consultation, cliquez sur le lien ci-dessous :',
                    $link !== '' ? '<a href="' . e($link) . '" style="color:#0D9488;word-break:break-all">' . e($link) . '</a>' : 'Le lien de visioconférence sera ajouté par votre médecin.',
                    'Nous vous recommandons de vérifier votre connexion Internet et de vous connecter quelques minutes avant votre rendez-vous.',
                ],
                $link !== '' ? ['Rejoindre la consultation', $link] : null,
            ],
            'lien_meet' => [
                'Lien de votre téléconsultation',
                'Lien de visioconférence mis à jour',
                ["Bonjour $first,", "Le Dr $doctor a ajouté ou mis à jour le lien de votre consultation du $date à $time.", '<a href="' . e($link) . '" style="color:#0D9488;word-break:break-all">' . e($link) . '</a>'],
                $link !== '' ? ['Rejoindre la consultation', $link] : null,
            ],
            'rdv_annule' => [
                'Votre rendez-vous a été annulé',
                'Rendez-vous annulé',
                ["Bonjour $first,", "Le rendez-vous du $date à $time avec le Dr $doctor a été annulé.", e($v['reason'] ?? '') ?: 'Vous pouvez demander un nouveau créneau depuis votre espace GlucoGen.'],
                $appUrl ? ['Demander un nouveau rendez-vous', $appUrl] : null,
            ],
            'rdv_reporte' => [
                'Votre rendez-vous a été déplacé',
                'Nouveau créneau proposé',
                ["Bonjour $first,", "Votre rendez-vous avec le Dr $doctor a été déplacé.", "<strong>Nouvelle date :</strong> $date<br><strong>Heure :</strong> $time"],
                $appUrl ? ['Voir le rendez-vous', $appUrl] : null,
            ],
            'rappel' => [
                'Rappel de votre rendez-vous',
                'Rappel de rendez-vous',
                ["Bonjour $first,", "Nous vous rappelons votre rendez-vous avec le Dr $doctor.", "<strong>Date :</strong> $date<br><strong>Heure :</strong> $time<br><strong>Type :</strong> " . e($v['type'] ?? ''),
                    $link !== '' ? 'Lien de connexion : <a href="' . e($link) . '" style="color:#0D9488;word-break:break-all">' . e($link) . '</a>' : ''],
                $link !== '' ? ['Rejoindre la consultation', $link] : ($appUrl ? ['Ouvrir GlucoGen', $appUrl] : null),
            ],
            'rapport_partage' => [
                'Un rapport revu par votre médecin est disponible',
                'Nouveau rapport disponible',
                ["Bonjour $first,", "Le Dr $doctor a revu et partagé avec vous un rapport d’analyse expérimentale.", 'Ce rapport est issu d’un modèle de recherche entraîné sur des données synthétiques. Il ne constitue pas un diagnostic. Votre médecin reste votre interlocuteur pour toute interprétation.'],
                $appUrl ? ['Consulter le rapport', $appUrl] : null,
            ],
            'recommandation' => [
                'Nouvelle recommandation de votre médecin',
                'Nouvelle recommandation',
                ["Bonjour $first,", "Le Dr $doctor a partagé une recommandation avec vous :", '<em>' . e($v['content'] ?? '') . '</em>'],
                $appUrl ? ['Voir mes recommandations', $appUrl] : null,
            ],
            default => ['Message GlucoGen', 'GlucoGen', [e($v['body'] ?? 'Message de test de la configuration SMTP de GlucoGen.')], null],
        };

        $body = '';
        foreach ($paragraphs as $p) {
            if ($p !== '') {
                $body .= '<p style="margin:0 0 16px;font-size:15px;line-height:1.6;color:#1E293B">' . $p . '</p>';
            }
        }
        $button = $cta ? '<p style="margin:24px 0"><a href="' . e($cta[1]) . '" style="background:#0D9488;color:#ffffff;text-decoration:none;padding:12px 22px;border-radius:10px;font-weight:600;display:inline-block">' . e($cta[0]) . '</a></p>' : '';

        $html = '<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head>'
            . '<body style="margin:0;background:#F1F5F9;font-family:Segoe UI,Helvetica,Arial,sans-serif">'
            . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#F1F5F9;padding:24px 12px"><tr><td align="center">'
            . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:560px;background:#ffffff;border-radius:16px;overflow:hidden">'
            . '<tr><td style="background:#0B1F33;padding:22px 28px;color:#ffffff;font-size:20px;font-weight:700">GlucoGen</td></tr>'
            . '<tr><td style="padding:28px"><h1 style="margin:0 0 18px;font-size:21px;color:#0B1F33">' . e($title) . '</h1>' . $body . $button
            . '<p style="margin:24px 0 0;font-size:15px;color:#1E293B">Cordialement,<br>L’équipe GlucoGen.</p></td></tr>'
            . '<tr><td style="padding:16px 28px;background:#F8FAFC;font-size:12px;color:#64748B">Prototype académique de santé numérique. Message automatique, merci de ne pas y répondre.</td></tr>'
            . '</table></td></tr></table></body></html>';

        return [$subject, $html];
    }
}
