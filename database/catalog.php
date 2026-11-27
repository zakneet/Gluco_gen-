<?php
declare(strict_types=1);

/**
 * Educational reference catalog. Publications listed here are real, peer reviewed articles
 * (verifiable through their DOI). Association statements are summarized cautiously and are not
 * diagnostic statements. Synthetic positions are filled in by the dataset importer.
 */
return [
    'genes' => [
        [
            'symbol' => 'TCF7L2', 'full_name' => 'Transcription factor 7 like 2', 'ncbi_gene_id' => '6934', 'chromosome' => '10', 'cytoband' => '10q25.2',
            'description' => 'Facteur de transcription de la voie de signalisation Wnt, exprimé notamment dans les cellules bêta pancréatiques et l’intestin.',
            'associated_traits' => 'Le polymorphisme intronique rs7903146 fait partie des signaux d’association les plus reproduits avec le risque de diabète de type 2 dans les études d’association génétique. Une association statistique en population ne permet pas de conclure pour un individu.',
            'data_source' => 'NCBI Gene', 'source_url' => 'https://www.ncbi.nlm.nih.gov/gene/6934',
            'refs' => [[
                'title' => 'Variant of transcription factor 7-like 2 (TCF7L2) gene confers risk of type 2 diabetes',
                'authors' => 'Grant SFA, Thorleifsson G, Reynisdottir I, et al.', 'journal' => 'Nature Genetics 38(3):320-323', 'pub_year' => 2006,
                'doi' => '10.1038/ng1732', 'summary' => 'Étude d’association identifiant des variants de TCF7L2 associés au diabète de type 2 dans plusieurs cohortes.',
            ]],
            'variants' => [[
                'code' => 'TCF7L2-rs7903146', 'rsid' => 'rs7903146', 'label' => 'TCF7L2 rs7903146', 'protein_change' => 'Intronique',
                'ref_allele' => 'C', 'alt_allele' => 'T', 'variant_type' => 'SNV',
                'annotation' => 'Variant intronique ; l’allèle T est associé statistiquement à un risque accru de diabète de type 2 dans la littérature.',
            ]],
        ],
        [
            'symbol' => 'PPARG', 'full_name' => 'Peroxisome proliferator activated receptor gamma', 'ncbi_gene_id' => '5468', 'chromosome' => '3', 'cytoband' => '3p25.2',
            'description' => 'Récepteur nucléaire impliqué dans la différenciation des adipocytes et la sensibilité à l’insuline. Cible pharmacologique des thiazolidinediones.',
            'associated_traits' => 'Le polymorphisme Pro12Ala (rs1801282) a été associé dans plusieurs études à une diminution modeste du risque de diabète de type 2 pour l’allèle Ala.',
            'data_source' => 'NCBI Gene', 'source_url' => 'https://www.ncbi.nlm.nih.gov/gene/5468',
            'refs' => [[
                'title' => 'The common PPARgamma Pro12Ala polymorphism is associated with decreased risk of type 2 diabetes',
                'authors' => 'Altshuler D, Hirschhorn JN, Klannemark M, et al.', 'journal' => 'Nature Genetics 26(1):76-80', 'pub_year' => 2000,
                'doi' => '10.1038/79216', 'summary' => 'Étude d’association rapportant un effet protecteur modeste de l’allèle Ala12.',
            ]],
            'variants' => [[
                'code' => 'PPARG-rs1801282', 'rsid' => 'rs1801282', 'label' => 'PPARG Pro12Ala', 'protein_change' => 'p.Pro12Ala',
                'ref_allele' => 'C', 'alt_allele' => 'G', 'variant_type' => 'SNV faux-sens',
                'annotation' => 'Variant faux-sens Pro12Ala ; association rapportée avec un risque modestement réduit de diabète de type 2.',
            ]],
        ],
        [
            'symbol' => 'KCNJ11', 'full_name' => 'Potassium inwardly rectifying channel subfamily J member 11', 'ncbi_gene_id' => '3767', 'chromosome' => '11', 'cytoband' => '11p15.1',
            'description' => 'Code la sous-unité Kir6.2 du canal potassique sensible à l’ATP des cellules bêta, qui couple le métabolisme du glucose à la sécrétion d’insuline.',
            'associated_traits' => 'Le variant E23K (rs5219) est associé au diabète de type 2 dans des études d’association. Des mutations activatrices rares causent un diabète néonatal monogénique.',
            'data_source' => 'NCBI Gene', 'source_url' => 'https://www.ncbi.nlm.nih.gov/gene/3767',
            'refs' => [
                [
                    'title' => 'Large-scale association studies of variants in genes encoding the pancreatic beta-cell KATP channel subunits Kir6.2 (KCNJ11) and SUR1 (ABCC8) confirm that the KCNJ11 E23K variant is associated with type 2 diabetes',
                    'authors' => 'Gloyn AL, Weedon MN, Owen KR, et al.', 'journal' => 'Diabetes 52(2):568-572', 'pub_year' => 2003,
                    'doi' => '10.2337/diabetes.52.2.568', 'summary' => 'Confirmation à grande échelle de l’association du variant E23K.',
                ],
                [
                    'title' => 'Activating mutations in the gene encoding the ATP-sensitive potassium-channel subunit Kir6.2 and permanent neonatal diabetes',
                    'authors' => 'Gloyn AL, Pearson ER, Antcliff JF, et al.', 'journal' => 'New England Journal of Medicine 350(18):1838-1849', 'pub_year' => 2004,
                    'doi' => '10.1056/NEJMoa032922', 'summary' => 'Description de mutations activatrices de KCNJ11 responsables d’un diabète néonatal permanent.',
                ],
            ],
            'variants' => [[
                'code' => 'KCNJ11-rs5219', 'rsid' => 'rs5219', 'label' => 'KCNJ11 E23K', 'protein_change' => 'p.Glu23Lys',
                'ref_allele' => 'C', 'alt_allele' => 'T', 'variant_type' => 'SNV faux-sens',
                'annotation' => 'Variant faux-sens E23K ; associé au diabète de type 2 dans des études d’association.',
            ]],
        ],
        [
            'symbol' => 'SLC30A8', 'full_name' => 'Solute carrier family 30 member 8 (ZnT8)', 'ncbi_gene_id' => '169026', 'chromosome' => '8', 'cytoband' => '8q24.11',
            'description' => 'Transporteur de zinc des granules de sécrétion de l’insuline dans les cellules bêta. ZnT8 est aussi une cible d’auto-anticorps dans le diabète de type 1.',
            'associated_traits' => 'Le variant R325W (rs13266634) a été identifié par étude pangénomique. Des variants perte de fonction rares ont été associés à une protection contre le diabète de type 2.',
            'data_source' => 'NCBI Gene', 'source_url' => 'https://www.ncbi.nlm.nih.gov/gene/169026',
            'refs' => [
                [
                    'title' => 'A genome-wide association study identifies novel risk loci for type 2 diabetes',
                    'authors' => 'Sladek R, Rocheleau G, Rung J, et al.', 'journal' => 'Nature 445(7130):881-885', 'pub_year' => 2007,
                    'doi' => '10.1038/nature05616', 'summary' => 'Étude pangénomique identifiant notamment le locus SLC30A8.',
                ],
                [
                    'title' => 'Loss-of-function mutations in SLC30A8 protect against type 2 diabetes',
                    'authors' => 'Flannick J, Thorleifsson G, Beer NL, et al.', 'journal' => 'Nature Genetics 46(4):357-363', 'pub_year' => 2014,
                    'doi' => '10.1038/ng.2915', 'summary' => 'Variants rares perte de fonction associés à une réduction du risque.',
                ],
            ],
            'variants' => [[
                'code' => 'SLC30A8-rs13266634', 'rsid' => 'rs13266634', 'label' => 'SLC30A8 R325W', 'protein_change' => 'p.Arg325Trp',
                'ref_allele' => 'C', 'alt_allele' => 'T', 'variant_type' => 'SNV faux-sens',
                'annotation' => 'Variant faux-sens R325W identifié par étude pangénomique du diabète de type 2.',
            ]],
        ],
        [
            'symbol' => 'HNF1A', 'full_name' => 'HNF1 homeobox A', 'ncbi_gene_id' => '6927', 'chromosome' => '12', 'cytoband' => '12q24.31',
            'description' => 'Facteur de transcription hépatocytaire exprimé dans le foie et le pancréas.',
            'associated_traits' => 'Des mutations hétérozygotes de HNF1A sont responsables du diabète monogénique MODY de type 3. Présent ici pour le catalogue, sans séquence ni variable du modèle.',
            'data_source' => 'NCBI Gene', 'source_url' => 'https://www.ncbi.nlm.nih.gov/gene/6927',
            'refs' => [[
                'title' => 'Mutations in the hepatocyte nuclear factor-1alpha gene in maturity-onset diabetes of the young (MODY3)',
                'authors' => 'Yamagata K, Oda N, Kaisaki PJ, et al.', 'journal' => 'Nature 384(6608):455-458', 'pub_year' => 1996,
                'doi' => '10.1038/384455a0', 'summary' => 'Identification de HNF1A comme gène responsable du MODY3.',
            ]],
            'variants' => [],
        ],
    ],
];
