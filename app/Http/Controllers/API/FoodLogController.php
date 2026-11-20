<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\FoodLog;
use App\Models\RagAuditLog;
use Carbon\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class FoodLogController extends Controller
{
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'target_type' => 'required|in:MOTHER,CHILD',
            'target_id' => 'required|uuid',
            'meal_time' => 'required|date',
            'food_name_detected' => 'required|string|max:255',
            'recommendation_status' => 'required|string',
            'calories_kcal' => 'required|numeric',
            'scan_uuid' => 'nullable|uuid',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $photoUrl = $request->input('photo_url');
        $imageName = $request->input('image_name');
        if (empty($imageName) && !empty($photoUrl)) {
            $imageName = basename(parse_url($photoUrl, PHP_URL_PATH));
        }

        $scanUuid = $request->input('scan_uuid');
        if (empty($scanUuid)) {
            $scanUuid = (string) Str::uuid();
        }

        $scanTotalLatency = $request->input('scan_total_latency_ms');
        if ($scanTotalLatency === null && $scanUuid) {
            $scanTotalLatency = RagAuditLog::where('scan_uuid', $scanUuid)->value('scan_total_latency_ms');
        }

        $foodLog = FoodLog::create([
            'scan_uuid' => $scanUuid,
            'user_id' => $request->user()->id,
            'target_type' => $request->input('target_type'),
            'target_id' => $request->input('target_id'),
            'meal_time' => Carbon::parse($request->input('meal_time')),
            'photo_url' => $photoUrl,
            'image_name' => $imageName,
            'food_name_detected' => $request->input('food_name_detected'),
            'notes' => $request->input('notes'),
            'user_notes' => $request->input('user_notes', $request->input('user_note')),
            'recommendation_status' => $request->input('recommendation_status'),
            'composition_details' => $request->input('composition_details', []),
            'calories_kcal' => $request->input('calories_kcal', 0),
            'protein_g' => $request->input('protein_g', 0),
            'fat_g' => $request->input('fat_g', 0),
            'carbs_g' => $request->input('carbs_g', 0),
            'fiber_g' => $request->input('fiber_g', 0),
            'iron_mg' => $request->input('iron_mg', 0),
            'calcium_mg' => $request->input('calcium_mg', 0),
            'water_g' => $request->input('water_g', 0),
            'ash_g' => $request->input('ash_g', 0),
            'phosphorus_mg' => $request->input('phosphorus_mg', 0),
            'sodium_mg' => $request->input('sodium_mg', 0),
            'potassium_mg' => $request->input('potassium_mg', 0),
            'copper_mg' => $request->input('copper_mg', 0),
            'zinc_mg' => $request->input('zinc_mg', 0),
            'vit_b1_mg' => $request->input('vit_b1_mg', 0),
            'bdd_persen' => $request->input('bdd_persen'),
            'scan_total_latency_ms' => $scanTotalLatency,
        ]);

        // Link any prior RAG audit records associated with this scan_uuid to this food_log
        if ($scanUuid) {
            RagAuditLog::where('scan_uuid', $scanUuid)->update([
                'food_log_id' => $foodLog->id,
            ]);
        }

        return response()->json([
            'message' => 'Food log successfully saved',
            'data' => $foodLog
        ], 201);
    }

    public function getSummary(Request $request)
    {
        $query = FoodLog::where('user_id', $request->user()->id);

        if ($request->has('target_type')) {
            $query->where('target_type', $request->target_type);
        }

        if ($request->has('target_id')) {
            $query->where('target_id', $request->target_id);
        }

        $baseQuery = clone $query;
        $isDashboardRequest = !$request->has('date') && !$request->has('start_date') && !$request->boolean('all') && $request->input('period') !== 'all';

        if ($request->boolean('all') || $request->input('period') === 'all') {
            // Tab 'Semua': tidak difilter tanggal (menampilkan seluruh riwayat)
        } else if ($request->has('start_date') && $request->has('end_date')) {
            $query->whereDate('meal_time', '>=', $request->start_date)
                  ->whereDate('meal_time', '<=', $request->end_date);
        } else if ($request->has('date')) {
            $query->whereDate('meal_time', $request->date);
        } else {
            $query->whereDate('meal_time', Carbon::today());
        }

        $orderDirection = ($request->boolean('all') || $request->input('period') === 'all') ? 'desc' : 'asc';
        $logs = $query->orderBy('meal_time', $orderDirection)->get();

        $totalCalories = $logs->sum('calories_kcal');
        $totalProtein = $logs->sum('protein_g');
        $totalFat = $logs->sum('fat_g');
        $totalCarbs = $logs->sum('carbs_g');
        $totalFiber = $logs->sum('fiber_g');
        $totalIron = $logs->sum('iron_mg');
        $totalCalcium = $logs->sum('calcium_mg');
        $totalWater = $logs->sum('water_g');
        $totalAsh = $logs->sum('ash_g');
        $totalPhosphorus = $logs->sum('phosphorus_mg');
        $totalSodium = $logs->sum('sodium_mg');
        $totalPotassium = $logs->sum('potassium_mg');
        $totalCopper = $logs->sum('copper_mg');
        $totalZinc = $logs->sum('zinc_mg');
        $totalVitB1 = $logs->sum('vit_b1_mg');

        if ($isDashboardRequest) {
            $recentMeals = $baseQuery->orderBy('meal_time', 'desc')->take(5)->get();
        } else {
            $recentMeals = $logs;
        }

        return response()->json([
            'message' => 'Summary retrieved successfully',
            'summary' => [
                'current_calories' => $totalCalories,
                'protein_g' => $totalProtein,
                'fat_g' => $totalFat,
                'carbs_g' => $totalCarbs,
                'fiber_g' => $totalFiber,
                'iron_mg' => $totalIron,
                'calcium_mg' => $totalCalcium,
                'water_g' => $totalWater,
                'ash_g' => $totalAsh,
                'phosphorus_mg' => $totalPhosphorus,
                'sodium_mg' => $totalSodium,
                'potassium_mg' => $totalPotassium,
                'copper_mg' => $totalCopper,
                'zinc_mg' => $totalZinc,
                'vit_b1_mg' => $totalVitB1,
            ],
            'recent_meals' => $recentMeals
        ]);
    }

    public function index(Request $request)
    {
        $query = FoodLog::where('user_id', $request->user()->id);

        if ($request->has('target_type')) {
            $query->where('target_type', $request->target_type);
        }

        if ($request->has('target_id')) {
            $query->where('target_id', $request->target_id);
        }

        $logs = $query->orderBy('meal_time', 'desc')->get();

        return response()->json([
            'message' => 'Food logs retrieved successfully',
            'data' => $logs
        ]);
    }

    public function update(Request $request, $id)
    {
        $log = FoodLog::where('user_id', $request->user()->id)->find($id);

        if (!$log) {
            return response()->json(['message' => 'Food log not found'], 404);
        }

        $validator = Validator::make($request->all(), [
            'notes' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $log->update([
            'notes' => $request->notes
        ]);

        return response()->json([
            'message' => 'Food log notes updated successfully',
            'data' => $log
        ]);
    }

    public function destroy(Request $request, $id)
    {
        $log = FoodLog::where('user_id', $request->user()->id)->find($id);

        if (!$log) {
            return response()->json(['message' => 'Food log not found'], 404);
        }

        $log->delete();

        return response()->json([
            'message' => 'Food log deleted successfully'
        ]);
    }

    /**
     * CSV 1: SCAN SUMMARY DATASET (gizilens_scan_summary.csv)
     * Granularity: SATU BARIS = SATU SCAN
     */
    public function exportCsv(Request $request)
    {
        $user = $request->user();
        $isAdmin = in_array(strtolower($user->role ?? ''), ['admin', 'researcher', 'superadmin']);

        $query = FoodLog::with(['ragAuditLogs']);

        // Authorization check: non-admin only sees own records
        if ($isAdmin && $request->filled('user_id')) {
            $query->where('user_id', $request->input('user_id'));
        } else {
            $query->where('user_id', $user->id);
        }

        if ($request->filled('scan_uuid')) {
            $query->where('scan_uuid', $request->input('scan_uuid'));
        }
        if ($request->filled('food_log_id')) {
            $query->where('id', $request->input('food_log_id'));
        }
        if ($request->filled('target_type')) {
            $query->where('target_type', $request->input('target_type'));
        }
        if ($request->filled('target_id')) {
            $query->where('target_id', $request->input('target_id'));
        }
        if ($request->filled('start_date')) {
            $query->whereDate('meal_time', '>=', $request->input('start_date'));
        }
        if ($request->filled('end_date')) {
            $query->whereDate('meal_time', '<=', $request->input('end_date'));
        }

        $logs = $query->orderBy('meal_time', 'asc')->get();

        // Load profile info
        $motherProfile = \App\Models\MotherProfile::where('user_id', $user->id)->first();
        $childrenProfiles = \App\Models\ChildProfile::where('user_id', $user->id)->get()->keyBy('id');

        $csvFileName = 'gizilens_scan_summary_' . date('Ymd_His') . '.csv';

        $headers = [
            "Content-type" => "text/csv; charset=UTF-8",
            "Content-Disposition" => "attachment; filename=$csvFileName",
            "Pragma" => "no-cache",
            "Cache-Control" => "must-revalidate, post-check=0, pre-check=0",
            "Expires" => "0"
        ];

        // 34 Standard Research Columns as defined in Master Prompt Section 22
        $columns = [
            'No',
            'Scan UUID',
            'Food Log ID',
            'User ID',
            'Target Type',
            'Target ID',
            'Waktu Konsumsi',
            'Nama Subjek',
            'Kondisi Klinis',
            'Riwayat Alergi',
            'Nama File Citra',
            'Image SHA256',
            'Photo URL',
            'User Note',
            'Makanan Terdeteksi',
            'Jumlah Komponen Terdeteksi',
            'Status Rekomendasi AI',
            'Kalori (kkal)',
            'Protein (g)',
            'Lemak (g)',
            'Karbohidrat (g)',
            'Serat (g)',
            'Zat Besi (mg)',
            'Kalsium (mg)',
            'Air (g)',
            'Abu (g)',
            'Fosfor (mg)',
            'Natrium (mg)',
            'Kalium (mg)',
            'Tembaga (mg)',
            'Seng (mg)',
            'Vit B1 (mg)',
            'BDD (%)',
            'Rincian Komposisi TKPI',
            'Rata-rata Raw Vector Score',
            'Rata-rata Final Hybrid Score',
            'Jumlah Rerank Changed Winner',
            'Scoring Version',
            'Embedding Model',
            'Top-K',
            'Alasan Rekomendasi AI',
            'Total Latensi Scan (ms)',
            'Created At'
        ];

        $callback = function() use ($logs, $columns, $motherProfile, $childrenProfiles, $user) {
            $file = fopen('php://output', 'w');
            // Write UTF-8 BOM so Excel opens with proper encoding
            fputs($file, "\xEF\xBB\xBF");
            fputcsv($file, $columns);

            $no = 1;
            foreach ($logs as $log) {
                // Determine target name, clinical condition, allergies
                $subjectName = $user->name ?? 'Ibu';
                $condition = '-';
                $allergies = 'Tidak Ada';

                if ($log->target_type === 'MOTHER') {
                    $subjectName = ($motherProfile && $motherProfile->full_name) ? $motherProfile->full_name : ($user->name ?? 'Ibu');
                    $condition = $motherProfile ? $motherProfile->status : '-';
                    $allergies = ($motherProfile && !empty($motherProfile->allergies)) ? implode(', ', $motherProfile->allergies) : 'Tidak Ada';
                } elseif ($log->target_type === 'CHILD') {
                    $child = $childrenProfiles->get($log->target_id);
                    if ($child) {
                        $subjectName = $child->name;
                        $ageMonths = Carbon::parse($child->birth_date)->diffInMonths(Carbon::now());
                        $condition = "Anak Balita ({$ageMonths} Bulan)";
                        $allergies = !empty($child->allergies) ? implode(', ', $child->allergies) : 'Tidak Ada';
                    }
                }

                // Composition Details & Summary Strings
                $compositionDetails = $log->composition_details ?? [];
                $compositionStrings = [];
                $componentCount = is_array($compositionDetails) ? count($compositionDetails) : 0;

                if (is_array($compositionDetails)) {
                    foreach ($compositionDetails as $item) {
                        $detected = $item['detected_name'] ?? ($item['detected'] ?? '-');
                        $detKat = $item['detected_category'] ?? ($item['detected_kategori'] ?? '');
                        $detType = $item['detected_processing'] ?? ($item['detected_tipe_bahan'] ?? '');
                        $matched = $item['matched_name'] ?? ($item['matched'] ?? '-');
                        $matKat = $item['kategori'] ?? '';
                        $matType = $item['tipe_bahan'] ?? '';
                        $score = $item['rag_score'] ?? ($item['score'] ?? null);
                        $vecScore = $item['vector_score'] ?? null;
                        $bonLek = $item['bonus_leksikal'] ?? ($item['bonus_score'] ?? null);
                        $penKat = $item['penalti_kategori'] ?? null;
                        $penBntk = $item['penalti_bentuk'] ?? null;
                        $weight = $item['weight_grams'] ?? ($item['berat'] ?? 0);
                        $cal = $item['calories_kcal'] ?? ($item['kalori'] ?? 0);

                        $scoreFormula = "S_final: " . ($score !== null ? $score : '-');
                        if ($vecScore !== null) {
                            $scoreFormula .= " [S_vec: {$vecScore} + B_lek: " . ($bonLek ?? 0) . " - P_kat: " . ($penKat ?? 0) . " - P_bntk: " . ($penBntk ?? 0) . "]";
                        }

                        $detMeta = !empty($detKat) ? "[$detKat" . (!empty($detType) ? "|$detType" : "") . "]" : "";
                        $matMeta = !empty($matKat) ? "[$matKat" . (!empty($matType) ? "|$matType" : "") . "]" : "";

                        $compositionStrings[] = trim("$detected $detMeta") . " -> " . trim("$matched $matMeta") . " ($scoreFormula, {$weight}g, {$cal} kkal)";
                    }
                }
                $compositionSummary = implode("; ", $compositionStrings);

                // Audit Aggregations from related ragAuditLogs (or fallback from composition_details)
                $auditLogs = $log->ragAuditLogs ?? collect();
                $selectedAudits = $auditLogs->where('is_selected', true);

                $imageSha256 = '-';
                $avgVectorScore = '-';
                $avgHybridScore = '-';
                $rerankChangedCount = 0;
                $scoringVersion = 'hybrid-rag-v1';
                $embeddingModel = env('OPENROUTER_EMBEDDING_MODEL', 'openai/text-embedding-3-small');
                $topK = 5;

                if ($selectedAudits->count() > 0) {
                    $firstAudit = $selectedAudits->first();
                    $imageSha256 = $firstAudit->image_hash_sha256 ?? '-';
                    $avgVectorScore = round($selectedAudits->avg('vector_score'), 4);
                    $avgHybridScore = round($selectedAudits->avg('final_hybrid_score'), 4);
                    $rerankChangedCount = $selectedAudits->where('rerank_changed_winner', true)->count();
                    $scoringVersion = $firstAudit->scoring_version ?? 'hybrid-rag-v1';
                    $embeddingModel = $firstAudit->embedding_model ?? $embeddingModel;
                    $topK = $firstAudit->top_k ?? 5;
                } elseif (is_array($compositionDetails) && count($compositionDetails) > 0) {
                    // Fallback for legacy logs without separate rag_audit_logs rows
                    $vecScores = array_filter(array_column($compositionDetails, 'vector_score'), 'is_numeric');
                    $ragScores = array_filter(array_column($compositionDetails, 'rag_score'), 'is_numeric');
                    if (count($vecScores) > 0) {
                        $avgVectorScore = round(array_sum($vecScores) / count($vecScores), 4);
                    }
                    if (count($ragScores) > 0) {
                        $avgHybridScore = round(array_sum($ragScores) / count($ragScores), 4);
                    }
                }

                $imageName = $log->image_name ?? ($log->photo_url ? basename(parse_url($log->photo_url, PHP_URL_PATH)) : '-');
                $userNotes = $log->user_notes ?? '-';

                fputcsv($file, [
                    $no++,
                    $log->scan_uuid ?? '-',
                    $log->id,
                    $log->user_id,
                    $log->target_type,
                    $log->target_id,
                    $log->meal_time ? $log->meal_time->format('Y-m-d H:i:s') : '-',
                    $subjectName,
                    $condition,
                    $allergies,
                    $imageName,
                    $imageSha256,
                    $log->photo_url ?? '-',
                    $userNotes,
                    $log->food_name_detected,
                    $componentCount,
                    $log->recommendation_status,
                    $log->calories_kcal,
                    $log->protein_g,
                    $log->fat_g,
                    $log->carbs_g,
                    $log->fiber_g,
                    $log->iron_mg,
                    $log->calcium_mg,
                    $log->water_g,
                    $log->ash_g,
                    $log->phosphorus_mg,
                    $log->sodium_mg,
                    $log->potassium_mg,
                    $log->copper_mg,
                    $log->zinc_mg,
                    $log->vit_b1_mg,
                    $log->bdd_persen ?? '-',
                    $compositionSummary,
                    $avgVectorScore,
                    $avgHybridScore,
                    $rerankChangedCount,
                    $scoringVersion,
                    $embeddingModel,
                    $topK,
                    $log->notes ?? '-',
                    $log->scan_total_latency_ms ?? ($auditLogs->first()->scan_total_latency_ms ?? '-'),
                    $log->created_at ? $log->created_at->format('Y-m-d H:i:s') : '-'
                ]);
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }
}
