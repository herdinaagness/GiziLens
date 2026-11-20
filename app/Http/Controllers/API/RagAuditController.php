<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\RagAuditLog;
use Carbon\Carbon;
use Illuminate\Support\Facades\Validator;

class RagAuditController extends Controller
{
    /**
     * Display a paginated list of RAG audit logs with research filters.
     */
    public function index(Request $request)
    {
        $user = $request->user();
        $isAdmin = in_array(strtolower($user->role ?? ''), ['admin', 'researcher', 'superadmin']);

        $query = RagAuditLog::query();

        // Authorization constraint
        if ($isAdmin && $request->filled('user_id')) {
            $query->where('user_id', $request->input('user_id'));
        } else {
            $query->where('user_id', $user->id);
        }

        // Apply filters
        $this->applyFilters($query, $request);

        $perPage = min((int)$request->input('per_page', 50), 200);
        $logs = $query->orderBy('created_at', 'desc')->paginate($perPage);

        return response()->json([
            'message' => 'RAG audit logs retrieved successfully',
            'data' => $logs
        ]);
    }

    /**
     * Display the specified audit record.
     */
    public function show(Request $request, $id)
    {
        $user = $request->user();
        $isAdmin = in_array(strtolower($user->role ?? ''), ['admin', 'researcher', 'superadmin']);

        $query = RagAuditLog::where('id', $id);
        if (!$isAdmin) {
            $query->where('user_id', $user->id);
        }

        $record = $query->first();
        if (!$record) {
            return response()->json(['message' => 'Audit log not found'], 404);
        }

        return response()->json([
            'message' => 'Audit log retrieved successfully',
            'data' => $record
        ]);
    }

    /**
     * CSV 2: FULL RAG AUDIT DATASET (gizilens_rag_audit.csv)
     * Granularity: SATU BARIS = SATU KANDIDAT TKPI
     */
    public function export(Request $request)
    {
        $user = $request->user();
        $isAdmin = in_array(strtolower($user->role ?? ''), ['admin', 'researcher', 'superadmin']);

        $query = RagAuditLog::query();

        // Authorization check
        if ($isAdmin && $request->filled('user_id')) {
            $query->where('user_id', $request->input('user_id'));
        } else {
            $query->where('user_id', $user->id);
        }

        // Apply filters
        $this->applyFilters($query, $request);

        $csvFileName = 'gizilens_rag_audit_' . date('Ymd_His') . '.csv';

        $headers = [
            "Content-type" => "text/csv; charset=UTF-8",
            "Content-Disposition" => "attachment; filename=$csvFileName",
            "Pragma" => "no-cache",
            "Cache-Control" => "must-revalidate, post-check=0, pre-check=0",
            "Expires" => "0"
        ];

        // 65 Detailed Columns as specified in Master Prompt Section 23
        $columns = [
            // Identitas
            'Audit ID',
            'Audit UUID',
            'Scan UUID',
            'Food Log ID',
            'User ID',
            'Target Type',
            'Target ID',
            'Timestamp',

            // Input
            'Image Name',
            'Image SHA256',
            'Photo URL',
            'User Note',
            'Food Detected',

            // Komponen
            'Component UUID',
            'Component Index',
            'Detected Component',
            'Detected Category',
            'Detected Processing',
            'Estimated Weight Gram',
            'Retrieval Query',

            // Konfigurasi
            'Embedding Provider',
            'Embedding Model',
            'Embedding Dimension',
            'Vector Database',
            'Vector Index',
            'Vector Namespace',
            'Vector Metric',
            'Top K',
            'Scoring Version',
            'Pipeline Version',

            // Kandidat TKPI
            'Vector Candidate Rank',
            'Vector Candidate ID',
            'TKPI Code',
            'TKPI Name',
            'TKPI Latin Name',
            'TKPI Category',
            'TKPI Processing',
            'TKPI Origin',

            // TKPI NUTRITION SNAPSHOT / 100 G
            'TKPI Energy kcal/100g',
            'TKPI Protein g/100g',
            'TKPI Fat g/100g',
            'TKPI Carbs g/100g',
            'TKPI Fiber g/100g',
            'TKPI Water g/100g',
            'TKPI Ash g/100g',
            'TKPI Calcium mg/100g',
            'TKPI Phosphorus mg/100g',
            'TKPI Iron mg/100g',
            'TKPI Sodium mg/100g',
            'TKPI Potassium mg/100g',
            'TKPI Copper mg/100g',
            'TKPI Zinc mg/100g',
            'TKPI Vit B1 mg/100g',
            'TKPI BDD %',

            // Semantic Score
            'Raw Vector Score',

            // Lexical
            'Exact Match',
            'Exact Bonus',
            'Substring Match',
            'Substring Bonus',
            'Matched Token Count',
            'Matched Tokens',
            'Token Bonus',
            'Lexical Bonus Total',

            // Category Constraint
            'Category Match',
            'Category Rule',
            'Category Penalty',

            // Processing Constraint
            'Processing Match',
            'Processing Rule',
            'Processing Penalty',

            // Hybrid Result
            'Final Hybrid Score',
            'Final Hybrid Rank',
            'Is Vector Top1',
            'Is Hybrid Top1',
            'Rerank Changed Winner',
            'Is Selected',

            // ACTUAL NUTRITION AFTER PORTION SCALING
            'Actual Energy kcal',
            'Actual Protein g',
            'Actual Fat g',
            'Actual Carbs g',
            'Actual Fiber g',
            'Actual Water g',
            'Actual Ash g',
            'Actual Calcium mg',
            'Actual Phosphorus mg',
            'Actual Iron mg',
            'Actual Sodium mg',
            'Actual Potassium mg',
            'Actual Copper mg',
            'Actual Zinc mg',
            'Actual Vit B1 mg',

            // Ground Truth
            'Ground Truth TKPI Code',
            'Ground Truth TKPI Name',
            'Ground Truth Category',
            'Ground Truth Processing',
            'Vector Correct',
            'Hybrid Correct',
            'Audited By',
            'Audited At',
            'Audit Notes',

            // Performance
            'Embedding Latency ms',
            'Pinecone Latency ms',
            'Reranking Latency ms',
            'Component Total Latency ms',
            'Scan Total Latency ms'
        ];

        $callback = function() use ($query, $columns) {
            $file = fopen('php://output', 'w');
            // Write UTF-8 BOM for Microsoft Excel compatibility
            fputs($file, "\xEF\xBB\xBF");
            fputcsv($file, $columns);

            $query->orderBy('created_at', 'asc')
                  ->orderBy('scan_uuid', 'asc')
                  ->orderBy('component_index', 'asc')
                  ->orderBy('candidate_rank_final', 'asc')
                  ->chunk(500, function ($records) use ($file) {
                foreach ($records as $r) {
                    $matchedTokensJson = !empty($r->matched_tokens) ? json_encode($r->matched_tokens) : '[]';

                    fputcsv($file, [
                        // Identitas
                        $r->id,
                        $r->audit_uuid,
                        $r->scan_uuid,
                        $r->food_log_id ?? '-',
                        $r->user_id,
                        $r->target_type,
                        $r->target_id,
                        $r->created_at ? $r->created_at->format('Y-m-d H:i:s') : '-',

                        // Input
                        $r->image_name ?? '-',
                        $r->image_hash_sha256 ?? '-',
                        $r->photo_url ?? '-',
                        $r->user_notes ?? '-',
                        $r->food_name_detected ?? '-',

                        // Komponen
                        $r->component_uuid,
                        $r->component_index,
                        $r->detected_name,
                        $r->detected_category ?? '-',
                        $r->detected_processing ?? '-',
                        $r->estimated_weight_grams,
                        $r->retrieval_query,

                        // Konfigurasi
                        $r->embedding_provider,
                        $r->embedding_model,
                        $r->embedding_dimension,
                        $r->vector_database,
                        $r->vector_index,
                        $r->vector_namespace ?? '-',
                        $r->vector_metric,
                        $r->top_k,
                        $r->scoring_version,
                        $r->pipeline_version,

                        // Kandidat TKPI
                        $r->candidate_rank_vector,
                        $r->candidate_vector_id,
                        $r->tkpi_code ?? '-',
                        $r->tkpi_name,
                        $r->tkpi_latin_name ?? '-',
                        $r->tkpi_category ?? '-',
                        $r->tkpi_processing ?? '-',
                        $r->tkpi_origin ?? '-',

                        // TKPI Nutrition Snapshot / 100 G
                        $r->tkpi_energy_kcal_100g !== null ? $r->tkpi_energy_kcal_100g : '-',
                        $r->tkpi_protein_g_100g !== null ? $r->tkpi_protein_g_100g : '-',
                        $r->tkpi_fat_g_100g !== null ? $r->tkpi_fat_g_100g : '-',
                        $r->tkpi_carbs_g_100g !== null ? $r->tkpi_carbs_g_100g : '-',
                        $r->tkpi_fiber_g_100g !== null ? $r->tkpi_fiber_g_100g : '-',
                        $r->tkpi_water_g_100g !== null ? $r->tkpi_water_g_100g : '-',
                        $r->tkpi_ash_g_100g !== null ? $r->tkpi_ash_g_100g : '-',
                        $r->tkpi_calcium_mg_100g !== null ? $r->tkpi_calcium_mg_100g : '-',
                        $r->tkpi_phosphorus_mg_100g !== null ? $r->tkpi_phosphorus_mg_100g : '-',
                        $r->tkpi_iron_mg_100g !== null ? $r->tkpi_iron_mg_100g : '-',
                        $r->tkpi_sodium_mg_100g !== null ? $r->tkpi_sodium_mg_100g : '-',
                        $r->tkpi_potassium_mg_100g !== null ? $r->tkpi_potassium_mg_100g : '-',
                        $r->tkpi_copper_mg_100g !== null ? $r->tkpi_copper_mg_100g : '-',
                        $r->tkpi_zinc_mg_100g !== null ? $r->tkpi_zinc_mg_100g : '-',
                        $r->tkpi_vit_b1_mg_100g !== null ? $r->tkpi_vit_b1_mg_100g : '-',
                        $r->tkpi_bdd_percent !== null ? $r->tkpi_bdd_percent : '-',

                        // Semantic Score
                        $r->vector_score,

                        // Lexical
                        $r->exact_match ? 'TRUE' : 'FALSE',
                        $r->exact_match_bonus,
                        $r->substring_match ? 'TRUE' : 'FALSE',
                        $r->substring_match_bonus,
                        $r->matched_token_count,
                        $matchedTokensJson,
                        $r->token_match_bonus,
                        $r->lexical_bonus_total,

                        // Category Constraint
                        $r->category_match ? 'TRUE' : 'FALSE',
                        $r->category_rule_applied,
                        $r->category_penalty,

                        // Processing Constraint
                        $r->processing_match ? 'TRUE' : 'FALSE',
                        $r->processing_rule_applied,
                        $r->processing_penalty,

                        // Hybrid Result
                        $r->final_hybrid_score,
                        $r->candidate_rank_final,
                        $r->is_vector_top1 ? 'TRUE' : 'FALSE',
                        $r->is_hybrid_top1 ? 'TRUE' : 'FALSE',
                        $r->rerank_changed_winner ? 'TRUE' : 'FALSE',
                        $r->is_selected ? 'TRUE' : 'FALSE',

                        // ACTUAL NUTRITION AFTER PORTION SCALING
                        $r->actual_energy_kcal !== null ? $r->actual_energy_kcal : '-',
                        $r->actual_protein_g !== null ? $r->actual_protein_g : '-',
                        $r->actual_fat_g !== null ? $r->actual_fat_g : '-',
                        $r->actual_carbs_g !== null ? $r->actual_carbs_g : '-',
                        $r->actual_fiber_g !== null ? $r->actual_fiber_g : '-',
                        $r->actual_water_g !== null ? $r->actual_water_g : '-',
                        $r->actual_ash_g !== null ? $r->actual_ash_g : '-',
                        $r->actual_calcium_mg !== null ? $r->actual_calcium_mg : '-',
                        $r->actual_phosphorus_mg !== null ? $r->actual_phosphorus_mg : '-',
                        $r->actual_iron_mg !== null ? $r->actual_iron_mg : '-',
                        $r->actual_sodium_mg !== null ? $r->actual_sodium_mg : '-',
                        $r->actual_potassium_mg !== null ? $r->actual_potassium_mg : '-',
                        $r->actual_copper_mg !== null ? $r->actual_copper_mg : '-',
                        $r->actual_zinc_mg !== null ? $r->actual_zinc_mg : '-',
                        $r->actual_vit_b1_mg !== null ? $r->actual_vit_b1_mg : '-',

                        // Ground Truth
                        $r->ground_truth_tkpi_code ?? '-',
                        $r->ground_truth_tkpi_name ?? '-',
                        $r->ground_truth_category ?? '-',
                        $r->ground_truth_processing ?? '-',
                        $r->is_correct_vector !== null ? ($r->is_correct_vector ? 'TRUE' : 'FALSE') : '-',
                        $r->is_correct_hybrid !== null ? ($r->is_correct_hybrid ? 'TRUE' : 'FALSE') : '-',
                        $r->audited_by ?? '-',
                        $r->audited_at ? $r->audited_at->format('Y-m-d H:i:s') : '-',
                        $r->audit_notes ?? '-',

                        // Performance
                        $r->embedding_latency_ms ?? '-',
                        $r->pinecone_latency_ms ?? '-',
                        $r->reranking_latency_ms ?? '-',
                        $r->component_total_latency_ms ?? '-',
                        $r->scan_total_latency_ms ?? '-'
                    ]);
                }
            });

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Update researcher ground truth annotations.
     * Guaranteed to preserve runtime scores and rankings immutably.
     */
    public function updateGroundTruth(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'ground_truth_tkpi_code' => 'nullable|string|max:50',
            'ground_truth_tkpi_name' => 'nullable|string|max:255',
            'ground_truth_category' => 'nullable|string|max:100',
            'ground_truth_processing' => 'nullable|string|max:100',
            'is_correct_vector' => 'nullable|boolean',
            'is_correct_hybrid' => 'nullable|boolean',
            'audited_by' => 'nullable|string|max:100',
            'audit_notes' => 'nullable|string|max:1000',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $record = RagAuditLog::find($id);
        if (!$record) {
            return response()->json(['message' => 'Audit log record not found'], 404);
        }

        // Only update ground truth fields; never overwrite runtime data
        $updateData = [];
        if ($request->has('ground_truth_tkpi_code')) {
            $updateData['ground_truth_tkpi_code'] = $request->input('ground_truth_tkpi_code');
        }
        if ($request->has('ground_truth_tkpi_name')) {
            $updateData['ground_truth_tkpi_name'] = $request->input('ground_truth_tkpi_name');
        }
        if ($request->has('ground_truth_category')) {
            $updateData['ground_truth_category'] = $request->input('ground_truth_category');
        }
        if ($request->has('ground_truth_processing')) {
            $updateData['ground_truth_processing'] = $request->input('ground_truth_processing');
        }
        if ($request->has('is_correct_vector')) {
            $updateData['is_correct_vector'] = $request->boolean('is_correct_vector');
        }
        if ($request->has('is_correct_hybrid')) {
            $updateData['is_correct_hybrid'] = $request->boolean('is_correct_hybrid');
        }
        if ($request->has('audited_by')) {
            $updateData['audited_by'] = $request->input('audited_by');
        }
        if ($request->has('audit_notes')) {
            $updateData['audit_notes'] = $request->input('audit_notes');
        }
        $updateData['audited_at'] = Carbon::now();

        $record->update($updateData);

        return response()->json([
            'message' => 'Ground truth updated successfully without altering runtime retrieval data',
            'data' => $record
        ]);
    }

    /**
     * Helper to apply research filters across list and export.
     */
    private function applyFilters($query, Request $request)
    {
        if ($request->filled('start_date')) {
            $query->whereDate('created_at', '>=', $request->input('start_date'));
        }
        if ($request->filled('end_date')) {
            $query->whereDate('created_at', '<=', $request->input('end_date'));
        }
        if ($request->filled('scan_uuid')) {
            $query->where('scan_uuid', $request->input('scan_uuid'));
        }
        if ($request->filled('food_log_id')) {
            $query->where('food_log_id', $request->input('food_log_id'));
        }
        if ($request->filled('target_type')) {
            $query->where('target_type', $request->input('target_type'));
        }
        if ($request->filled('scoring_version')) {
            $query->where('scoring_version', $request->input('scoring_version'));
        }
        if ($request->filled('is_selected')) {
            $query->where('is_selected', $request->boolean('is_selected'));
        }
        if ($request->filled('is_correct_hybrid')) {
            $query->where('is_correct_hybrid', $request->boolean('is_correct_hybrid'));
        }
    }
}
