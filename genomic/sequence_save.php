<?php
declare(strict_types=1);
require dirname(__DIR__) . '/includes/bootstrap.php';

use GlucoGen\Services\Access;
use GlucoGen\Services\Auth;
use GlucoGen\Services\Database;
use GlucoGen\Services\SequenceService;

/** Creates, edits or deletes patient sequences. Physicians only, on their own patients. */
$u = Auth::require('doctor');
if (!is_post()) {
    redirect('doctor/patients.php');
}
verify_csrf();
$pid = input_int('patient_id');
if (!Access::canEditClinical($u, $pid)) {
    abort_forbidden();
}
$back = (string) input('back', '');
if (!preg_match('#^(genomic/explorer\.php\?patient=\d+|doctor/patient\.php\?id=\d+)$#', $back)) {
    $back = 'genomic/explorer.php?patient=' . $pid;
}
$mode = (string) input('mode');
$geneId = input_int('gene_id');
$gene = $geneId ? Database::one('SELECT * FROM genes WHERE id = ?', [$geneId]) : null;
$label = mb_substr(trim((string) input('label', '')), 0, 190);

if ($mode === 'delete') {
    $s = Database::one('SELECT * FROM patient_sequences WHERE id = ? AND patient_id = ?', [input_int('sequence_id'), $pid]);
    if (!$s) abort_not_found();
    Database::exec('DELETE FROM patient_sequences WHERE id = ?', [$s['id']]);
    if ($s['stored_file'] && is_file(GG_STORAGE . '/uploads/fasta/' . basename($s['stored_file']))) {
        unlink(GG_STORAGE . '/uploads/fasta/' . basename($s['stored_file']));
    }
    log_activity('sequence_supprimee', 'patient_sequence', (int) $s['id'], ['patient_id' => $pid]);
    flash('success', 'Séquence supprimée.');
    redirect($back);
}

if ($mode === 'edit') {
    $s = Database::one('SELECT * FROM patient_sequences WHERE id = ? AND patient_id = ?', [input_int('sequence_id'), $pid]);
    if (!$s) abort_not_found();
    Database::exec('UPDATE patient_sequences SET label = ?, gene_id = ?, notes = ? WHERE id = ?',
        [$label ?: $s['label'], $gene['id'] ?? null, mb_substr((string) input('notes', ''), 0, 500) ?: null, $s['id']]);
    log_activity('sequence_modifiee', 'patient_sequence', (int) $s['id'], ['patient_id' => $pid]);
    flash('success', 'Séquence mise à jour.');
    redirect($back);
}

$header = null;
$originalName = null;
$storedFile = null;
$isSynthetic = 0;
$notes = mb_substr((string) input('notes', ''), 0, 500) ?: null;

if ($mode === 'fasta') {
    $f = $_FILES['fasta'] ?? null;
    if (!$f || !is_array($f) || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        flash('error', 'Aucun fichier reçu. Sélectionnez un fichier FASTA.');
        redirect($back);
    }
    if ($f['size'] <= 0 || $f['size'] > (int) config('uploads.max_fasta_bytes')) {
        flash('error', 'Fichier vide ou trop volumineux (2 Mo maximum).');
        redirect($back);
    }
    $originalName = mb_substr(basename((string) $f['name']), 0, 190);
    if (!preg_match('/\.(fa|fasta|fna|ffn|txt)$/i', $originalName)) {
        flash('error', 'Extension non reconnue. Formats acceptés : .fasta, .fa, .fna, .txt');
        redirect($back);
    }
    // Do not trust the extension: check the actual content type
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    if (!in_array($mime, ['text/plain', 'application/octet-stream', 'text/x-fasta', 'chemical/seq-na-fasta'], true)) {
        flash('error', 'Le contenu du fichier n’est pas du texte (' . $mime . ').');
        redirect($back);
    }
    $content = (string) file_get_contents($f['tmp_name']);
    $parsed = SequenceService::parseFasta($content);
    if (!$parsed['ok']) {
        foreach ($parsed['errors'] as $er) flash('error', $er);
        redirect($back);
    }
    foreach ($parsed['warnings'] as $w) flash('warning', $w);
    $seq = $parsed['sequence'];
    $header = mb_substr((string) $parsed['header'], 0, 255);
    // Store a private copy outside the web root with a random name, never executable
    $dir = GG_STORAGE . '/uploads/fasta';
    if (!is_dir($dir)) mkdir($dir, 0770, true);
    $storedFile = bin2hex(random_bytes(16)) . '.fasta';
    if (!move_uploaded_file($f['tmp_name'], $dir . '/' . $storedFile)) {
        $storedFile = null;
    }
    $origin = 'fasta';
    $label = $label ?: ('Import FASTA ' . ($gene['symbol'] ?? ''));
} elseif ($mode === 'manual') {
    $v = SequenceService::validate((string) ($_POST['sequence'] ?? ''));
    if (!$v['ok']) {
        foreach ($v['errors'] as $er) flash('error', $er);
        redirect($back);
    }
    foreach ($v['warnings'] as $w) flash('warning', $w);
    $seq = $v['sequence'];
    $origin = 'manuel';
    $label = $label ?: ('Saisie manuelle ' . ($gene['symbol'] ?? ''));
} elseif ($mode === 'synthetic') {
    // Reproducible synthetic sequence: reference copy with N seeded random substitutions
    if (!$gene) {
        flash('error', 'Choisissez un gène pour générer une séquence synthétique.');
        redirect($back);
    }
    $ref = Database::one('SELECT sequence FROM reference_sequences WHERE gene_id = ?', [$gene['id']]);
    if (!$ref) {
        flash('error', 'Aucune référence synthétique pour ce gène. Générez le jeu de données depuis l’administration.');
        redirect($back);
    }
    $seed = input_int('seed', random_int(1, 99999));
    $nMut = max(0, min(20, input_int('mutations', 3)));
    mt_srand($seed);
    $seq = $ref['sequence'];
    for ($i = 0; $i < $nMut; $i++) {
        $pos = mt_rand(10, strlen($seq) - 10);
        $alts = array_values(array_diff(['A', 'C', 'G', 'T'], [$seq[$pos]]));
        $seq[$pos] = $alts[mt_rand(0, 2)];
    }
    mt_srand();
    $origin = 'synthetique';
    $isSynthetic = 1;
    $header = 'synthetic|' . $gene['symbol'] . '|seed=' . $seed . '|substitutions=' . $nMut;
    $label = $label ?: ('Séquence synthétique ' . $gene['symbol'] . ' (seed ' . $seed . ')');
    $notes = $notes ?? 'Séquence simulée générée dans GlucoGen : aucune valeur biologique ou clinique.';
} else {
    flash('error', 'Mode d’ajout inconnu.');
    redirect($back);
}

$id = Database::insert('patient_sequences', [
    'patient_id' => $pid, 'gene_id' => $gene['id'] ?? null, 'identifier' => SequenceService::newIdentifier($gene['symbol'] ?? 'X'),
    'label' => $label, 'sequence' => $seq, 'seq_length' => strlen($seq), 'gc_content' => SequenceService::gcContent($seq),
    'origin' => $origin, 'fasta_header' => $header, 'original_filename' => $originalName, 'stored_file' => $storedFile,
    'is_synthetic' => $isSynthetic, 'notes' => $notes, 'created_by' => $u['id'],
]);
log_activity($origin === 'fasta' ? 'sequence_importee' : 'sequence_saisie', 'patient_sequence', $id, ['patient_id' => $pid, 'origine' => $origin, 'longueur' => strlen($seq)]);

$msg = 'Séquence enregistrée (' . number_format(strlen($seq), 0, ',', ' ') . ' pb).';
if ($gene && input('compare') === '1') {
    $res = SequenceService::annotateAgainstReference($id);
    if ($res['ok']) {
        if ($isSynthetic) {
            Database::exec("UPDATE sequence_variants SET is_synthetic = 1, source = 'Générateur synthétique' WHERE sequence_id = ?", [$id]);
        }
        $msg .= ' ' . count($res['comparison']['differences']) . ' différence(s) avec la référence enregistrée(s).';
    }
}
flash('success', $msg);
redirect('genomic/explorer.php?patient=' . $pid . '&seq=' . $id);
