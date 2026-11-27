<?php
declare(strict_types=1);

namespace GlucoGen\Services;

final class SequenceService
{
    /** IUPAC nucleotide codes accepted on input. Ambiguity codes are kept but flagged. */
    public const ALLOWED = 'ACGTUNRYKMSWBDHV';

    public static function clean(string $raw): string
    {
        return strtoupper(preg_replace('/[\s\d]+/', '', $raw) ?? '');
    }

    /** @return array{ok:bool, errors:string[], warnings:string[], sequence:string} */
    public static function validate(string $raw): array
    {
        $errors = [];
        $warnings = [];
        $seq = self::clean($raw);
        if ($seq === '') {
            $errors[] = 'La séquence est vide.';
        }
        if ($seq !== '' && preg_match('/[^' . self::ALLOWED . ']/', $seq, $m, PREG_OFFSET_CAPTURE)) {
            $errors[] = sprintf('Caractère non autorisé « %s » en position %d. Seuls les codes nucléotidiques IUPAC sont acceptés.', $m[0][0], $m[0][1] + 1);
        }
        $max = (int) config('uploads.max_sequence_length');
        if (strlen($seq) > $max) {
            $errors[] = 'La séquence dépasse la longueur maximale autorisée (' . number_format($max, 0, ',', ' ') . ' nucléotides).';
        }
        if ($seq !== '' && strlen($seq) < 20) {
            $errors[] = 'La séquence est trop courte (20 nucléotides minimum).';
        }
        if (str_contains($seq, 'U')) {
            $warnings[] = 'La séquence contient des U (ARN). Ils ont été convertis en T.';
            $seq = str_replace('U', 'T', $seq);
        }
        $amb = preg_match_all('/[NRYKMSWBDHV]/', $seq);
        if ($amb > 0) {
            $warnings[] = $amb . ' position(s) ambiguë(s) (codes IUPAC tels que N). Elles ne seront pas interprétées comme des variants.';
        }
        return ['ok' => !$errors, 'errors' => $errors, 'warnings' => $warnings, 'sequence' => $seq];
    }

    /**
     * Parses a FASTA payload. Only the first record is used.
     * @return array{ok:bool, errors:string[], warnings:string[], header:?string, sequence:string, records:int}
     */
    public static function parseFasta(string $content): array
    {
        $content = str_replace(["\r\n", "\r"], "\n", $content);
        if (str_starts_with($content, "\xEF\xBB\xBF")) {
            $content = substr($content, 3);
        }
        if (!mb_check_encoding($content, 'UTF-8') || preg_match('/[\x00-\x08\x0E-\x1F]/', $content)) {
            return ['ok' => false, 'errors' => ['Le fichier contient des données binaires : ce n’est pas un fichier FASTA texte.'], 'warnings' => [], 'header' => null, 'sequence' => '', 'records' => 0];
        }
        $lines = explode("\n", trim($content));
        if (!$lines || !str_starts_with($lines[0], '>')) {
            return ['ok' => false, 'errors' => ['En-tête FASTA absent : la première ligne doit commencer par « > ».'], 'warnings' => [], 'header' => null, 'sequence' => '', 'records' => 0];
        }
        $header = trim(substr($lines[0], 1));
        if ($header === '' || mb_strlen($header) > 250) {
            return ['ok' => false, 'errors' => ['L’en-tête FASTA est vide ou trop long (250 caractères maximum).'], 'warnings' => [], 'header' => null, 'sequence' => '', 'records' => 0];
        }
        $records = 1;
        $body = '';
        foreach (array_slice($lines, 1) as $line) {
            if (str_starts_with($line, '>')) {
                $records++;
                break;
            }
            if (str_starts_with($line, ';')) continue;
            $body .= $line;
        }
        $v = self::validate($body);
        if ($records > 1) {
            $v['warnings'][] = 'Le fichier contient plusieurs enregistrements : seul le premier a été importé.';
        }
        return ['ok' => $v['ok'], 'errors' => $v['errors'], 'warnings' => $v['warnings'], 'header' => $header, 'sequence' => $v['sequence'], 'records' => $records];
    }

    public static function gcContent(string $seq): float
    {
        $acgt = preg_match_all('/[ACGT]/', $seq);
        if ($acgt === 0) return 0.0;
        return round(preg_match_all('/[GC]/', $seq) / $acgt * 100, 2);
    }

    public static function composition(string $seq): array
    {
        $c = count_chars($seq, 1);
        $out = [];
        foreach (['A', 'T', 'C', 'G', 'N'] as $n) {
            $out[$n] = $c[ord($n)] ?? 0;
        }
        return $out;
    }

    /**
     * Position wise comparison against the reference. Substitutions only:
     * insertions and deletions are not aligned in this prototype (reported as a length difference).
     */
    public static function compare(string $reference, string $sample): array
    {
        $len = min(strlen($reference), strlen($sample));
        $diffs = [];
        $ambiguous = 0;
        for ($i = 0; $i < $len; $i++) {
            $r = $reference[$i];
            $s = $sample[$i];
            if ($r === $s) continue;
            if (!str_contains('ACGT', $s)) {
                $ambiguous++;
                continue;
            }
            $diffs[] = ['position' => $i + 1, 'ref' => $r, 'alt' => $s];
        }
        $identity = $len > 0 ? round(($len - count($diffs) - $ambiguous) / $len * 100, 2) : 0;
        return [
            'compared_length' => $len,
            'reference_length' => strlen($reference),
            'sample_length' => strlen($sample),
            'length_difference' => strlen($sample) - strlen($reference),
            'differences' => $diffs,
            'ambiguous' => $ambiguous,
            'identity' => $identity,
        ];
    }

    public static function newIdentifier(string $gene): string
    {
        return 'SEQ-' . strtoupper(preg_replace('/[^A-Z0-9]/i', '', $gene) ?: 'X') . '-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
    }

    /** Compare a stored sequence to its gene reference and persist the observed differences. */
    public static function annotateAgainstReference(int $sequenceId): array
    {
        $s = Database::one('SELECT * FROM patient_sequences WHERE id = ?', [$sequenceId]);
        if (!$s || !$s['gene_id']) {
            return ['ok' => false, 'error' => 'Aucun gène associé : comparaison impossible.'];
        }
        $ref = Database::one('SELECT * FROM reference_sequences WHERE gene_id = ?', [$s['gene_id']]);
        if (!$ref) {
            return ['ok' => false, 'error' => 'Aucune séquence de référence pour ce gène.'];
        }
        $cmp = self::compare($ref['sequence'], $s['sequence']);
        $mapped = Database::all('SELECT * FROM genetic_variants WHERE gene_id = ? AND synthetic_position IS NOT NULL', [$s['gene_id']]);
        $byPos = [];
        foreach ($mapped as $m) {
            $byPos[(int) $m['synthetic_position']] = $m;
        }
        Database::transaction(function () use ($s, $cmp, $byPos) {
            foreach ($cmp['differences'] as $d) {
                $known = $byPos[$d['position']] ?? null;
                $annotation = $known && $known['alt_allele'] === $d['alt']
                    ? 'Position associée à ' . $known['rsid'] . ' dans la référence synthétique (illustration pédagogique)'
                    : 'Différence observée par rapport à la référence, sans annotation';
                Database::exec(
                    'INSERT INTO sequence_variants (sequence_id, variant_id, position, ref_nt, alt_nt, variant_type, annotation, source, is_synthetic)
                     VALUES (?,?,?,?,?,?,?,?,?)
                     ON DUPLICATE KEY UPDATE alt_nt = VALUES(alt_nt), ref_nt = VALUES(ref_nt)',
                    [$s['id'], $known && $known['alt_allele'] === $d['alt'] ? $known['id'] : null, $d['position'], $d['ref'], $d['alt'], 'SNV',
                        $annotation, 'Comparaison à la référence', (int) $s['is_synthetic']]
                );
            }
        });
        return ['ok' => true, 'comparison' => $cmp];
    }
}
