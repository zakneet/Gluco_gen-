<?php
declare(strict_types=1);

namespace GlucoGen\Services;

final class ActivityLog
{
    private const FORBIDDEN_KEYS = ['password', 'password_hash', 'token', 'csrf', '_csrf', 'smtp_password', 'sequence'];

    public static function record(string $event, ?string $entityType = null, ?int $entityId = null, array $meta = []): void
    {
        foreach (array_keys($meta) as $k) {
            if (in_array(strtolower((string) $k), self::FORBIDDEN_KEYS, true)) {
                unset($meta[$k]);
            }
        }
        try {
            Database::insert('activity_logs', [
                'user_id' => $_SESSION['uid'] ?? null,
                'event_type' => $event,
                'entity_type' => $entityType,
                'entity_id' => $entityId,
                'metadata' => $meta ? json_encode($meta, JSON_UNESCAPED_UNICODE) : null,
                'ip_address' => client_ip(),
            ]);
        } catch (\Throwable $e) {
            error_log('[GlucoGen] activity log failure: ' . $e->getMessage());
        }
    }

    public static function eventLabel(string $event): string
    {
        return [
            'connexion' => 'Connexion', 'deconnexion' => 'Déconnexion', 'connexion_echec' => 'Échec de connexion',
            'inscription' => 'Inscription patient', 'acces_refuse' => 'Accès refusé',
            'mesure_ajoutee' => 'Mesure médicale ajoutée', 'mesure_revue' => 'Mesure revue par le médecin',
            'sequence_importee' => 'Séquence importée', 'sequence_saisie' => 'Séquence saisie', 'sequence_modifiee' => 'Séquence modifiée',
            'sequence_comparee' => 'Comparaison à la référence', 'sequence_supprimee' => 'Séquence supprimée',
            'analyse_ia' => 'Analyse IA expérimentale', 'rapport_revue' => 'Rapport mis en revue', 'rapport_approuve' => 'Rapport approuvé',
            'rapport_rejete' => 'Rapport rejeté', 'rapport_partage' => 'Rapport partagé', 'reanalyse_demandee' => 'Nouvelle analyse demandée',
            'recommandation_creee' => 'Recommandation créée', 'recommandation_modifiee' => 'Recommandation modifiée',
            'rdv_cree' => 'Rendez-vous créé', 'rdv_modifie' => 'Rendez-vous modifié', 'teleconsultation' => 'Téléconsultation',
            'compte_cree' => 'Compte créé', 'compte_modifie' => 'Compte modifié', 'compte_statut' => 'Statut de compte modifié',
            'affectation' => 'Affectation médecin patient', 'dataset_genere' => 'Jeu de données synthétique généré',
            'modele_entraine' => 'Modèle IA entraîné', 'note_clinique' => 'Note clinique ajoutée', 'rappels_traites' => 'Rappels traités',
            'profil_modifie' => 'Profil modifié', 'email_test' => 'E-mail de test',
        ][$event] ?? $event;
    }
}
