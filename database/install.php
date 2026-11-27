<?php
declare(strict_types=1);

/**
 * Database initialization (command line only).
 *   php database/install.php            create schema, catalog, demo accounts, synthetic data, model
 *   php database/install.php --reset    DROP the database first (explicit destructive operation)
 *   php database/install.php --no-ai    skip Python dataset generation and training
 * Re-running without --reset is safe: existing users and data are kept.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI uniquement');
}

require dirname(__DIR__) . '/includes/bootstrap.php';

use GlucoGen\Services\Database;
use GlucoGen\Services\DatasetImporter;

$args = array_slice($argv, 1);
$reset = in_array('--reset', $args, true);
$noAi = in_array('--no-ai', $args, true);
$c = config('db');

$server = new PDO(sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $c['host'], $c['port']), $c['user'], $c['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
if ($reset) {
    echo "Suppression de la base {$c['name']}...\n";
    $server->exec('DROP DATABASE IF EXISTS `' . str_replace('`', '', $c['name']) . '`');
}
$server->exec('CREATE DATABASE IF NOT EXISTS `' . str_replace('`', '', $c['name']) . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');

$pdo = db();
$sql = file_get_contents(__DIR__ . '/schema.sql');
foreach (array_filter(array_map('trim', preg_split('/;\s*\n/', preg_replace('/^--.*$/m', '', $sql)))) as $stmt) {
    $pdo->exec($stmt);
}
echo "Schéma prêt.\n";

// ---------- catalog ----------
$catalog = require __DIR__ . '/catalog.php';
foreach ($catalog['genes'] as $g) {
    $gid = Database::value('SELECT id FROM genes WHERE symbol = ?', [$g['symbol']]);
    $row = array_intersect_key($g, array_flip(['symbol', 'full_name', 'ncbi_gene_id', 'chromosome', 'cytoband', 'description', 'associated_traits', 'data_source', 'source_url']));
    if (!$gid) {
        $gid = Database::insert('genes', $row);
    }
    $firstRef = null;
    foreach ($g['refs'] as $r) {
        $rid = Database::value('SELECT id FROM scientific_references WHERE doi = ?', [$r['doi']]);
        if (!$rid) {
            $rid = Database::insert('scientific_references', [
                'gene_id' => $gid, 'title' => $r['title'], 'authors' => $r['authors'], 'journal' => $r['journal'], 'pub_year' => $r['pub_year'],
                'doi' => $r['doi'], 'url' => 'https://doi.org/' . $r['doi'], 'summary' => $r['summary'], 'verification' => 'reference_publiee',
            ]);
        }
        $firstRef = $firstRef ?? $rid;
    }
    foreach ($g['variants'] as $v) {
        if (!Database::value('SELECT id FROM genetic_variants WHERE code = ?', [$v['code']])) {
            Database::insert('genetic_variants', $v + ['gene_id' => $gid, 'source' => 'dbSNP / littérature', 'is_synthetic' => 0, 'reference_id' => $firstRef]);
        }
        $dbsnp = 'https://www.ncbi.nlm.nih.gov/snp/' . $v['rsid'];
        if (!Database::value('SELECT id FROM scientific_references WHERE url = ?', [$dbsnp])) {
            Database::insert('scientific_references', [
                'gene_id' => $gid, 'title' => 'Fiche dbSNP ' . $v['rsid'], 'authors' => 'NCBI', 'journal' => 'dbSNP', 'url' => $dbsnp,
                'summary' => 'Fiche de référence du variant (allèles, fréquences, publications liées).', 'verification' => 'base_de_donnees',
            ]);
        }
    }
}
echo "Catalogue scientifique prêt.\n";

// ---------- demo accounts (clearly fictional) ----------
$demo = [
    ['admin@glucogen.local', 'GlucoAdmin2026', 'admin', 'Nadia', 'Admin', null],
    ['dr.haddad@glucogen.local', 'Medecin2026A', 'doctor', 'Yasmine', 'Haddad', 'Endocrinologie et diabétologie'],
    ['dr.mansouri@glucogen.local', 'Medecin2026A', 'doctor', 'Karim', 'Mansouri', 'Médecine interne'],
    ['amina.patient@glucogen.local', 'Patient2026A', 'patient', 'Amina', 'Belkacem', 'dr.haddad@glucogen.local'],
    ['youssef.patient@glucogen.local', 'Patient2026A', 'patient', 'Youssef', 'Gharbi', 'dr.mansouri@glucogen.local'],
];
foreach ($demo as [$email, $pwd, $role, $first, $last, $extra]) {
    $uid = Database::value('SELECT id FROM users WHERE email = ?', [$email]);
    if ($uid) continue;
    $uid = Database::insert('users', ['email' => $email, 'password_hash' => password_hash($pwd, PASSWORD_DEFAULT), 'role' => $role,
        'first_name' => $first, 'last_name' => $last, 'phone' => '+216 70 000 0' . random_int(10, 99), 'is_demo' => 1]);
    if ($role === 'doctor') {
        Database::insert('doctors', ['user_id' => $uid, 'specialty' => $extra, 'license_number' => 'DEMO-' . $uid, 'bio' => 'Compte médecin de démonstration (fictif).']);
    }
    if ($role === 'patient') {
        $pid = Database::insert('patients', ['user_id' => $uid, 'code' => 'GG-P-' . str_pad((string) $uid, 4, '0', STR_PAD_LEFT),
            'first_name' => $first, 'last_name' => $last, 'email' => $email, 'birth_date' => '1980-01-01', 'sex' => $first === 'Amina' ? 'F' : 'M',
            'diabetes_context' => 'Compte patient de démonstration (fictif)']);
        $did = Database::value('SELECT d.id FROM doctors d JOIN users u ON u.id = d.user_id WHERE u.email = ?', [$extra]);
        Database::insert('doctor_patient_assignments', ['doctor_id' => $did, 'patient_id' => $pid]);
    }
    echo "Compte créé : $email ($role)\n";
}

// ---------- synthetic dataset + model ----------
if (!$noAi) {
    $hasData = (int) Database::value('SELECT COUNT(*) FROM dataset_runs') > 0;
    $py = getenv('GLUCOGEN_PYTHON') ?: 'python';
    $dir = GG_ROOT . '/python_ai';
    if (!$hasData) {
        echo "Génération du jeu de données synthétique (seed 42)...\n";
        $bundlePath = $dir . '/dataset/app_bundle.json';
        $cmd = escapeshellarg($py) . ' ' . escapeshellarg($dir . '/generator.py') . ' --seed 42 --rows 3000 --patients 24 --bundle ' . escapeshellarg($bundlePath);
        exec($cmd . ' 2>&1', $out, $code);
        if ($code !== 0) {
            fwrite(STDERR, "Échec du générateur Python :\n" . implode("\n", $out) . "\n");
            exit(1);
        }
        $bundle = json_decode((string) file_get_contents($bundlePath), true);
        $summary = DatasetImporter::import($bundle, null);
        echo 'Patients synthétiques importés : ' . $summary['crees'] . ", comptes démo enrichis : " . $summary['comptes_demo'] . "\n";
    }
    if (!is_file($dir . '/models/glucogen_rf.joblib')) {
        echo "Entraînement du modèle...\n";
        exec(escapeshellarg($py) . ' ' . escapeshellarg($dir . '/training/train.py') . ' 2>&1', $out2, $code2);
        echo implode("\n", array_slice($out2, -2)) . "\n";
    }
}

// ---------- demo appointments so the agendas are not empty ----------
if ((int) Database::value('SELECT COUNT(*) FROM appointments') === 0) {
    $pairs = Database::all("SELECT p.id AS pid, a.doctor_id, u.id AS uid FROM patients p JOIN users u ON u.id = p.user_id JOIN doctor_patient_assignments a ON a.patient_id = p.id WHERE u.is_demo = 1");
    foreach ($pairs as $i => $pp) {
        $base = new DateTime('tomorrow 10:00');
        $base->modify('+' . $i . ' day');
        Database::insert('appointments', ['patient_id' => $pp['pid'], 'doctor_id' => $pp['doctor_id'], 'starts_at' => $base->format('Y-m-d H:i:s'),
            'duration_min' => 30, 'appt_type' => 'presentiel', 'reason' => 'Suivi trimestriel et revue des mesures', 'status' => 'confirme', 'created_by' => $pp['uid']]);
        $base->modify('+6 day')->setTime(14, 30);
        Database::insert('appointments', ['patient_id' => $pp['pid'], 'doctor_id' => $pp['doctor_id'], 'starts_at' => $base->format('Y-m-d H:i:s'),
            'duration_min' => 20, 'appt_type' => 'en_ligne', 'reason' => 'Échange sur le rapport d’analyse expérimentale', 'status' => 'en_attente', 'created_by' => $pp['uid']]);
        $past = new DateTime('-21 days 09:30');
        Database::insert('appointments', ['patient_id' => $pp['pid'], 'doctor_id' => $pp['doctor_id'], 'starts_at' => $past->format('Y-m-d H:i:s'),
            'duration_min' => 30, 'appt_type' => 'presentiel', 'reason' => 'Première consultation', 'status' => 'termine', 'notes' => 'Bilan initial réalisé.', 'created_by' => $pp['uid']]);
    }
    echo "Rendez-vous de démonstration créés.\n";
}

foreach (['storage/logs', 'storage/uploads/fasta'] as $d) {
    if (!is_dir(GG_ROOT . '/' . $d)) mkdir(GG_ROOT . '/' . $d, 0770, true);
}
echo "Installation terminée.\n";
