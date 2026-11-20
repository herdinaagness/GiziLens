<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use App\Http\Controllers\API\ScanController;

class HybridRagScoringTest extends TestCase
{
    private ScanController $controller;

    protected function setUp(): void
    {
        parent::setUp();
        $this->controller = new ScanController();
    }

    /**
     * Test 11 & 12 & 13: Exact match lexical bonus, category penalty, and processing penalty
     */
    public function test_scoring_formula_breakdown_and_penalties()
    {
        $input = [
            'nama' => 'Ayam Goreng',
            'kategori' => 'Daging & unggas',
            'tipe_bahan' => 'Olahan'
        ];

        $matches = [
            [
                'id' => 'cand-tempe',
                'score' => 0.89,
                'metadata' => [
                    'nama' => 'Tempe Goreng',
                    'kategori' => 'Kacang-kacangan & biji-bijian',
                    'tipe_bahan' => 'Olahan',
                    'kalori' => 193,
                    'protein' => 18,
                ]
            ],
            [
                'id' => 'cand-ayam',
                'score' => 0.85,
                'metadata' => [
                    'nama' => 'Ayam Goreng',
                    'kategori' => 'Daging & unggas',
                    'tipe_bahan' => 'Olahan',
                    'kalori' => 260,
                    'protein' => 20,
                ]
            ]
        ];

        $result = $this->controller->evaluatePineconeMatches($input, $matches);
        $candidates = $result['candidates_audit'];

        $this->assertCount(2, $candidates);

        // Find candidate audit items
        $ayam = collect($candidates)->firstWhere('candidate_vector_id', 'cand-ayam');
        $tempe = collect($candidates)->firstWhere('candidate_vector_id', 'cand-tempe');

        // Verify Raw Vector Scores are completely unchanged (Rule 4)
        $this->assertEquals(0.85, $ayam['vector_score']);
        $this->assertEquals(0.89, $tempe['vector_score']);

        // Vector rankings (Rule 5)
        $this->assertEquals(1, $tempe['candidate_rank_vector']);
        $this->assertEquals(2, $ayam['candidate_rank_vector']);

        // Lexical bonus breakdown (Rule 11)
        // Ayam: exact match (+0.50) + word tokens ("ayam", "goreng" -> 2 * 0.05 = 0.10) => 0.60
        $this->assertTrue($ayam['exact_match']);
        $this->assertEquals(0.50, $ayam['exact_match_bonus']);
        $this->assertEquals(2, $ayam['matched_token_count']);
        $this->assertEquals(0.10, $ayam['token_match_bonus']);
        $this->assertEquals(0.60, $ayam['lexical_bonus_total']);
        $this->assertEquals(
            $ayam['exact_match_bonus'] + $ayam['substring_match_bonus'] + $ayam['token_match_bonus'],
            $ayam['lexical_bonus_total']
        );

        // Category Penalty (Rule 12)
        // Ayam: Daging & unggas matched with Daging & unggas -> 0.0 penalty
        $this->assertTrue($ayam['category_match']);
        $this->assertEquals(0.0, $ayam['category_penalty']);
        $this->assertEquals('MATCH', $ayam['category_rule_applied']);

        // Tempe: Daging & unggas matched with Kacang-kacangan -> mismatch penalty 0.60
        $this->assertFalse($tempe['category_match']);
        $this->assertEquals(0.60, $tempe['category_penalty']);
        $this->assertEquals('MISMATCH', $tempe['category_rule_applied']);

        // Processing Penalty (Rule 13)
        // Both are Olahan -> 0.0 penalty
        $this->assertTrue($ayam['processing_match']);
        $this->assertEquals(0.0, $ayam['processing_penalty']);

        // Final Hybrid Scores (Rule 6)
        // Ayam: 0.85 + 0.60 - 0.0 - 0.0 = 1.45
        // Tempe: 0.89 + 0.05 - 0.60 - 0.0 = 0.34
        $this->assertEquals(1.45, round($ayam['final_hybrid_score'], 2));
        $this->assertEquals(0.34, round($tempe['final_hybrid_score'], 2));

        // Final Rankings (Rule 7)
        $this->assertEquals(1, $ayam['candidate_rank_final']);
        $this->assertEquals(2, $tempe['candidate_rank_final']);

        // Single Top-1 flags (Rule 8 & 9 & 10)
        $this->assertTrue($tempe['is_vector_top1']);
        $this->assertFalse($ayam['is_vector_top1']);

        $this->assertTrue($ayam['is_hybrid_top1']);
        $this->assertFalse($tempe['is_hybrid_top1']);

        $this->assertTrue($ayam['is_selected']);
        $this->assertFalse($tempe['is_selected']);

        // Rerank changed winner detection
        $this->assertTrue($result['rerank_changed_winner']);
        $this->assertTrue($ayam['rerank_changed_winner']);
        $this->assertTrue($tempe['rerank_changed_winner']);

        // Selected match is indeed Ayam
        $this->assertEquals('cand-ayam', $result['selected_match']['id']);
    }

    /**
     * Test processing discrepancy penalty (Segar vs Olahan)
     */
    public function test_processing_discrepancy_penalty()
    {
        $input = [
            'nama' => 'Ikan Segar',
            'kategori' => 'Ikan, kerang & udang',
            'tipe_bahan' => 'Segar'
        ];

        $matches = [
            [
                'id' => 'cand-keripik',
                'score' => 0.88,
                'metadata' => [
                    'nama' => 'Keripik Ikan',
                    'kategori' => 'Ikan, kerang & udang',
                    'tipe_bahan' => 'Olahan',
                ]
            ],
            [
                'id' => 'cand-ikan-mas',
                'score' => 0.84,
                'metadata' => [
                    'nama' => 'Ikan Mas Segar',
                    'kategori' => 'Ikan, kerang & udang',
                    'tipe_bahan' => 'Segar',
                ]
            ]
        ];

        $result = $this->controller->evaluatePineconeMatches($input, $matches);
        $candidates = $result['candidates_audit'];

        $keripik = collect($candidates)->firstWhere('candidate_vector_id', 'cand-keripik');
        $ikanMas = collect($candidates)->firstWhere('candidate_vector_id', 'cand-ikan-mas');

        // Keripik receives processing penalty 0.20
        $this->assertFalse($keripik['processing_match']);
        $this->assertEquals(0.20, $keripik['processing_penalty']);
        $this->assertEquals('FRESH_TO_PROCESSED', $keripik['processing_rule_applied']);

        // Ikan Mas receives no penalty
        $this->assertTrue($ikanMas['processing_match']);
        $this->assertEquals(0.0, $ikanMas['processing_penalty']);
    }
}
