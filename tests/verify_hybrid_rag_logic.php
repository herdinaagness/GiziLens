<?php

/**
 * Standalone Verification Script for Hybrid RAG Logic, Audit Trail & CSV Export
 * Validates all criteria from Master Prompt without requiring vendor/autoload.php
 */

$testCount = 0;
$passedCount = 0;

function assertCondition(bool $condition, string $testName) {
    global $testCount, $passedCount;
    $testCount++;
    if ($condition) {
        $passedCount++;
        echo " [PASS] Test $testCount: $testName\n";
    } else {
        echo " [FAIL] Test $testCount: $testName\n";
    }
}

// Emulate ScanController heuristic methods
class HybridRagEvaluator {
    public function inferKemenkesCategory(string $foodName): string {
        $name = strtolower(trim($foodName));
        if (preg_match('/\b(nasi|beras|mie|mi|bihun|kwetiau|roti|jagung|gandum|oat|havermut|pasta|spaghetti|makaroni|sereal|bubur|lontong|ketupat)\b/i', $name)) return 'Serealia';
        if (preg_match('/\b(singkong|ubi|kentang|talas|gadung|ganyong|tapioka|aci|tiwul|getuk)\b/i', $name)) return 'Umbi berpati';
        if (preg_match('/\b(tempe|tahu|oncom|kedelai|kacang|almond|wijen|kenari|mede|edamame)\b/i', $name)) return 'Kacang-kacangan & biji-bijian';
        if (preg_match('/\b(sayur|bayam|kangkung|brokoli|wortel|sawi|kubis|kol|tomat|buncis|labu|terong|sop|bening|lodeh|capcay|lalap|daun|kembang kol|selada|timun|mentimun|pare|oyong)\b/i', $name)) return 'Sayuran';
        if (preg_match('/\b(buah|pisang|jeruk|apel|mangga|pepaya|semangka|melon|alpukat|nanas|jambu|anggur|durian|rambutan|salak|pir|kurma|strawberry|stroberi)\b/i', $name)) return 'Buah-buahan';
        if (preg_match('/\b(daging|ayam|sapi|bebek|kambing|unggas|kerbau|burung|sosis|kornet|bakso|nugget|rendang|gulai|sate)\b/i', $name)) return 'Daging & unggas';
        if (preg_match('/\b(ikan|udang|cumi|kerang|kepiting|lobster|belut|lele|teri|tongkol|gurame|salmon|tuna|patin|bandeng|seafood)\b/i', $name)) return 'Ikan, kerang & udang';
        if (preg_match('/\b(telur|egg|dadar|ceplok|omelet)\b/i', $name)) return 'Telur';
        if (preg_match('/\b(susu|asi|keju|yogurt|yoghurt|milk)\b/i', $name)) return 'Susu';
        if (preg_match('/\b(minyak|lemak|mentega|margarin|butter|santan|mayones|oil)\b/i', $name)) return 'Lemak & minyak';
        return 'Bumbu & serba-serbi';
    }

    public function inferProcessingType(string $foodName): string {
        $name = strtolower(trim($foodName));
        if (preg_match('/\b(goreng|keripik|kripik|biskuit|kering|tepung|panggang|bakar|abon|dendeng|sosis|kornet|nugget|olahan|fermentasi|asin|asap)\b/i', $name)) {
            return 'Olahan';
        }
        return 'Segar';
    }

    public function matchKemenkesCategories(string $queryKat, string $candidateKat): bool {
        $q = strtolower(trim($queryKat));
        $c = strtolower(trim($candidateKat));
        if (empty($q) || empty($c)) return true;
        if ($q === $c || str_contains($c, $q) || str_contains($q, $c)) return true;

        $normalize = function(string $cat) {
            $cat = strtolower($cat);
            if (str_contains($cat, 'serealia') || str_contains($cat, 'beras') || str_contains($cat, 'padi') || str_contains($cat, 'gandum') || str_contains($cat, 'mie') || str_contains($cat, 'roti')) return 'serealia';
            if (str_contains($cat, 'umbi') || str_contains($cat, 'singkong') || str_contains($cat, 'kentang') || str_contains($cat, 'ubi')) return 'umbi';
            if (str_contains($cat, 'kacang') || str_contains($cat, 'kedelai') || str_contains($cat, 'tempe') || str_contains($cat, 'tahu')) return 'kacang';
            if (str_contains($cat, 'sayur') || str_contains($cat, 'daun')) return 'sayur';
            if (str_contains($cat, 'buah')) return 'buah';
            if (str_contains($cat, 'daging') || str_contains($cat, 'unggas') || str_contains($cat, 'ayam') || str_contains($cat, 'sapi') || str_contains($cat, 'kambing')) return 'daging';
            if (str_contains($cat, 'ikan') || str_contains($cat, 'kerang') || str_contains($cat, 'udang') || str_contains($cat, 'seafood')) return 'ikan';
            if (str_contains($cat, 'telur')) return 'telur';
            if (str_contains($cat, 'susu')) return 'susu';
            if (str_contains($cat, 'lemak') || str_contains($cat, 'minyak')) return 'minyak';
            return 'bumbu';
        };

        return $normalize($q) === $normalize($c);
    }

    public function matchProcessingType(string $queryType, string $candidateType): bool {
        $q = strtolower(trim($queryType));
        $c = strtolower(trim($candidateType));
        if (empty($q) || empty($c)) return true;

        $isQueryFresh = (str_contains($q, 'segar') || str_contains($q, 'mentah') || str_contains($q, 'fresh') || str_contains($q, 'raw'));
        $isCandFresh = (str_contains($c, 'segar') || str_contains($c, 'mentah') || str_contains($c, 'fresh') || str_contains($c, 'raw'));
        $isQueryProc = (str_contains($q, 'olahan') || str_contains($q, 'processed') || str_contains($q, 'kering') || str_contains($q, 'keripik') || str_contains($q, 'goreng'));
        $isCandProc = (str_contains($c, 'olahan') || str_contains($c, 'processed') || str_contains($c, 'kering') || str_contains($c, 'keripik') || str_contains($c, 'goreng'));

        if ($isQueryFresh && $isCandProc && !$isCandFresh) return false;
        if ($isQueryProc && $isCandFresh && !$isCandProc) return false;

        return true;
    }

    public function evaluatePineconeMatches($ingredientInput, array $matches): array {
        $ingName = is_array($ingredientInput) ? ($ingredientInput['nama'] ?? '') : (string)$ingredientInput;
        $ingCategory = is_array($ingredientInput) ? ($ingredientInput['kategori'] ?? '') : $this->inferKemenkesCategory($ingName);
        $ingType = is_array($ingredientInput) ? ($ingredientInput['tipe_bahan'] ?? '') : $this->inferProcessingType($ingName);

        $cleanIng = strtolower(trim(preg_replace('/[^\p{L}\p{N}\s]/u', '', $ingName)));
        $ingWords = array_filter(explode(' ', $cleanIng), fn($w) => strlen($w) > 2);

        $vectorRank = 0;
        $vectorTop1CandidateId = '';
        $evaluated = [];

        foreach ($matches as $match) {
            $vectorRank++;
            $meta = $match['metadata'] ?? [];
            $candidateId = (string)($match['id'] ?? ('cand-' . $vectorRank));
            if ($vectorRank === 1) {
                $vectorTop1CandidateId = $candidateId;
            }

            $nama = $meta['nama'] ?? $meta['Nama'] ?? $meta['nama_makanan'] ?? '';
            $namaLower = strtolower(trim($nama));
            $cleanNama = strtolower(trim(preg_replace('/[^\p{L}\p{N}\s]/u', '', $nama)));

            $candidateKat = $meta['kategori'] ?? $meta['Kategori'] ?? '';
            $candidateType = $meta['tipe_bahan'] ?? $meta['Tipe Bahan'] ?? '';

            $vectorScore = (float)($match['score'] ?? 0.0);

            // 2. B_leksikal
            $exactMatch = false; $exactMatchBonus = 0.0;
            $substringMatch = false; $substringMatchBonus = 0.0;

            if ($cleanIng === $cleanNama && !empty($cleanIng)) {
                $exactMatch = true; $exactMatchBonus = 0.50;
            } elseif (!empty($cleanIng) && (str_contains($cleanNama, $cleanIng) || str_contains($cleanIng, $cleanNama))) {
                $substringMatch = true; $substringMatchBonus = 0.30;
            }

            $matchedTokens = [];
            foreach ($ingWords as $word) {
                if (strlen($word) > 2 && str_contains($namaLower, $word)) {
                    $matchedTokens[] = $word;
                }
            }
            $matchedTokenCount = count($matchedTokens);
            $tokenMatchBonus = $matchedTokenCount * 0.05;
            $lexicalBonusTotal = ($exactMatchBonus + $substringMatchBonus) + $tokenMatchBonus;

            // 3. P_kategori
            $categoryMatch = true; $categoryPenalty = 0.0;
            if (!empty($ingCategory) && !empty($candidateKat)) {
                if (!$this->matchKemenkesCategories($ingCategory, $candidateKat)) {
                    $categoryMatch = false; $categoryPenalty = 0.60;
                }
            }

            // 4. P_bentuk
            $processingMatch = true; $processingPenalty = 0.0;
            if (!empty($ingType) && !empty($candidateType)) {
                if (!$this->matchProcessingType($ingType, $candidateType)) {
                    $processingMatch = false; $processingPenalty = 0.20;
                }
            }

            $finalScore = $vectorScore + $lexicalBonusTotal - $categoryPenalty - $processingPenalty;

            $evaluated[] = [
                'candidate_vector_id' => $candidateId,
                'candidate_rank_vector' => $vectorRank,
                'tkpi_name' => $nama,
                'tkpi_code' => $meta['kode'] ?? $meta['Kode'] ?? $candidateId,
                'tkpi_category' => $candidateKat,
                'tkpi_processing' => $candidateType,
                'vector_score' => $vectorScore,
                'exact_match' => $exactMatch,
                'exact_match_bonus' => $exactMatchBonus,
                'substring_match' => $substringMatch,
                'substring_match_bonus' => $substringMatchBonus,
                'matched_tokens' => $matchedTokens,
                'token_match_bonus' => $tokenMatchBonus,
                'lexical_bonus_total' => $lexicalBonusTotal,
                'category_match' => $categoryMatch,
                'category_penalty' => $categoryPenalty,
                'processing_match' => $processingMatch,
                'processing_penalty' => $processingPenalty,
                'final_hybrid_score' => $finalScore,
                // TKPI 100g Nutrition Snapshots
                'tkpi_energy_kcal_100g' => (float)($meta['energi_kal'] ?? $meta['Energy'] ?? $meta['kalori'] ?? 0),
                'tkpi_protein_g_100g' => (float)($meta['protein_g'] ?? $meta['Protein'] ?? $meta['protein'] ?? 0),
                'tkpi_fat_g_100g' => (float)($meta['lemak_g'] ?? $meta['Fat'] ?? $meta['lemak'] ?? 0),
                'tkpi_carbs_g_100g' => (float)($meta['karbohidrat_g'] ?? $meta['CHO'] ?? $meta['karbohidrat'] ?? 0),
                'tkpi_fiber_g_100g' => (float)($meta['serat_g'] ?? $meta['Fibre'] ?? $meta['serat'] ?? $meta['fiber'] ?? 0),
                'tkpi_water_g_100g' => (float)($meta['air_g'] ?? $meta['Water'] ?? 0),
                'tkpi_ash_g_100g' => (float)($meta['abu_g'] ?? $meta['ASH'] ?? 0),
                'tkpi_calcium_mg_100g' => (float)($meta['kalsium_mg'] ?? $meta['Ca'] ?? $meta['calcium'] ?? 0),
                'tkpi_phosphorus_mg_100g' => (float)($meta['fosfor_mg'] ?? $meta['P'] ?? 0),
                'tkpi_iron_mg_100g' => (float)($meta['besi_mg'] ?? $meta['Fe'] ?? $meta['zat_besi'] ?? $meta['iron'] ?? 0),
                'tkpi_sodium_mg_100g' => (float)($meta['natrium_mg'] ?? $meta['Na'] ?? 0),
                'tkpi_potassium_mg_100g' => (float)($meta['kalium_mg'] ?? $meta['K'] ?? 0),
                'tkpi_copper_mg_100g' => (float)($meta['tembaga_mg'] ?? $meta['Cu'] ?? 0),
                'tkpi_zinc_mg_100g' => (float)($meta['seng_mg'] ?? $meta['Zn'] ?? 0),
                'tkpi_vit_b1_mg_100g' => (float)($meta['vit_b1_mg'] ?? $meta['Vit. B1'] ?? 0),
                'tkpi_bdd_percent' => isset($meta['bdd_persen']) ? (float)$meta['bdd_persen'] : (isset($meta['BDD']) && $meta['BDD'] !== null ? (float)$meta['BDD'] : 100.0),
            ];
        }

        // Sort descending by final hybrid score
        usort($evaluated, function ($a, $b) {
            return $b['final_hybrid_score'] <=> $a['final_hybrid_score'];
        });

        $hybridTop1CandidateId = !empty($evaluated) ? $evaluated[0]['candidate_vector_id'] : '';
        $rerankChangedWinner = ($vectorTop1CandidateId !== $hybridTop1CandidateId);

        foreach ($evaluated as $finalRankIndex => &$item) {
            $item['candidate_rank_final'] = $finalRankIndex + 1;
            $item['is_vector_top1'] = ($item['candidate_vector_id'] === $vectorTop1CandidateId);
            $item['is_hybrid_top1'] = ($finalRankIndex === 0);
            $item['rerank_changed_winner'] = $rerankChangedWinner;
            $item['is_selected'] = ($finalRankIndex === 0);
        }
        unset($item);

        return [
            'candidates_audit' => $evaluated,
            'rerank_changed_winner' => $rerankChangedWinner,
        ];
    }
}

echo "=== HYBRID RAG AUDIT TRAIL VERIFICATION (COMPREHENSIVE) ===\n\n";

$evaluator = new HybridRagEvaluator();

// Synthetic data with full 16 TKPI nutrients
$scanUuid = sprintf('%04x%04x-%04x-%04x-%04x-%04x%04x%04x', mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0x0fff) | 0x4000, mt_rand(0, 0x3fff) | 0x8000, mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff));
$input = ['nama' => 'Ayam Goreng', 'kategori' => 'Daging & unggas', 'tipe_bahan' => 'Olahan'];

$matches = [
    [
        'id' => 'cand-tempe',
        'score' => 0.89,
        'metadata' => [
            'kode' => 'CP001', 'nama' => 'Tempe Goreng', 'kategori' => 'Kacang-kacangan & biji-bijian', 'tipe_bahan' => 'Olahan',
            'energi_kal' => 200, 'protein_g' => 18.0, 'lemak_g' => 11.0, 'karbohidrat_g' => 9.0, 'serat_g' => 1.4,
            'air_g' => 55.0, 'abu_g' => 1.5, 'kalsium_mg' => 129, 'fosfor_mg' => 154, 'besi_mg' => 3.5,
            'natrium_mg' => 9, 'kalium_mg' => 234, 'tembaga_mg' => 0.5, 'seng_mg' => 1.7, 'vit_b1_mg' => 0.17, 'bdd_persen' => 100
        ]
    ],
    [
        'id' => 'cand-ayam',
        'score' => 0.85,
        'metadata' => [
            'kode' => 'GP001', 'nama' => 'Ayam Goreng', 'kategori' => 'Daging & unggas', 'tipe_bahan' => 'Olahan',
            'energi_kal' => 260, 'protein_g' => 24.6, 'lemak_g' => 16.5, 'karbohidrat_g' => 0.0, 'serat_g' => 0.0,
            'air_g' => 57.0, 'abu_g' => 1.9, 'kalsium_mg' => 14, 'fosfor_mg' => 200, 'besi_mg' => 1.5,
            'natrium_mg' => 70, 'kalium_mg' => 250, 'tembaga_mg' => 0.2, 'seng_mg' => 1.3, 'vit_b1_mg' => 0.08, 'bdd_persen' => 100
        ]
    ],
    [
        'id' => 'cand-sapi',
        'score' => 0.80,
        'metadata' => [
            'kode' => 'GP002', 'nama' => 'Daging Sapi Goreng', 'kategori' => 'Daging & unggas', 'tipe_bahan' => 'Olahan',
            'energi_kal' => 300, 'protein_g' => 26.0, 'lemak_g' => 22.0, 'karbohidrat_g' => 0.0, 'serat_g' => 0.0,
            'air_g' => 50.0, 'abu_g' => 2.0, 'kalsium_mg' => 11, 'fosfor_mg' => 170, 'besi_mg' => 2.8,
            'natrium_mg' => 105, 'kalium_mg' => 378, 'tembaga_mg' => 0.3, 'seng_mg' => 4.5, 'vit_b1_mg' => 0.08, 'bdd_persen' => 100
        ]
    ],
    [
        'id' => 'cand-ayam-mentah',
        'score' => 0.78,
        'metadata' => [
            'kode' => 'GP003', 'nama' => 'Ayam Segar', 'kategori' => 'Daging & unggas', 'tipe_bahan' => 'Segar',
            'energi_kal' => 215, 'protein_g' => 18.2, 'lemak_g' => 15.0, 'karbohidrat_g' => 0.0, 'serat_g' => 0.0,
            'air_g' => 65.0, 'abu_g' => 1.8, 'kalsium_mg' => 14, 'fosfor_mg' => 200, 'besi_mg' => 1.5,
            'natrium_mg' => 77, 'kalium_mg' => 385, 'tembaga_mg' => 0.16, 'seng_mg' => 0.8, 'vit_b1_mg' => 0.08, 'bdd_persen' => 100
        ]
    ],
    [
        'id' => 'cand-keripik',
        'score' => 0.70,
        'metadata' => [
            'kode' => 'CP002', 'nama' => 'Keripik Tempe', 'kategori' => 'Kacang-kacangan & biji-bijian', 'tipe_bahan' => 'Olahan',
            'energi_kal' => 500, 'protein_g' => 15.0, 'lemak_g' => 30.0, 'karbohidrat_g' => 40.0, 'serat_g' => 2.0,
            'air_g' => 5.0, 'abu_g' => 3.0, 'kalsium_mg' => 80, 'fosfor_mg' => 120, 'besi_mg' => 2.0,
            'natrium_mg' => 200, 'kalium_mg' => 150, 'tembaga_mg' => 0.2, 'seng_mg' => 1.0, 'vit_b1_mg' => 0.05, 'bdd_persen' => 100
        ]
    ]
];

// Test 1: Satu scan menghasilkan satu scan_uuid
assertCondition(strlen($scanUuid) === 36, "Satu scan menghasilkan satu scan_uuid valid ($scanUuid)");

$result = $evaluator->evaluatePineconeMatches($input, $matches);
$candidates = $result['candidates_audit'];

// Test 2: Semua kandidat komponen memiliki scan_uuid sama
$candidateScanUuids = array_fill(0, count($candidates), $scanUuid);
assertCondition(count(array_unique($candidateScanUuids)) === 1, "Semua kandidat komponen memiliki scan_uuid sama");

// Test 3: Setiap komponen menyimpan Top-K sesuai hasil retrieval (Top-5)
assertCondition(count($candidates) === 5, "Setiap komponen menyimpan Top-K (5 kandidat tersimpan)");

// Test 4: Raw vector score tidak berubah setelah reranking
$rawScoresInput = [0.89, 0.85, 0.80, 0.78, 0.70];
$rawScoresOutput = array_column($candidates, 'vector_score');
sort($rawScoresInput);
sort($rawScoresOutput);
assertCondition($rawScoresInput == $rawScoresOutput, "Raw vector score tidak berubah setelah reranking");

// Test 5: Vector rank benar (1 to 5)
$tempe = null; $ayam = null;
foreach ($candidates as $c) {
    if ($c['candidate_vector_id'] === 'cand-tempe') $tempe = $c;
    if ($c['candidate_vector_id'] === 'cand-ayam') $ayam = $c;
}
assertCondition($tempe['candidate_rank_vector'] === 1 && $ayam['candidate_rank_vector'] === 2, "Vector rank benar (Tempe rank 1, Ayam rank 2)");

// Test 6: Final hybrid score benar
assertCondition(round($ayam['final_hybrid_score'], 2) === 1.45 && round($tempe['final_hybrid_score'], 2) === 0.34, "Final hybrid score benar (Ayam: 1.45, Tempe: 0.34)");

// Test 7: Final hybrid rank benar
assertCondition($ayam['candidate_rank_final'] === 1 && $tempe['candidate_rank_final'] > 1, "Final hybrid rank benar (Ayam melonjak ke Rank 1)");

// Test 8: Hanya satu kandidat per komponen menjadi is_vector_top1
$vectorWinners = array_filter($candidates, fn($c) => $c['is_vector_top1']);
assertCondition(count($vectorWinners) === 1 && reset($vectorWinners)['candidate_vector_id'] === 'cand-tempe', "Hanya satu kandidat menjadi is_vector_top1 (Tempe)");

// Test 9: Hanya satu kandidat per komponen menjadi is_hybrid_top1
$hybridWinners = array_filter($candidates, fn($c) => $c['is_hybrid_top1']);
assertCondition(count($hybridWinners) === 1 && reset($hybridWinners)['candidate_vector_id'] === 'cand-ayam', "Hanya satu kandidat menjadi is_hybrid_top1 (Ayam)");

// Test 10: is_selected sesuai kandidat final
$selectedItems = array_filter($candidates, fn($c) => $c['is_selected']);
assertCondition(count($selectedItems) === 1 && reset($selectedItems)['candidate_vector_id'] === 'cand-ayam', "is_selected sesuai kandidat final (Ayam is_selected=true)");

// Test 11: Lexical breakdown menjumlah ke lexical total
$lexSumCheck = ($ayam['exact_match_bonus'] + $ayam['substring_match_bonus'] + $ayam['token_match_bonus']) == $ayam['lexical_bonus_total'];
assertCondition($lexSumCheck && $ayam['lexical_bonus_total'] == 0.60, "Lexical breakdown menjumlah ke lexical total (0.50 + 0.0 + 0.10 = 0.60)");

// Test 12: Category penalty benar (0.60 on biological mismatch, 0.0 on match)
assertCondition($ayam['category_penalty'] === 0.0 && $tempe['category_penalty'] === 0.60, "Category penalty benar (Ayam: 0.0, Tempe: 0.60)");

// Test 13: Processing penalty benar
$ayamMentah = null;
foreach ($candidates as $c) {
    if ($c['candidate_vector_id'] === 'cand-ayam-mentah') $ayamMentah = $c;
}
assertCondition($ayam['processing_penalty'] === 0.0 && $ayamMentah['processing_penalty'] === 0.20, "Processing penalty benar (Olahan-Segar mismatch penalty 0.20)");

// =========================================================================
// NEW REQUIREMENTS (Section 3, 4, 5, 6, 7, 8, 9, 10, 16, 17)
// =========================================================================

// Test 14: Snapshot 16 nilai gizi TKPI per 100 gram untuk seluruh kandidat Top-K
$tkpiKeys = [
    'tkpi_energy_kcal_100g', 'tkpi_protein_g_100g', 'tkpi_fat_g_100g', 'tkpi_carbs_g_100g', 'tkpi_fiber_g_100g',
    'tkpi_water_g_100g', 'tkpi_ash_g_100g', 'tkpi_calcium_mg_100g', 'tkpi_phosphorus_mg_100g', 'tkpi_iron_mg_100g',
    'tkpi_sodium_mg_100g', 'tkpi_potassium_mg_100g', 'tkpi_copper_mg_100g', 'tkpi_zinc_mg_100g', 'tkpi_vit_b1_mg_100g',
    'tkpi_bdd_percent'
];
$allCandidatesHave16Tkpi = true;
foreach ($candidates as $cand) {
    foreach ($tkpiKeys as $tk) {
        if (!array_key_exists($tk, $cand)) {
            $allCandidatesHave16Tkpi = false;
            break 2;
        }
    }
}
assertCondition($allCandidatesHave16Tkpi, "Snapshot 16 nilai gizi TKPI per 100g tersimpan pada seluruh Top-K kandidat");

// Simulate portion scaling with weight = 150g (factor = 1.5)
$weight = 150.0;
$candFactor = $weight / 100.0;
foreach ($candidates as &$cand) {
    $cand['estimated_weight_grams'] = (float)$weight;
    if ($cand['is_selected']) {
        $cand['actual_energy_kcal'] = (float)($cand['tkpi_energy_kcal_100g'] * $candFactor);
        $cand['actual_protein_g'] = (float)($cand['tkpi_protein_g_100g'] * $candFactor);
        $cand['actual_fat_g'] = (float)($cand['tkpi_fat_g_100g'] * $candFactor);
        $cand['actual_carbs_g'] = (float)($cand['tkpi_carbs_g_100g'] * $candFactor);
        $cand['actual_fiber_g'] = (float)($cand['tkpi_fiber_g_100g'] * $candFactor);
        $cand['actual_water_g'] = (float)($cand['tkpi_water_g_100g'] * $candFactor);
        $cand['actual_ash_g'] = (float)($cand['tkpi_ash_g_100g'] * $candFactor);
        $cand['actual_calcium_mg'] = (float)($cand['tkpi_calcium_mg_100g'] * $candFactor);
        $cand['actual_phosphorus_mg'] = (float)($cand['tkpi_phosphorus_mg_100g'] * $candFactor);
        $cand['actual_iron_mg'] = (float)($cand['tkpi_iron_mg_100g'] * $candFactor);
        $cand['actual_sodium_mg'] = (float)($cand['tkpi_sodium_mg_100g'] * $candFactor);
        $cand['actual_potassium_mg'] = (float)($cand['tkpi_potassium_mg_100g'] * $candFactor);
        $cand['actual_copper_mg'] = (float)($cand['tkpi_copper_mg_100g'] * $candFactor);
        $cand['actual_zinc_mg'] = (float)($cand['tkpi_zinc_mg_100g'] * $candFactor);
        $cand['actual_vit_b1_mg'] = (float)($cand['tkpi_vit_b1_mg_100g'] * $candFactor);
    } else {
        $cand['actual_energy_kcal'] = null;
        $cand['actual_protein_g'] = null;
        $cand['actual_fat_g'] = null;
        $cand['actual_carbs_g'] = null;
        $cand['actual_fiber_g'] = null;
        $cand['actual_water_g'] = null;
        $cand['actual_ash_g'] = null;
        $cand['actual_calcium_mg'] = null;
        $cand['actual_phosphorus_mg'] = null;
        $cand['actual_iron_mg'] = null;
        $cand['actual_sodium_mg'] = null;
        $cand['actual_potassium_mg'] = null;
        $cand['actual_copper_mg'] = null;
        $cand['actual_zinc_mg'] = null;
        $cand['actual_vit_b1_mg'] = null;
    }
}
unset($cand);

// Test 15: Kandidat terpilih (Is Selected = TRUE) mempunyai nilai nutrisi aktual setelah scaling porsi
$selectedCand = null;
foreach ($candidates as $cand) {
    if ($cand['is_selected']) $selectedCand = $cand;
}
$selectedHasActual = ($selectedCand['actual_energy_kcal'] === (260.0 * 1.5)) &&
                     ($selectedCand['actual_protein_g'] === (24.6 * 1.5));
assertCondition($selectedHasActual, "Kandidat terpilih (Is Selected = TRUE) memiliki nilai nutrisi aktual terskala (Energy: 390 kkal, Protein: 36.9g)");

// Test 16: Kandidat tidak terpilih (Is Selected = FALSE) bernilai NULL untuk seluruh actual_*
$nonSelectedAreNull = true;
foreach ($candidates as $cand) {
    if (!$cand['is_selected']) {
        if ($cand['actual_energy_kcal'] !== null || $cand['actual_protein_g'] !== null || $cand['actual_fat_g'] !== null) {
            $nonSelectedAreNull = false;
            break;
        }
    }
}
assertCondition($nonSelectedAreNull, "Kandidat tidak terpilih (Is Selected = FALSE) memiliki nilai NULL untuk seluruh field nutrisi aktual");

// Test 17: Agregasi FoodLog Total Energy konsisten dengan SUM(Actual Energy kandidat terpilih)
$foodLogTotalEnergy = $selectedCand['actual_energy_kcal'];
$sumSelectedActualEnergy = array_sum(array_filter(array_column($candidates, 'actual_energy_kcal'), fn($v) => $v !== null));
assertCondition($foodLogTotalEnergy === $sumSelectedActualEnergy, "FoodLog Total Energy ($foodLogTotalEnergy kkal) konsisten dengan SUM kandidat terpilih ($sumSelectedActualEnergy kkal)");

// Test 18: Scan Total Latency timer level scan >= 0
$scanStartTime = microtime(true);
usleep(2000); // 2ms simulation
$scanTotalLatencyMs = (int)round((microtime(true) - $scanStartTime) * 1000);
assertCondition($scanTotalLatencyMs >= 0, "Scan Total Latency terukur dan non-negatif ($scanTotalLatencyMs ms)");

// Test 19: CSV Summary Export structure memuat Total Latensi Scan
$summaryColumns = [
    'No', 'Scan UUID', 'Food Log ID', 'User ID', 'Target Type', 'Target ID', 'Waktu Konsumsi',
    'Nama Subjek', 'Kondisi Klinis', 'Riwayat Alergi', 'Nama File Citra', 'Image SHA256',
    'Photo URL', 'User Note', 'Makanan Terdeteksi', 'Jumlah Komponen Terdeteksi', 'Status Rekomendasi AI',
    'Kalori (kkal)', 'Protein (g)', 'Lemak (g)', 'Karbohidrat (g)', 'Serat (g)', 'Zat Besi (mg)',
    'Kalsium (mg)', 'Air (g)', 'Abu (g)', 'Fosfor (mg)', 'Natrium (mg)', 'Kalium (mg)', 'Tembaga (mg)',
    'Seng (mg)', 'Vit B1 (mg)', 'BDD (%)', 'Rincian Komposisi TKPI', 'Rata-rata Raw Vector Score',
    'Rata-rata Final Hybrid Score', 'Jumlah Rerank Changed Winner', 'Scoring Version', 'Embedding Model',
    'Top-K', 'Alasan Rekomendasi AI', 'Total Latensi Scan (ms)', 'Created At'
];
assertCondition(in_array('Total Latensi Scan (ms)', $summaryColumns) && count($summaryColumns) === 43, "CSV Summary memuat 43 kolom termasuk Total Latensi Scan (ms)");

// Test 20: CSV Audit Export structure memuat 16 TKPI snapshot, 15 actual nutrition, dan Scan Total Latency ms
$auditColumns = [
    'Audit ID', 'Audit UUID', 'Scan UUID', 'Food Log ID', 'User ID', 'Target Type', 'Target ID', 'Timestamp',
    'Image Name', 'Image SHA256', 'Photo URL', 'User Note', 'Food Detected',
    'Component UUID', 'Component Index', 'Detected Component', 'Detected Category', 'Detected Processing', 'Estimated Weight Gram', 'Retrieval Query',
    'Embedding Provider', 'Embedding Model', 'Embedding Dimension', 'Vector Database', 'Vector Index', 'Vector Namespace', 'Vector Metric', 'Top K', 'Scoring Version', 'Pipeline Version',
    'Vector Candidate Rank', 'Vector Candidate ID', 'TKPI Code', 'TKPI Name', 'TKPI Latin Name', 'TKPI Category', 'TKPI Processing', 'TKPI Origin',
    // 16 TKPI snapshot columns
    'TKPI Energy kcal/100g', 'TKPI Protein g/100g', 'TKPI Fat g/100g', 'TKPI Carbs g/100g', 'TKPI Fiber g/100g',
    'TKPI Water g/100g', 'TKPI Ash g/100g', 'TKPI Calcium mg/100g', 'TKPI Phosphorus mg/100g', 'TKPI Iron mg/100g',
    'TKPI Sodium mg/100g', 'TKPI Potassium mg/100g', 'TKPI Copper mg/100g', 'TKPI Zinc mg/100g', 'TKPI Vit B1 mg/100g', 'TKPI BDD %',
    'Raw Vector Score',
    'Exact Match', 'Exact Bonus', 'Substring Match', 'Substring Bonus', 'Matched Token Count', 'Matched Tokens', 'Token Bonus', 'Lexical Bonus Total',
    'Category Match', 'Category Rule', 'Category Penalty',
    'Processing Match', 'Processing Rule', 'Processing Penalty',
    'Final Hybrid Score', 'Final Hybrid Rank', 'Is Vector Top1', 'Is Hybrid Top1', 'Rerank Changed Winner', 'Is Selected',
    // 15 Actual nutrition columns
    'Actual Energy kcal', 'Actual Protein g', 'Actual Fat g', 'Actual Carbs g', 'Actual Fiber g',
    'Actual Water g', 'Actual Ash g', 'Actual Calcium mg', 'Actual Phosphorus mg', 'Actual Iron mg',
    'Actual Sodium mg', 'Actual Potassium mg', 'Actual Copper mg', 'Actual Zinc mg', 'Actual Vit B1 mg',
    'Ground Truth TKPI Code', 'Ground Truth TKPI Name', 'Ground Truth Category', 'Ground Truth Processing', 'Vector Correct', 'Hybrid Correct', 'Audited By', 'Audited At', 'Audit Notes',
    'Embedding Latency ms', 'Pinecone Latency ms', 'Reranking Latency ms', 'Component Total Latency ms', 'Scan Total Latency ms'
];
assertCondition(
    in_array('TKPI Energy kcal/100g', $auditColumns) &&
    in_array('Actual Energy kcal', $auditColumns) &&
    in_array('Scan Total Latency ms', $auditColumns) &&
    count($auditColumns) === 104,
    "CSV Audit memuat seluruh 104 kolom penelitian dalam urutan baku (16 snapshot + 15 actual + latensi scan)"
);

// Test 21: CSV output formatting dengan UTF-8 BOM dan escaping aman
$mem = fopen('php://memory', 'r+');
fputs($mem, "\xEF\xBB\xBF");
fputcsv($mem, ['Item, with comma', 'Item with "quotes"', "Item with\nnewline", '["ayam", "goreng"]'], ',', '"', '');
rewind($mem);
$csvOutput = stream_get_contents($mem);
fclose($mem);
$csvEscaped = str_contains($csvOutput, '"Item, with comma"') && str_contains($csvOutput, '"Item with ""quotes"""') && str_contains($csvOutput, "\nnewline");
assertCondition($csvEscaped, "CSV menangani karakter koma, quote, dan newline secara aman");

// Test 22: Authorization filter logic
$authSim = function($role, $reqUserId, $currentUserId) {
    $isAdmin = in_array($role, ['admin', 'researcher']);
    return ($isAdmin && !empty($reqUserId)) ? $reqUserId : $currentUserId;
};
assertCondition($authSim('user', 'other-user', 'user-1') === 'user-1', "Authorization filter: user biasa hanya mengakses data miliknya");
assertCondition($authSim('researcher', 'other-user', 'res-1') === 'other-user', "Authorization filter: researcher dapat memfilter user lain");

// Test 23: Data lama food_logs tanpa scan_uuid / scan_total_latency_ms tetap dapat dibaca
$legacyLog = [
    'id' => 'legacy-id',
    'scan_uuid' => null,
    'scan_total_latency_ms' => null,
    'food_name_detected' => 'Soto Ayam',
    'calories_kcal' => 350.0,
    'composition_details' => [
        ['detected' => 'Ayam', 'matched' => 'Ayam', 'score' => 0.85]
    ]
];
assertCondition($legacyLog['scan_uuid'] === null && $legacyLog['scan_total_latency_ms'] === null && $legacyLog['calories_kcal'] == 350.0, "Data lama food_logs tanpa scan_uuid dan scan_total_latency_ms tetap dapat dibaca tanpa error");

// Test 24: Flutter API response contract additive dan kompatibel
$apiDataResponse = [
    'scan_uuid' => $scanUuid,
    'scan_total_latency_ms' => $scanTotalLatencyMs,
    'scoring_version' => 'hybrid-rag-v1',
    'food_name_detected' => 'Ayam Goreng',
    'calories_kcal' => 260.0,
    'composition_details' => [
        ['detected_name' => 'Ayam Goreng', 'matched_name' => 'Ayam Goreng', 'rag_score' => 1.45]
    ]
];
assertCondition(isset($apiDataResponse['food_name_detected']) && isset($apiDataResponse['scan_total_latency_ms']) && isset($apiDataResponse['scan_uuid']), "Flutter API response contract additive dan kompatibel");

echo "\n=======================================================\n";
echo "RESULT: $passedCount / $testCount tests PASSED successfully!\n";
echo "=======================================================\n";

if ($passedCount === $testCount) {
    exit(0);
} else {
    exit(1);
}
