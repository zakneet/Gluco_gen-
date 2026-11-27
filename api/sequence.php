<?php
declare(strict_types=1);
require dirname(__DIR__) . '/includes/bootstrap.php';

use GlucoGen\Services\Access;
use GlucoGen\Services\Auth;
use GlucoGen\Services\Database;
use GlucoGen\Services\SequenceService;

$u = Auth::require('patient', 'doctor');
$s = Access::requireSequence($u, input_int('id'));

if (is_post()) {
    verify_csrf();
    if (!Access::canEditClinical($u, (int) $s['patient_id'])) {
        abort_forbidden();
    }
    if (input('action') === 'annotate') {
        $res = SequenceService::annotateAgainstReference((int) $s['id']);
        if (!$res['ok']) {
            json_response(['ok' => false, 'error' => $res['error']], 422);
        }
        log_activity('sequence_comparee', 'patient_sequence', (int) $s['id'], ['patient_id' => (int) $s['patient_id'], 'differences' => count($res['comparison']['differences'])]);
        json_response(['ok' => true, 'saved' => count($res['comparison']['differences'])]);
    }
    json_response(['ok' => false, 'error' => 'Action inconnue.'], 400);
}

$gene = $s['gene_id'] ? Database::one('SELECT * FROM genes WHERE id = ?', [$s['gene_id']]) : null;
$ref = $s['gene_id'] ? Database::one('SELECT label, sequence, seq_length, is_synthetic FROM reference_sequences WHERE gene_id = ?', [$s['gene_id']]) : null;
$variants = Database::all(
    'SELECT sv.id, sv.position, sv.ref_nt, sv.alt_nt, sv.variant_type, sv.zygosity, sv.annotation, sv.source, sv.is_synthetic,
            gv.code, gv.rsid, gv.label AS known_label, gv.protein_change, gv.annotation AS known_annotation, gv.ref_allele, gv.alt_allele,
            sr.title AS ref_title, sr.url AS ref_url, sr.journal AS ref_journal, sr.pub_year AS ref_year
     FROM sequence_variants sv LEFT JOIN genetic_variants gv ON gv.id = sv.variant_id LEFT JOIN scientific_references sr ON sr.id = gv.reference_id
     WHERE sv.sequence_id = ? ORDER BY sv.position', [$s['id']]);
$refs = $gene ? Database::all('SELECT title, authors, journal, pub_year, doi, url, verification FROM scientific_references WHERE gene_id = ? ORDER BY verification, pub_year', [$gene['id']]) : [];
$known = $gene ? Database::all('SELECT code, rsid, label, protein_change, ref_allele, alt_allele, variant_type, annotation, synthetic_position FROM genetic_variants WHERE gene_id = ?', [$gene['id']]) : [];
$cmp = $ref ? SequenceService::compare($ref['sequence'], $s['sequence']) : null;
if ($cmp && count($cmp['differences']) > 500) {
    $cmp['differences'] = array_slice($cmp['differences'], 0, 500);
    $cmp['truncated'] = true;
}

json_response([
    'ok' => true,
    'sequence' => [
        'id' => (int) $s['id'], 'identifier' => $s['identifier'], 'label' => $s['label'], 'sequence' => $s['sequence'], 'length' => (int) $s['seq_length'],
        'gc' => (float) $s['gc_content'], 'origin' => $s['origin'], 'synthetic' => (bool) $s['is_synthetic'], 'header' => $s['fasta_header'],
        'created_at' => $s['created_at'], 'composition' => SequenceService::composition($s['sequence']), 'notes' => $s['notes'],
    ],
    'gene' => $gene ? array_intersect_key($gene, array_flip(['symbol', 'full_name', 'ncbi_gene_id', 'chromosome', 'cytoband', 'description', 'associated_traits', 'data_source', 'source_url'])) : null,
    'reference' => $ref ? ['label' => $ref['label'], 'sequence' => $ref['sequence'], 'length' => (int) $ref['seq_length'], 'synthetic' => (bool) $ref['is_synthetic']] : null,
    'comparison' => $cmp,
    'variants' => array_map(fn($v) => $v + ['known' => $v['rsid'] !== null], $variants),
    'known_variants' => $known,
    'references' => $refs,
    'can_edit' => Access::canEditClinical($u, (int) $s['patient_id']),
]);
