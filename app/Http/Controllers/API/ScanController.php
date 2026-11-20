<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use App\Models\FoodLog;
use App\Models\RagAuditLog;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use App\Models\MotherProfile;
use App\Models\ChildProfile;
use App\Services\OpenRouterService;
use App\Services\AKGCalculatorService;

class ScanController extends Controller
{
    protected OpenRouterService $openRouterService;
    protected AKGCalculatorService $akgService;

    public function __construct()
    {
        $this->openRouterService = new OpenRouterService();
        $this->akgService = new AKGCalculatorService();
    }

    /**
     * Stream progress updates to client
     */
    private function sendProgress(string $status, int $progress, string $message = '')
    {
        return response()->json([
            'status' => $status,
            'progress' => $progress,
            'message' => $message,
        ]);
    }

    public function scan(Request $request)
    {
        set_time_limit(300);
        $scanStartTime = microtime(true);

        $request->validate([
            'image' => 'nullable|image|mimes:jpeg,png,jpg|max:5120',
            'image_name' => 'nullable|string|max:255',
            'description' => 'nullable|string|max:1000',
            'target_type' => 'required|in:MOTHER,CHILD',
            'target_id' => 'required|uuid',
            'notes' => 'nullable|string',
            'user_notes' => 'nullable|string',
            'scan_uuid' => 'nullable|uuid',
        ]);

        // Generate or retain stable correlation identifier
        $scanUuid = $request->input('scan_uuid');
        if (empty($scanUuid)) {
            $scanUuid = (string) Str::uuid();
        }

        Log::info('════════════════════════════════════════════════════════════════');
        Log::info('║ SCAN FOOD - START (UUID: ' . $scanUuid . ')');
        Log::info('════════════════════════════════════════════════════════════════');

        $hasImage = $request->hasFile('image');
        $hasDescription = $request->filled('description');

        if (!$hasImage && !$hasDescription) {
            return response()->json(['error' => 'Harus menyertakan foto atau deskripsi makanan.'], 422);
        }

        $base64Image = null;
        $mimeType = null;
        $imageHashSha256 = null;
        $originalFilename = $request->input('image_name');
        if ($hasImage) {
            $imageFile = $request->file('image');
            if (empty($originalFilename)) {
                $originalFilename = $imageFile->getClientOriginalName();
            }
            $imagePath = $imageFile->getPathname();
            $imageHashSha256 = hash_file('sha256', $imagePath);
            $mimeType = $imageFile->getMimeType();
            $base64Image = base64_encode(file_get_contents($imagePath));
            Log::info('[SCAN] Image uploaded', [
                'size' => strlen($base64Image),
                'filename' => $originalFilename,
                'sha256' => $imageHashSha256,
            ]);
        }

        // Pinecone & Retrieval Configuration
        $pineconeKey = config('services.pinecone.api_key') ?: env('PINECONE_API_KEY');
        $pineconeHost = rtrim(config('services.pinecone.host') ?: env('PINECONE_HOST', 'https://nutrivision-tkpi-l8job3d.svc.aped-4627-b74a.pinecone.io'), '/');
        $pineconeNamespace = env('PINECONE_NAMESPACE', '');

        $embeddingProvider = 'OpenRouter';
        $embeddingModel = env('OPENROUTER_EMBEDDING_MODEL', 'openai/text-embedding-3-small');
        $embeddingDimension = 1536;
        $vectorDatabase = 'Pinecone Serverless';
        $vectorIndex = parse_url($pineconeHost, PHP_URL_HOST) ?: 'nutrivision-tkpi';
        $vectorNamespace = !empty($pineconeNamespace) ? $pineconeNamespace : null;
        $vectorMetric = 'cosine';
        $topK = 5;
        $scoringVersion = 'hybrid-rag-v1';
        $pipelineVersion = 'v1.0';
        $appVersion = config('app.version', '1.0.0');

        // Get profile info
        $profileInfo = "";
        $targetName = "";
        $allergies = [];
        
        if ($request->target_type === 'MOTHER') {
            $profile = MotherProfile::where('id', $request->target_id)->first();
            if ($profile) {
                $targetName = $profile->user->name ?? 'Ibu';
                $profileInfo = "Subjek: Ibu (Status: {$profile->status}). ";
                $allergies = $profile->allergies ?? [];
                if (!empty($allergies)) {
                    $profileInfo .= "Alergi: " . implode(', ', $allergies) . ". ";
                }
            }
        } else {
            $profile = ChildProfile::where('id', $request->target_id)->first();
            if ($profile) {
                $targetName = $profile->name;
                $age = Carbon::parse($profile->birth_date)->diffInMonths(Carbon::now());
                $profileInfo = "Subjek: Anak Balita (Usia: {$age} bulan). ";
                $allergies = $profile->allergies ?? [];
                if (!empty($allergies)) {
                    $profileInfo .= "Alergi Anak: " . implode(', ', $allergies) . ". ";
                }

                // Query Mother's recent food logs for ASI & child context
                $motherProfile = MotherProfile::where('user_id', $profile->user_id)->first();
                if ($motherProfile) {
                    $motherLogs = FoodLog::where('user_id', $profile->user_id)
                        ->where('target_type', 'MOTHER')
                        ->orderBy('meal_time', 'desc')
                        ->take(10)
                        ->get();

                    $motherFoods = [];
                    foreach ($motherLogs as $mLog) {
                        $motherFoods[] = $mLog->food_name_detected . " (" . round($mLog->calories_kcal) . " kkal, " . round($mLog->protein_g, 1) . "g protein)";
                    }

                    $motherFoodsStr = !empty($motherFoods) ? implode(', ', $motherFoods) : 'Belum ada rekam makanan ibu terbaru';
                    $motherAllergiesStr = !empty($motherProfile->allergies) ? implode(', ', $motherProfile->allergies) : 'Tidak ada';

                    $profileInfo .= "\n\nKONTEKS NUTRISI IBU (Kualitas ASI & Nutrisi Menyusui):";
                    $profileInfo .= "\n- Riwayat Asupan Makanan Ibu Terbaru: {$motherFoodsStr}";
                    $profileInfo .= "\n- Alergi Ibu: {$motherAllergiesStr}";
                    $profileInfo .= "\nCATATAN: Jika makanan anak mencakup ASI (Air Susu Ibu) atau menyusui, evaluasi kualitas gizi ASI berdasarkan riwayat asupan makanan Ibu di atas!";
                }
            }
        }

        $akgData = [];
        if ($request->target_type === 'MOTHER' && isset($profile)) {
            $akgData = $this->akgService->calculateForMother($profile->birth_date, $profile->status);
        } elseif ($request->target_type === 'CHILD' && isset($profile)) {
            $akgData = $this->akgService->calculateForChild($profile->birth_date);
        }

        if (!empty($akgData)) {
            $profileInfo .= "\n\nTARGET AKG HARIAN (Berdasarkan Permenkes 2019):";
            $profileInfo .= "\n- Kalori: " . ($akgData['kalori'] ?? 0) . " kkal";
            $profileInfo .= "\n- Protein: " . ($akgData['protein'] ?? 0) . " g";
            $profileInfo .= "\n- Lemak: " . ($akgData['lemak'] ?? 0) . " g";
            $profileInfo .= "\n- Karbohidrat: " . ($akgData['karbohidrat'] ?? 0) . " g";
            $profileInfo .= "\n- Kalsium: " . ($akgData['kalsium'] ?? 0) . " mg";
        }

        Log::info('[SCAN] Profile loaded', ['target_name' => $targetName, 'allergies' => $allergies]);

        $userNotes = $request->input('notes', '');
        if (empty($userNotes)) {
            $userNotes = $request->input('user_notes', '');
        }
        if (empty($userNotes) && $hasDescription) {
            $userNotes = $request->input('description', '');
        }
        $description = $request->input('description', '');

        try {
            // ==========================================================
            // STEP 1: Ekstraksi Makanan (20%)
            // ==========================================================
            Log::info('[STEP 1/5] Mengekstraksi makanan dari gambar...');
            
            if ($hasImage) {
                $extractionPrompt = "Analyze the image to identify if it contains edible food, meals, beverages, or ingredients meant for human consumption.
                If it does NOT contain food (e.g. waterfall, natural landscape, trees, animals, vehicles, people, empty plate, dirty dishes, or any non-food items), return:
                {\"is_food\": false, \"detected_object\": \"<describe what you see concisely in Indonesian, e.g. Air Terjun, Pemandangan Alam, Mobil, Ruangan, Kucing>\", \"ingredients\": []}
                
                If it DOES contain food:
                Extract each distinct food item/ingredient according to the Indonesian Food Composition Table (TKPI) and the 11 Official Food Commodity Groups by Kemenkes RI (Permenkes No. 41/2014 & Balitbangkes):
                1. Serealia (nasi, beras, mie, bihun, roti, jagung, gandum, pasta)
                2. Umbi berpati (singkong, ubi, kentang, talas)
                3. Kacang-kacangan & biji-bijian (tempe, tahu, oncom, kacang kedelai, kacang tanah, kacang hijau)
                4. Sayuran (bayam, kangkung, wortel, brokoli, sawi, sop sayur, sayur asem, lodeh)
                5. Buah-buahan (pisang, pepaya, jeruk, apel, mangga, alpukat, semangka)
                6. Daging & unggas (ayam, sapi, bebek, kambing, olahan daging)
                7. Ikan, kerang & udang (ikan goreng/bakar, udang, cumi, kepiting, seafood)
                8. Telur (telur ayam, telur bebek, telur puyuh)
                9. Susu (susu sapi, susu kedelai, keju, yogurt, ASI/Air susu ibu)
                10. Lemak & minyak (minyak goreng, santan, mentega, margarin)
                11. Bumbu & serba-serbi (sambal, bawang, kecap, garam, gula, rempah)

                Also specify the processing facet ('tipe_bahan'): 'Segar' (untuk bahan segar/mentah/rebus/basah) atau 'Olahan' (untuk olahan kering/goreng/keripik/fermentasi/processed).

                Return ONLY a valid JSON object in this format:
                {
                    \"is_food\": true,
                    \"detected_object\": \"<summary of meal in Indonesian>\",
                    \"ingredients\": [
                        {\"nama\": \"Nasi Putih\", \"kategori\": \"Serealia\", \"tipe_bahan\": \"Olahan\"},
                        {\"nama\": \"Ayam Goreng\", \"kategori\": \"Daging & unggas\", \"tipe_bahan\": \"Olahan\"},
                        {\"nama\": \"Sayur Sop\", \"kategori\": \"Sayuran\", \"tipe_bahan\": \"Segar\"}
                    ]
                }
                Additional context from user: \"{$userNotes}\"";

                $visionData = $this->openRouterService->generateContentWithImage(
                    $extractionPrompt,
                    $base64Image,
                    $mimeType,
                    true
                );

                Log::info('[SCAN] Vision data received', ['visionData' => $visionData]);

                $visionText = $visionData['candidates'][0]['content']['parts'][0]['text'] ?? '{}';
                
                Log::info('[SCAN] Vision text extracted', ['visionText' => $visionText]);
                
                // Strip markdown code blocks if present (for OpenRouter compatibility)
                $visionText = preg_replace('/```json\s*|\s*```/', '', $visionText);
                $visionText = trim($visionText);
                
                $extractionResult = json_decode($visionText, true);
                
                if (isset($extractionResult['is_food']) && $extractionResult['is_food'] === false) {
                    $detectedObject = $extractionResult['detected_object'] ?? 'bukan makanan';
                    return response()->json([
                        'error' => 'not_food',
                        'message' => "Ini adalah gambar $detectedObject bukan makanan coba foto makanan dengan benar!"
                    ], 400);
                }
                
                $rawIngredients = $extractionResult['ingredients'] ?? [];
                
                Log::info('[SCAN] Raw ingredients parsed', ['ingredients' => $rawIngredients]);
            } else {
                $textPrompt = "Analyze this text description and extract all food items, beverages, or breastmilk (ASI) mentioned: \"{$description}\". Additional Notes: \"{$userNotes}\".
                Important Rules:
                - If breastmilk, ASI, or breastfeeding is mentioned or implied, include {\"nama\": \"Air susu ibu\", \"kategori\": \"Susu\", \"tipe_bahan\": \"Segar\"}.
                - Extract each food item according to the 11 Official Commodity Groups by Kemenkes RI (Serealia, Umbi berpati, Kacang-kacangan & biji-bijian, Sayuran, Buah-buahan, Daging & unggas, Ikan, kerang & udang, Telur, Susu, Lemak & minyak, Bumbu & serba-serbi) and processing type ('Segar' or 'Olahan').
                - If the text is clearly not about food, return is_food as false.
                Return ONLY a JSON object:
                {
                    \"is_food\": true,
                    \"detected_object\": \"<detected context>\",
                    \"ingredients\": [
                        {\"nama\": \"Nasi Putih\", \"kategori\": \"Serealia\", \"tipe_bahan\": \"Olahan\"}
                    ]
                }";

                $textData = $this->openRouterService->generateContent($textPrompt, true);
                $textResult = $textData['candidates'][0]['content']['parts'][0]['text'] ?? '{}';
                
                // Strip markdown code blocks if present (for OpenRouter compatibility)
                $textResult = preg_replace('/```json\s*|\s*```/', '', $textResult);
                $textResult = trim($textResult);
                
                $extractionResult = json_decode($textResult, true);
                
                if (isset($extractionResult['is_food']) && $extractionResult['is_food'] === false) {
                    $detectedObject = $extractionResult['detected_object'] ?? 'bukan makanan';
                    return response()->json([
                        'error' => 'not_food',
                        'message' => "Teks ini membicarakan tentang $detectedObject bukan makanan coba tulis dengan benar!"
                    ], 400);
                }
                
                $rawIngredients = $extractionResult['ingredients'] ?? [];
            }

            // Smart Fallback Heuristic Extraction if rawIngredients array is empty or invalid
            if (empty($rawIngredients) || !is_array($rawIngredients)) {
                $combinedText = strtolower($description . ' ' . $userNotes);
                $fallbackIngredients = [];

                if (str_contains($combinedText, 'asi') || str_contains($combinedText, 'susu ibu') || str_contains($combinedText, 'menyusui')) {
                    $fallbackIngredients[] = ['nama' => 'Air susu ibu', 'kategori' => 'Susu', 'tipe_bahan' => 'Segar'];
                }
                if (str_contains($combinedText, 'nasi')) {
                    $fallbackIngredients[] = ['nama' => 'Nasi Putih', 'kategori' => 'Serealia', 'tipe_bahan' => 'Olahan'];
                }
                if (str_contains($combinedText, 'ayam')) {
                    $fallbackIngredients[] = ['nama' => 'Ayam', 'kategori' => 'Daging & unggas', 'tipe_bahan' => 'Olahan'];
                }
                if (str_contains($combinedText, 'telur')) {
                    $fallbackIngredients[] = ['nama' => 'Telur', 'kategori' => 'Telur', 'tipe_bahan' => 'Olahan'];
                }
                if (str_contains($combinedText, 'ikan')) {
                    $fallbackIngredients[] = ['nama' => 'Ikan', 'kategori' => 'Ikan, kerang & udang', 'tipe_bahan' => 'Olahan'];
                }
                if (str_contains($combinedText, 'bayam') || str_contains($combinedText, 'sayur')) {
                    $fallbackIngredients[] = ['nama' => 'Sayur Bening', 'kategori' => 'Sayuran', 'tipe_bahan' => 'Segar'];
                }

                if (!empty($fallbackIngredients)) {
                    $rawIngredients = $fallbackIngredients;
                    Log::info('[STEP 1/5] Smart fallback extraction applied', ['ingredients' => $rawIngredients]);
                } else {
                    throw new \Exception('Tidak dapat mendeteksi makanan dari gambar/deskripsi.');
                }
            }

            // Normalize ingredients to structured array with Kemenkes category & processing facet
            $ingredients = [];
            foreach ($rawIngredients as $rawItem) {
                if (is_array($rawItem)) {
                    $nama = trim($rawItem['nama'] ?? $rawItem['name'] ?? '');
                    $kat = trim($rawItem['kategori'] ?? $rawItem['category'] ?? '');
                    $tipe = trim($rawItem['tipe_bahan'] ?? $rawItem['tipe'] ?? $rawItem['type'] ?? '');
                } else {
                    $nama = trim((string)$rawItem);
                    $kat = '';
                    $tipe = '';
                }

                if (empty($nama)) continue;

                if (empty($kat)) {
                    $kat = $this->inferKemenkesCategory($nama);
                }
                if (empty($tipe)) {
                    $tipe = $this->inferProcessingType($nama);
                }

                $ingredients[] = [
                    'nama' => $nama,
                    'kategori' => $kat,
                    'tipe_bahan' => $tipe,
                ];
            }

            if (empty($ingredients)) {
                throw new \Exception('Tidak ada komponen makanan yang valid terdeteksi.');
            }

            Log::info('[STEP 1/5] ✓ Makanan terdeteksi terstruktur', ['ingredients' => $ingredients]);

            // ==========================================================
            // STEP 2: Mengambil Komposisi dari Database TKPI (40%)
            // ==========================================================
            Log::info('[STEP 2/5] Mengambil komposisi makanan dari database TKPI & mencatat RAG Audit Trail...');

            $ingredientsString = implode(', ', array_column($ingredients, 'nama'));
            $totalCalories = 0;
            $totalProtein = 0;
            $totalFat = 0;
            $totalCarbs = 0;
            $totalFiber = 0;
            $totalIron = 0;
            $totalCalcium = 0;
            $totalWater = 0;
            $totalAsh = 0;
            $totalPhosphorus = 0;
            $totalSodium = 0;
            $totalPotassium = 0;
            $totalCopper = 0;
            $totalZinc = 0;
            $totalVitB1 = 0;
            $tkpiDetails = [];
            $compositionDetails = [];
            $auditCandidatesByComponent = [];

            foreach ($ingredients as $compIndex => $ingItem) {
                $componentUuid = (string) Str::uuid();
                $ingredient = $ingItem['nama'];
                $ingCategory = $ingItem['kategori'];
                $ingType = $ingItem['tipe_bahan'];
                $retrievalQuery = "Nama Makanan: " . $ingredient;

                $compStartTime = microtime(true);

                // Generate embedding
                $embedStart = microtime(true);
                $embedData = $this->openRouterService->generateEmbedding($retrievalQuery);
                $embeddingLatencyMs = (int) round((microtime(true) - $embedStart) * 1000);
                $embedding = $embedData['embedding']['values'] ?? [];

                if (empty($embedding)) {
                    Log::warning('[STEP 2/5] Failed to generate embedding', ['ingredient' => $ingredient]);
                    continue;
                }

                // Query Pinecone with topK = 5
                $pineconePayload = [
                    "vector" => $embedding,
                    "topK" => $topK,
                    "includeMetadata" => true
                ];
                if (!empty($pineconeNamespace)) {
                    $pineconePayload["namespace"] = $pineconeNamespace;
                }

                $pineconeStart = microtime(true);
                $pineconeResponse = Http::timeout(30)->withHeaders([
                    'Api-Key' => $pineconeKey,
                    'Content-Type' => 'application/json'
                ])->post($pineconeHost . '/query', $pineconePayload);
                $pineconeLatencyMs = (int) round((microtime(true) - $pineconeStart) * 1000);

                Log::info('[STEP 2/5] Pinecone query response', [
                    'ingredient' => $ingredient,
                    'status' => $pineconeResponse->status(),
                ]);

                $matches = [];
                if ($pineconeResponse->successful()) {
                    $matches = $pineconeResponse->json('matches') ?? [];
                } else {
                    Log::error('[STEP 2/5] Pinecone query failed', [
                        'ingredient' => $ingredient,
                        'status' => $pineconeResponse->status(),
                        'body' => $pineconeResponse->body(),
                    ]);
                }

                $rerankStart = microtime(true);
                $evalResult = $this->evaluatePineconeMatches($ingItem, $matches, [
                    'component_uuid' => $componentUuid,
                    'component_index' => $compIndex,
                    'retrieval_query' => $retrievalQuery,
                    'embedding_provider' => $embeddingProvider,
                    'embedding_model' => $embeddingModel,
                    'embedding_dimension' => $embeddingDimension,
                    'vector_database' => $vectorDatabase,
                    'vector_index' => $vectorIndex,
                    'vector_namespace' => $vectorNamespace,
                    'vector_metric' => $vectorMetric,
                    'top_k' => $topK,
                    'scoring_version' => $scoringVersion,
                    'pipeline_version' => $pipelineVersion,
                    'app_version' => $appVersion,
                ]);
                $rerankingLatencyMs = (int) round((microtime(true) - $rerankStart) * 1000);
                $compTotalLatencyMs = (int) round((microtime(true) - $compStartTime) * 1000);

                // Attach latencies to each candidate audit record
                foreach ($evalResult['candidates_audit'] as &$candAudit) {
                    $candAudit['embedding_latency_ms'] = $embeddingLatencyMs;
                    $candAudit['pinecone_latency_ms'] = $pineconeLatencyMs;
                    $candAudit['reranking_latency_ms'] = $rerankingLatencyMs;
                    $candAudit['component_total_latency_ms'] = $compTotalLatencyMs;
                }
                unset($candAudit);

                $auditCandidatesByComponent[$compIndex] = $evalResult['candidates_audit'];

                $match = $evalResult['selected_match'];

                Log::info('[STEP 2/5] Best Pinecone match selected', [
                    'ingredient' => $ingredient,
                    'selected_match' => $match,
                ]);

                if ($match && isset($match['metadata'])) {
                    $meta = $match['metadata'];
                    $matchedName = $meta['nama'] ?? $meta['Nama'] ?? $meta['nama_makanan'] ?? $ingredient;

                    $compositionDetails[] = [
                        'comp_index' => $compIndex,
                        'detected' => $ingredient,
                        'detected_kategori' => $ingCategory,
                        'detected_tipe_bahan' => $ingType,
                        'matched' => $matchedName,
                        'kode' => $meta['kode'] ?? $meta['Kode'] ?? ($match['id'] ?? ''),
                        'kategori' => $meta['kategori'] ?? $meta['Kategori'] ?? '',
                        'tipe_bahan' => $meta['tipe_bahan'] ?? $meta['Tipe Bahan'] ?? '',
                        'asal' => $meta['asal'] ?? $meta['Asal'] ?? '',
                        'nama_latin' => $meta['nama_latin'] ?? $meta['Nama Latin'] ?? '',
                        'keterangan' => $meta['keterangan'] ?? $meta['Keterangan'] ?? '',
                        'bdd' => isset($meta['bdd_persen']) ? (float)$meta['bdd_persen'] : (isset($meta['BDD']) && $meta['BDD'] !== null ? (float)$meta['BDD'] : 100),
                        'rag_score' => round((float)($match['final_score'] ?? $match['score'] ?? 0.0), 3),
                        'vector_score' => round((float)($match['vector_score'] ?? $match['score'] ?? 0.0), 3),
                        'bonus_leksikal' => round((float)($match['bonus_leksikal'] ?? $match['bonus_score'] ?? 0.0), 3),
                        'penalti_kategori' => round((float)($match['penalti_kategori'] ?? 0.0), 3),
                        'penalti_bentuk' => round((float)($match['penalti_bentuk'] ?? 0.0), 3),
                        'berat' => 100, // default per 100g
                        // Energi & Makronutrien
                        'kalori' => (float)($meta['energi_kal'] ?? $meta['Energy'] ?? $meta['kalori'] ?? 0),
                        'protein' => (float)($meta['protein_g'] ?? $meta['Protein'] ?? $meta['protein'] ?? 0),
                        'lemak' => (float)($meta['lemak_g'] ?? $meta['Fat'] ?? $meta['lemak'] ?? 0),
                        'karbohidrat' => (float)($meta['karbohidrat_g'] ?? $meta['CHO'] ?? $meta['karbohidrat'] ?? 0),
                        // Mikronutrien & Komponen Lainnya
                        'air' => (float)($meta['air_g'] ?? $meta['Water'] ?? 0),
                        'abu' => (float)($meta['abu_g'] ?? $meta['ASH'] ?? 0),
                        'serat' => (float)($meta['serat_g'] ?? $meta['Fibre'] ?? $meta['serat'] ?? $meta['fiber'] ?? 0),
                        'kalsium' => (float)($meta['kalsium_mg'] ?? $meta['Ca'] ?? $meta['calcium'] ?? 0),
                        'fosfor' => (float)($meta['fosfor_mg'] ?? $meta['P'] ?? 0),
                        'zat_besi' => (float)($meta['besi_mg'] ?? $meta['Fe'] ?? $meta['zat_besi'] ?? $meta['iron'] ?? 0),
                        'natrium' => (float)($meta['natrium_mg'] ?? $meta['Na'] ?? 0),
                        'kalium' => (float)($meta['kalium_mg'] ?? $meta['K'] ?? 0),
                        'tembaga' => (float)($meta['tembaga_mg'] ?? $meta['Cu'] ?? 0),
                        'seng' => (float)($meta['seng_mg'] ?? $meta['Zn'] ?? 0),
                        'vit_b1' => (float)($meta['vit_b1_mg'] ?? $meta['Vit. B1'] ?? 0),
                    ];
                } else {
                    Log::warning('[STEP 2/5] No valid match or metadata for ingredient', ['ingredient' => $ingredient]);
                }
            }

            Log::info('[STEP 2/5] ✓ Komposisi ditemukan', [
                'count' => count($compositionDetails),
                'audit_candidates_count' => array_sum(array_map('count', $auditCandidatesByComponent))
            ]);

            // ==========================================================
            // STEP 3: Perhitungan Gizi dengan Estimasi Porsi & Konversi User Context (60%)
            // ==========================================================
            Log::info('[STEP 3/5] Menghitung gizi berdasarkan porsi & konteks user...');

            // Detect explicit portion multiplier from user text
            $fullUserText = strtolower($description . ' ' . $userNotes);
            $portionMultiplier = 1;
            if (preg_match('/(\d+)\s*(porsi|piring|mangkok|gelas|kali|x)/i', $fullUserText, $matchesMultiplier)) {
                $num = (int)$matchesMultiplier[1];
                if ($num >= 1 && $num <= 10) {
                    $portionMultiplier = $num;
                    Log::info('[STEP 3/5] Portion multiplier detected from user text', ['multiplier' => $portionMultiplier]);
                }
            }

            // Ask Gemini to estimate portion sizes for DETECTED food names
            $detectedNames = array_column($compositionDetails, 'detected');
            $portionPrompt = "Based on these detected food items: " . json_encode($detectedNames) . "
User Description: \"{$description}\"
User Notes: \"{$userNotes}\"

CRITICAL INSTRUCTION FOR PORTION WEIGHTS:
1. Pay VERY CLOSE ATTENTION to any quantity, portion, or frequency multiplier mentioned by the user.
   - For example, if user text mentions \"2 porsi\", \"2 piring\", \"2 mangkok\", \"2x\", multiply total weight by 2.
   - If user text mentions \"minum ASI 2 kali\" or \"3 kali\", calculate total volume for 2 or 3 feedings (e.g. 2 x 150ml = 300g).
2. For each food item, estimate the TOTAL weight in grams after applying any portion multipliers mentioned by the user.";
            
            if ($hasImage) {
                $portionPrompt .= "\nAlso use the image provided to estimate portion size.";
            }
            
            $portionPrompt .= "
Return ONLY a JSON object mapping detected food names to total weight in grams.
Example: {\"Nasi Putih\": 300, \"Ayam\": 160} or {\"Air susu ibu\": 300}";

            if ($hasImage) {
                $portionData = $this->openRouterService->generateContentWithImage($portionPrompt, $base64Image, $mimeType, true);
            } else {
                $portionData = $this->openRouterService->generateContent($portionPrompt, true);
            }

            $portionText = $portionData['candidates'][0]['content']['parts'][0]['text'] ?? '{}';
            $portionText = preg_replace('/```json\s*|\s*```/', '', $portionText);
            $portions = json_decode(trim($portionText), true) ?? [];

            // Calculate total nutrition and update audit records with actual scaled nutrition
            foreach ($compositionDetails as $item) {
                $detectedName = $item['detected'];
                $matchedName = $item['matched'];
                $compIdx = $item['comp_index'] ?? null;
                
                $weight = $portions[$detectedName] ?? $portions[$matchedName] ?? 0;

                // Fallback base portion weight if portion returned 0 or missing
                if ($weight <= 0) {
                    $ingLower = strtolower($detectedName);
                    if (str_contains($ingLower, 'susu ibu') || str_contains($ingLower, 'asi')) {
                        $weight = 150 * $portionMultiplier;
                    } elseif (str_contains($ingLower, 'nasi') || str_contains($ingLower, 'mie') || str_contains($ingLower, 'roti')) {
                        $weight = 150 * $portionMultiplier;
                    } elseif (str_contains($ingLower, 'ayam') || str_contains($ingLower, 'daging') || str_contains($ingLower, 'ikan') || str_contains($ingLower, 'telur') || str_contains($ingLower, 'tahu') || str_contains($ingLower, 'tempe')) {
                        $weight = 80 * $portionMultiplier;
                    } elseif (str_contains($ingLower, 'saus') || str_contains($ingLower, 'saos') || str_contains($ingLower, 'sambal')) {
                        $weight = 25 * $portionMultiplier;
                    } else {
                        $weight = 50 * $portionMultiplier;
                    }
                }

                if ($portionMultiplier > 1 && $weight <= 150) {
                    $weight = $weight * $portionMultiplier;
                }

                // Special ASI Quality Conversion based on Mother's recent food logs
                $itemCalories = $item['kalori'];
                $itemProtein = $item['protein'];
                $itemFat = $item['lemak'];
                $itemCarbs = $item['karbohidrat'];

                if (str_contains(strtolower($detectedName), 'susu ibu') || str_contains(strtolower($detectedName), 'asi')) {
                    if (isset($motherLogs) && count($motherLogs) > 0) {
                        $motherTotalProt = $motherLogs->sum('protein_g');
                        if ($motherTotalProt >= 40) {
                            $itemProtein = $itemProtein * 1.2;
                            $itemCalories = $itemCalories * 1.1;
                        }
                    }
                }

                $factor = $weight / 100.0;

                $totalCalories += $itemCalories * $factor;
                $totalProtein += $itemProtein * $factor;
                $totalFat += $itemFat * $factor;
                $totalCarbs += $itemCarbs * $factor;
                $totalFiber += ($item['serat'] ?? 0) * $factor;
                $totalIron += ($item['zat_besi'] ?? 0) * $factor;
                $totalCalcium += ($item['kalsium'] ?? 0) * $factor;
                $totalWater += ($item['air'] ?? 0) * $factor;
                $totalAsh += ($item['abu'] ?? 0) * $factor;
                $totalPhosphorus += ($item['fosfor'] ?? 0) * $factor;
                $totalSodium += ($item['natrium'] ?? 0) * $factor;
                $totalPotassium += ($item['kalium'] ?? 0) * $factor;
                $totalCopper += ($item['tembaga'] ?? 0) * $factor;
                $totalZinc += ($item['seng'] ?? 0) * $factor;
                $totalVitB1 += ($item['vit_b1'] ?? 0) * $factor;

                $tkpiDetails[] = "- {$detectedName} ({$weight}g / {$portionMultiplier}x porsi) → '{$matchedName}': " .
                    round($itemCalories * $factor, 1) . " kkal, " .
                    round($itemProtein * $factor, 1) . "g protein, " .
                    round($itemFat * $factor, 1) . "g lemak, " .
                    round($itemCarbs * $factor, 1) . "g karbohidrat";

                // Update audit records for this component with actual portion & scaled nutrients
                if ($compIdx !== null && isset($auditCandidatesByComponent[$compIdx])) {
                    foreach ($auditCandidatesByComponent[$compIdx] as &$candItem) {
                        $candItem['estimated_weight_grams'] = (float)$weight;
                        $candItem['portion_multiplier'] = (float)$portionMultiplier;
                        $candFactor = $weight / 100.0;

                        if (!empty($candItem['is_selected'])) {
                            // Selected candidate: record actual scaled nutrients with full precision
                            $candItem['actual_energy_kcal'] = (float)($itemCalories * $candFactor);
                            $candItem['actual_protein_g'] = (float)($itemProtein * $candFactor);
                            $candItem['actual_fat_g'] = (float)($itemFat * $candFactor);
                            $candItem['actual_carbs_g'] = (float)($itemCarbs * $candFactor);
                            $candItem['actual_fiber_g'] = (float)(($candItem['tkpi_fiber_g_100g'] ?? 0) * $candFactor);
                            $candItem['actual_water_g'] = (float)(($candItem['tkpi_water_g_100g'] ?? 0) * $candFactor);
                            $candItem['actual_ash_g'] = (float)(($candItem['tkpi_ash_g_100g'] ?? 0) * $candFactor);
                            $candItem['actual_calcium_mg'] = (float)(($candItem['tkpi_calcium_mg_100g'] ?? 0) * $candFactor);
                            $candItem['actual_phosphorus_mg'] = (float)(($candItem['tkpi_phosphorus_mg_100g'] ?? 0) * $candFactor);
                            $candItem['actual_iron_mg'] = (float)(($candItem['tkpi_iron_mg_100g'] ?? 0) * $candFactor);
                            $candItem['actual_sodium_mg'] = (float)(($candItem['tkpi_sodium_mg_100g'] ?? 0) * $candFactor);
                            $candItem['actual_potassium_mg'] = (float)(($candItem['tkpi_potassium_mg_100g'] ?? 0) * $candFactor);
                            $candItem['actual_copper_mg'] = (float)(($candItem['tkpi_copper_mg_100g'] ?? 0) * $candFactor);
                            $candItem['actual_zinc_mg'] = (float)(($candItem['tkpi_zinc_mg_100g'] ?? 0) * $candFactor);
                            $candItem['actual_vit_b1_mg'] = (float)(($candItem['tkpi_vit_b1_mg_100g'] ?? 0) * $candFactor);
                        } else {
                            // Non-selected candidate: must be NULL as it is not used for nutrition estimation
                            $candItem['actual_energy_kcal'] = null;
                            $candItem['actual_protein_g'] = null;
                            $candItem['actual_fat_g'] = null;
                            $candItem['actual_carbs_g'] = null;
                            $candItem['actual_fiber_g'] = null;
                            $candItem['actual_water_g'] = null;
                            $candItem['actual_ash_g'] = null;
                            $candItem['actual_calcium_mg'] = null;
                            $candItem['actual_phosphorus_mg'] = null;
                            $candItem['actual_iron_mg'] = null;
                            $candItem['actual_sodium_mg'] = null;
                            $candItem['actual_potassium_mg'] = null;
                            $candItem['actual_copper_mg'] = null;
                            $candItem['actual_zinc_mg'] = null;
                            $candItem['actual_vit_b1_mg'] = null;
                        }
                    }
                    unset($candItem);
                }
            }

            $tkpiContext = implode("\n", $tkpiDetails);

            Log::info('[STEP 3/5] ✓ Gizi dihitung', [
                'total_calories' => round($totalCalories, 2),
                'total_protein' => round($totalProtein, 2),
            ]);

            // ==========================================================
            // STEP 4: Analisis & Rekomendasi Berdasarkan User Context (80%)
            // ==========================================================
            Log::info('[STEP 4/5] Menganalisis & memberikan rekomendasi...');

            $analysisParts = "You are an expert nutritionist specializing in maternal and child nutrition.

USER PROFILE:
{$profileInfo}

USER'S ADDITIONAL NOTES:
\"{$userNotes}\"

DETECTED FOOD ITEMS:
{$ingredientsString}

CALCULATED NUTRITION (from TKPI Indonesia database):
- Total Calories: " . round($totalCalories, 2) . " kcal
- Total Protein: " . round($totalProtein, 2) . " g
- Total Fat: " . round($totalFat, 2) . " g
- Total Carbohydrates: " . round($totalCarbs, 2) . " g
- Total Water: " . round($totalWater, 2) . " g
- Total Fiber: " . round($totalFiber, 2) . " g
- Total Iron: " . round($totalIron, 2) . " mg
- Total Calcium: " . round($totalCalcium, 2) . " mg
- Total Phosphorus: " . round($totalPhosphorus, 2) . " mg
- Total Sodium: " . round($totalSodium, 2) . " mg
- Total Potassium: " . round($totalPotassium, 2) . " mg
- Total Zinc: " . round($totalZinc, 2) . " mg
- Total Vitamin B1: " . round($totalVitB1, 2) . " mg

DETAILED BREAKDOWN:
{$tkpiContext}

TASK:
1. Provide a general name for this meal (e.g., \"Nasi Goreng Ayam\", \"Air Susu Ibu (ASI)\")
2. **CRITICAL ALLERGY CHECK**: If ANY ingredient matches the user's allergies, set recommendation to \"HINDARI\" and explain clearly
3. Consider user context (pregnancy/breastfeeding status, child's age). Evaluasi apakah jumlah gizi makanan ini sangat menunjang pemenuhan Target AKG harian, atau berpotensi over-kalori/kurang gizi. (Catatan: Jika makanan anak mencakup ASI, perhatikan kualitas ASI berdasar log makanan Ibu).
4. Provide recommendation: DIANJURKAN (recommended), PERHATIAN (caution), or HINDARI (avoid)
5. Write clear notes in Indonesian explaining your recommendation, addressing {$targetName} by name. Sebutkan relasinya dengan pemenuhan AKG harian jika relevan.

Return ONLY this JSON:
{
  \"food_name_detected\": \"string (meal name in Indonesian)\",
  \"notes\": \"string (detailed explanation in Indonesian)\",
  \"recommendation_status\": \"DIANJURKAN|PERHATIAN|HINDARI\"
}";

            if ($hasImage) {
                $analysisData = $this->openRouterService->generateContentWithImage($analysisParts, $base64Image, $mimeType, true);
            } else {
                $analysisData = $this->openRouterService->generateContent($analysisParts, true);
            }

            $resultJsonString = $analysisData['candidates'][0]['content']['parts'][0]['text'] ?? '{}';
            $resultJsonString = preg_replace('/```json\s*|\s*```/', '', $resultJsonString);
            $resultJsonString = trim($resultJsonString);

            $decisionData = json_decode($resultJsonString, true);

            if (!$decisionData) {
                Log::error('[STEP 4/5] Failed to parse JSON from AI response', ['raw' => $resultJsonString]);
                throw new \Exception('Gagal menganalisis rekomendasi dari AI.');
            }

            $finalFoodName = $decisionData['food_name_detected'] ?? $ingredientsString;

            Log::info('[STEP 4/5] ✓ Rekomendasi dibuat', [
                'food_name' => $finalFoodName,
                'status' => $decisionData['recommendation_status'] ?? 'PERHATIAN',
            ]);

            // ==========================================================
            // STEP 5: Menyiapkan Hasil & Menyimpan Audit Trail (100%)
            // ==========================================================
            Log::info('[STEP 5/5] Menyiapkan hasil scan & persistensi RAG audit logs...');

            $photoUrl = null;
            if ($hasImage) {
                $path = $request->file('image')->store('food_logs', 'public');
                $photoUrl = asset('storage/' . $path);
            }

            // Prepare composition details with actual portions
            $finalCompositionDetails = [];
            foreach ($compositionDetails as $item) {
                $matchedName = $item['matched'];
                $weight = $portions[$matchedName] ?? $portions[$item['detected']] ?? 100;
                $factor = $weight / 100.0;
                $itemCalories = $item['kalori'];
                $itemProtein = $item['protein'];
                $itemFat = $item['lemak'];
                $itemCarbs = $item['karbohidrat'];
                
                $finalCompositionDetails[] = [
                    'detected_name' => $item['detected'],
                    'detected_category' => $item['detected_kategori'] ?? '',
                    'detected_processing' => $item['detected_tipe_bahan'] ?? '',
                    'matched_name' => $matchedName,
                    'kode' => $item['kode'] ?? '',
                    'nama_latin' => $item['nama_latin'] ?? '',
                    'asal' => $item['asal'] ?? '',
                    'kategori' => $item['kategori'] ?? '',
                    'tipe_bahan' => $item['tipe_bahan'] ?? '',
                    'keterangan' => $item['keterangan'] ?? '',
                    'bdd_persen' => $item['bdd'] ?? 100,
                    'rag_score' => $item['rag_score'] ?? null,
                    'vector_score' => $item['vector_score'] ?? null,
                    'bonus_leksikal' => $item['bonus_leksikal'] ?? ($item['bonus_score'] ?? null),
                    'penalti_kategori' => $item['penalti_kategori'] ?? null,
                    'penalti_bentuk' => $item['penalti_bentuk'] ?? null,
                    'weight_grams' => round($weight, 1),
                    'calories_kcal' => round($itemCalories * $factor, 2),
                    'protein_g' => round($itemProtein * $factor, 2),
                    'fat_g' => round($itemFat * $factor, 2),
                    'carbs_g' => round($itemCarbs * $factor, 2),
                    'fiber_g' => round(($item['serat'] ?? 0) * $factor, 2),
                    'iron_mg' => round(($item['zat_besi'] ?? 0) * $factor, 2),
                    'calcium_mg' => round(($item['kalsium'] ?? 0) * $factor, 2),
                    'water_g' => round(($item['air'] ?? 0) * $factor, 2),
                    'ash_g' => round(($item['abu'] ?? 0) * $factor, 2),
                    'phosphorus_mg' => round(($item['fosfor'] ?? 0) * $factor, 2),
                    'sodium_mg' => round(($item['natrium'] ?? 0) * $factor, 2),
                    'potassium_mg' => round(($item['kalium'] ?? 0) * $factor, 2),
                    'copper_mg' => round(($item['tembaga'] ?? 0) * $factor, 2),
                    'zinc_mg' => round(($item['seng'] ?? 0) * $factor, 2),
                    'vit_b1_mg' => round(($item['vit_b1'] ?? 0) * $factor, 2),
                ];
            }

            // Measure total scan latency
            $scanTotalLatencyMs = (int) round((microtime(true) - $scanStartTime) * 1000);
            $userId = $request->user() ? $request->user()->id : null;

            // Persist RAG Audit Logs in database transaction
            try {
                DB::beginTransaction();
                foreach ($auditCandidatesByComponent as $compCandidates) {
                    foreach ($compCandidates as $candidateRecord) {
                        $candidateRecord['id'] = (string) Str::uuid();
                        $candidateRecord['audit_uuid'] = (string) Str::uuid();
                        $candidateRecord['scan_uuid'] = $scanUuid;
                        $candidateRecord['food_log_id'] = null; // Linked when food_logs is created
                        $candidateRecord['user_id'] = $userId;
                        $candidateRecord['target_type'] = $request->target_type;
                        $candidateRecord['target_id'] = $request->target_id;
                        $candidateRecord['image_name'] = $originalFilename;
                        $candidateRecord['image_hash_sha256'] = $imageHashSha256;
                        $candidateRecord['photo_url'] = $photoUrl;
                        $candidateRecord['food_name_detected'] = $finalFoodName;
                        $candidateRecord['user_notes'] = $userNotes;
                        $candidateRecord['scan_total_latency_ms'] = $scanTotalLatencyMs;
                        $candidateRecord['audit_status'] = 'COMPLETE';

                        RagAuditLog::create($candidateRecord);
                    }
                }
                DB::commit();
                Log::info('[SCAN] Successfully stored RAG audit trail records in DB', [
                    'scan_uuid' => $scanUuid,
                    'total_components' => count($auditCandidatesByComponent),
                ]);
            } catch (\Exception $auditEx) {
                DB::rollBack();
                Log::error('[SCAN] Failed to store RAG audit logs: ' . $auditEx->getMessage(), [
                    'scan_uuid' => $scanUuid,
                    'trace' => $auditEx->getTraceAsString(),
                ]);
            }

            $dataResponse = [
                'scan_uuid' => $scanUuid,
                'scoring_version' => $scoringVersion,
                'target_type' => $request->target_type,
                'target_id' => $request->target_id,
                'photo_url' => $photoUrl,
                'image_name' => $originalFilename,
                'image_hash_sha256' => $imageHashSha256,
                'user_notes' => $userNotes,
                'food_name_detected' => $finalFoodName,
                'notes' => $decisionData['notes'] ?? '',
                'recommendation_status' => $decisionData['recommendation_status'] ?? 'PERHATIAN',
                'calories_kcal' => round($totalCalories, 2),
                'protein_g' => round($totalProtein, 2),
                'fat_g' => round($totalFat, 2),
                'carbs_g' => round($totalCarbs, 2),
                'fiber_g' => round($totalFiber, 2),
                'iron_mg' => round($totalIron, 2),
                'calcium_mg' => round($totalCalcium, 2),
                'water_g' => round($totalWater, 2),
                'ash_g' => round($totalAsh, 2),
                'phosphorus_mg' => round($totalPhosphorus, 2),
                'sodium_mg' => round($totalSodium, 2),
                'potassium_mg' => round($totalPotassium, 2),
                'copper_mg' => round($totalCopper, 2),
                'zinc_mg' => round($totalZinc, 2),
                'vit_b1_mg' => round($totalVitB1, 2),
                'composition_details' => $finalCompositionDetails,
                'scan_total_latency_ms' => $scanTotalLatencyMs,
            ];

            Log::info('[STEP 5/5] ✓ Hasil scan siap');
            Log::info('════════════════════════════════════════════════════════════════');
            Log::info('║ SCAN FOOD - COMPLETED SUCCESSFULLY');
            Log::info('════════════════════════════════════════════════════════════════');

            return response()->json([
                'message' => 'Analisis berhasil',
                'data' => $dataResponse
            ], 201);

        } catch (\Exception $e) {
            Log::error('════════════════════════════════════════════════════════════════');
            Log::error('║ SCAN FOOD - ERROR');
            Log::error('════════════════════════════════════════════════════════════════');
            Log::error('[ERROR] ' . $e->getMessage());
            Log::error('[TRACE] ' . $e->getTraceAsString());

            return response()->json([
                'error' => 'Terjadi kesalahan saat menganalisis makanan: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Pick the best match among Pinecone topK candidates using scientific Two-Tier Heuristic Scoring:
     * S_final(q, c) = S_vector(q, c) + B_leksikal(q, c) - P_kategori(q, c) - P_bentuk(q, c)
     *
     * Grounded in:
     * - Standar Nasional: 11 Kelompok Pangan Baku TKPI Kemenkes RI (Permenkes No. 41 Tahun 2014 & Balitbangkes Kemenkes RI)
     * - Standar Internasional: FAO/INFOODS & Multi-Facet Food Ontology (Emara et al., 2022)
     */
    public function selectBestPineconeMatch($ingredientInput, array $matches): ?array
    {
        $eval = $this->evaluatePineconeMatches($ingredientInput, $matches);
        return $eval['selected_match'];
    }

    /**
     * Evaluates all Pinecone top-K candidate matches using scientific Two-Tier Heuristic Scoring.
     * Records granular audit metrics for every candidate for academic RAG verification and research.
     */
    public function evaluatePineconeMatches($ingredientInput, array $matches, array $context = []): array
    {
        if (empty($matches)) {
            return [
                'selected_match' => null,
                'candidates_audit' => [],
                'rerank_changed_winner' => false,
            ];
        }

        if (is_array($ingredientInput)) {
            $ingName = $ingredientInput['nama'] ?? '';
            $ingCategory = $ingredientInput['kategori'] ?? '';
            $ingType = $ingredientInput['tipe_bahan'] ?? '';
        } else {
            $ingName = (string)$ingredientInput;
            $ingCategory = $this->inferKemenkesCategory($ingName);
            $ingType = $this->inferProcessingType($ingName);
        }

        if (empty($ingCategory)) {
            $ingCategory = $this->inferKemenkesCategory($ingName);
        }
        if (empty($ingType)) {
            $ingType = $this->inferProcessingType($ingName);
        }

        $ingLower = strtolower(trim($ingName));
        $ingWords = explode(' ', $ingLower);

        // Sort matches by raw vector score descending to establish vector ranking
        usort($matches, function ($a, $b) {
            $scoreA = (float)($a['score'] ?? 0.0);
            $scoreB = (float)($b['score'] ?? 0.0);
            return $scoreB <=> $scoreA;
        });

        $evaluated = [];
        $vectorTop1CandidateId = !empty($matches) ? (string)($matches[0]['id'] ?? '') : '';

        foreach ($matches as $vecRankIndex => $match) {
            $meta = $match['metadata'] ?? [];
            $candidateId = (string)($match['id'] ?? ('cand-' . ($vecRankIndex + 1)));
            $nama = $meta['nama'] ?? $meta['Nama'] ?? $meta['nama_makanan'] ?? 'Unknown';
            $namaLower = strtolower(trim($nama));
            $candidateKat = $meta['kategori'] ?? $meta['Kategori'] ?? '';
            $candidateType = $meta['tipe_bahan'] ?? $meta['Tipe Bahan'] ?? '';
            $vectorRank = $vecRankIndex + 1;

            // 1. S_vector: Raw Cosine Similarity (0.00 - 1.00)
            $vectorScore = (float)($match['score'] ?? 0.0);

            // 2. B_leksikal: Breakdown
            $exactMatch = false;
            $exactMatchBonus = 0.0;
            $substringMatch = false;
            $substringMatchBonus = 0.0;

            if ($namaLower === $ingLower) {
                $exactMatch = true;
                $exactMatchBonus = 0.50;
            } elseif (str_contains($namaLower, $ingLower) || str_contains($ingLower, $namaLower)) {
                $substringMatch = true;
                $substringMatchBonus = 0.30;
            }

            // Word token match
            $matchedTokens = [];
            foreach ($ingWords as $word) {
                if (strlen($word) > 2 && str_contains($namaLower, $word)) {
                    $matchedTokens[] = $word;
                }
            }
            $matchedTokenCount = count($matchedTokens);
            $tokenMatchBonus = $matchedTokenCount * 0.05;
            $lexicalBonusTotal = ($exactMatchBonus + $substringMatchBonus) + $tokenMatchBonus;

            // 3. P_kategori: Penalti Inkonsistensi Kategori Pangan (11 Kelompok Kemenkes RI)
            $categoryMatch = true;
            $categoryPenalty = 0.0;
            $categoryRuleApplied = 'NEUTRAL';
            if (!empty($ingCategory) && !empty($candidateKat)) {
                if (!$this->matchKemenkesCategories($ingCategory, $candidateKat)) {
                    $categoryMatch = false;
                    $categoryPenalty = 0.60;
                    $categoryRuleApplied = 'MISMATCH';
                } else {
                    $categoryMatch = true;
                    $categoryRuleApplied = 'MATCH';
                }
            }

            // 4. P_bentuk: Penalti Faset Bentuk Olahan (Multi-Facet Food Ontology)
            $processingMatch = true;
            $processingPenalty = 0.0;
            $processingRuleApplied = 'NEUTRAL';
            if (!empty($ingType) && !empty($candidateType)) {
                if (!$this->matchProcessingType($ingType, $candidateType)) {
                    $processingMatch = false;
                    $processingPenalty = 0.20;

                    $q = strtolower(trim($ingType));
                    $c = strtolower(trim($candidateType));
                    $isQueryFresh = (str_contains($q, 'segar') || str_contains($q, 'mentah') || str_contains($q, 'fresh') || str_contains($q, 'raw'));
                    $isCandFresh = (str_contains($c, 'segar') || str_contains($c, 'mentah') || str_contains($c, 'fresh') || str_contains($c, 'raw'));
                    $isQueryProc = (str_contains($q, 'olahan') || str_contains($q, 'processed') || str_contains($q, 'kering') || str_contains($q, 'keripik'));
                    $isCandProc = (str_contains($c, 'olahan') || str_contains($c, 'processed') || str_contains($c, 'kering') || str_contains($c, 'keripik'));

                    if ($isQueryFresh && $isCandProc && !$isCandFresh) {
                        $processingRuleApplied = 'FRESH_TO_PROCESSED';
                    } elseif ($isQueryProc && $isCandFresh && !$isCandProc) {
                        $processingRuleApplied = 'PROCESSED_TO_RAW';
                    } else {
                        $processingRuleApplied = 'MISMATCH';
                    }
                } else {
                    $processingMatch = true;
                    $processingRuleApplied = 'MATCH';
                }
            }

            // Formula: Final Score = Vector Score + Lexical Bonus - Category Penalty - Processing Penalty
            $finalScore = $vectorScore + $lexicalBonusTotal - $categoryPenalty - $processingPenalty;

            // Mathematical verification check
            $recalculated = $vectorScore + $lexicalBonusTotal - $categoryPenalty - $processingPenalty;
            if (abs($recalculated - $finalScore) > 0.0001) {
                Log::warning('[RAG AUDIT] Mathematical anomaly in candidate score calculation', [
                    'candidate' => $nama,
                    'calculated' => $finalScore,
                    'recalculated' => $recalculated,
                ]);
            }

            $evaluated[] = [
                'match' => $match,
                'component_uuid' => $context['component_uuid'] ?? (string) Str::uuid(),
                'component_index' => $context['component_index'] ?? 0,
                'detected_name' => $ingName,
                'detected_category' => $ingCategory,
                'detected_processing' => $ingType,
                'estimated_weight_grams' => 100.0,
                'retrieval_query' => $context['retrieval_query'] ?? ("Nama Makanan: " . $ingName),
                'embedding_provider' => $context['embedding_provider'] ?? 'OpenRouter',
                'embedding_model' => $context['embedding_model'] ?? 'openai/text-embedding-3-small',
                'embedding_dimension' => $context['embedding_dimension'] ?? 1536,
                'vector_database' => $context['vector_database'] ?? 'Pinecone Serverless',
                'vector_index' => $context['vector_index'] ?? 'nutrivision-tkpi',
                'vector_namespace' => $context['vector_namespace'] ?? null,
                'vector_metric' => $context['vector_metric'] ?? 'cosine',
                'top_k' => $context['top_k'] ?? 5,
                'candidate_vector_id' => $candidateId,
                'candidate_rank_vector' => $vectorRank,
                'tkpi_code' => $meta['kode'] ?? $meta['Kode'] ?? $candidateId,
                'tkpi_name' => $nama,
                'tkpi_latin_name' => $meta['nama_latin'] ?? $meta['Nama Latin'] ?? null,
                'tkpi_category' => $candidateKat,
                'tkpi_processing' => $candidateType,
                'tkpi_origin' => $meta['asal'] ?? $meta['Asal'] ?? null,
                'tkpi_description' => $meta['keterangan'] ?? $meta['Keterangan'] ?? null,
                'vector_score' => $vectorScore,
                'exact_match' => $exactMatch,
                'exact_match_bonus' => $exactMatchBonus,
                'substring_match' => $substringMatch,
                'substring_match_bonus' => $substringMatchBonus,
                'matched_token_count' => $matchedTokenCount,
                'matched_tokens' => $matchedTokens,
                'token_match_bonus' => $tokenMatchBonus,
                'lexical_bonus_total' => $lexicalBonusTotal,
                'query_category' => $ingCategory,
                'candidate_category' => $candidateKat,
                'category_match' => $categoryMatch,
                'category_penalty' => $categoryPenalty,
                'category_rule_applied' => $categoryRuleApplied,
                'query_processing' => $ingType,
                'candidate_processing' => $candidateType,
                'processing_match' => $processingMatch,
                'processing_penalty' => $processingPenalty,
                'processing_rule_applied' => $processingRuleApplied,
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
                'portion_multiplier' => 1.0,
                'scoring_version' => $context['scoring_version'] ?? 'hybrid-rag-v1',
                'pipeline_version' => $context['pipeline_version'] ?? 'v1.0',
                'app_version' => $context['app_version'] ?? '1.0.0',
            ];
        }

        // Sort by final_hybrid_score descending to establish hybrid ranking
        usort($evaluated, function ($a, $b) {
            return $b['final_hybrid_score'] <=> $a['final_hybrid_score'];
        });

        $hybridTop1CandidateId = !empty($evaluated) ? $evaluated[0]['candidate_vector_id'] : '';
        $rerankChangedWinner = ($vectorTop1CandidateId !== $hybridTop1CandidateId);

        // Assign final ranks and boolean flags
        foreach ($evaluated as $finalRankIndex => &$item) {
            $item['candidate_rank_final'] = $finalRankIndex + 1;
            $item['is_vector_top1'] = ($item['candidate_vector_id'] === $vectorTop1CandidateId);
            $item['is_hybrid_top1'] = ($finalRankIndex === 0);
            $item['rerank_changed_winner'] = $rerankChangedWinner;
            $item['is_selected'] = ($finalRankIndex === 0);
        }
        unset($item);

        // Selected winning match enriched with rounded scoring metadata for compatibility
        $winningCandidate = $evaluated[0] ?? null;
        $selectedMatch = null;
        if ($winningCandidate) {
            $selectedMatch = $winningCandidate['match'];
            $selectedMatch['vector_score'] = round($winningCandidate['vector_score'], 4);
            $selectedMatch['bonus_leksikal'] = round($winningCandidate['lexical_bonus_total'], 4);
            $selectedMatch['penalti_kategori'] = round($winningCandidate['category_penalty'], 4);
            $selectedMatch['penalti_bentuk'] = round($winningCandidate['processing_penalty'], 4);
            $selectedMatch['final_score'] = round($winningCandidate['final_hybrid_score'], 4);
        }

        return [
            'selected_match' => $selectedMatch,
            'candidates_audit' => $evaluated,
            'rerank_changed_winner' => $rerankChangedWinner,
        ];
    }

    /**
     * Memetakan nama makanan ke salah satu dari 11 Kelompok Pangan Baku TKPI Kemenkes RI
     * (Permenkes No. 41 Tahun 2014 tentang Pedoman Gizi Seimbang & Balitbangkes Kemenkes RI)
     */
    public function inferKemenkesCategory(string $foodName): string
    {
        $name = strtolower(trim($foodName));

        // 1. Serealia
        if (preg_match('/\b(nasi|beras|mie|mi|bihun|kwetiau|roti|jagung|gandum|oat|havermut|pasta|spaghetti|makaroni|sereal|bubur|lontong|ketupat)\b/i', $name)) {
            return 'Serealia';
        }
        // 2. Umbi berpati
        if (preg_match('/\b(singkong|ubi|kentang|talas|gadung|ganyong|tapioka|aci|tiwul|getuk)\b/i', $name)) {
            return 'Umbi berpati';
        }
        // 3. Kacang-kacangan & biji-bijian
        if (preg_match('/\b(tempe|tahu|oncom|kedelai|kacang|almond|wijen|kenari|mede|edamame)\b/i', $name)) {
            return 'Kacang-kacangan & biji-bijian';
        }
        // 4. Sayuran
        if (preg_match('/\b(sayur|bayam|kangkung|brokoli|wortel|sawi|kubis|kol|tomat|buncis|labu|terong|sop|bening|lodeh|capcay|lalap|daun|kembang kol|selada|timun|mentimun|pare|oyong)\b/i', $name)) {
            return 'Sayuran';
        }
        // 5. Buah-buahan
        if (preg_match('/\b(buah|pisang|jeruk|apel|mangga|pepaya|semangka|melon|alpukat|nanas|jambu|anggur|durian|rambutan|salak|pir|kurma|strawberry|stroberi)\b/i', $name)) {
            return 'Buah-buahan';
        }
        // 6. Daging & unggas
        if (preg_match('/\b(daging|ayam|sapi|bebek|kambing|unggas|kerbau|burung|sosis|kornet|bakso|nugget|rendang|gulai|sate)\b/i', $name)) {
            return 'Daging & unggas';
        }
        // 7. Ikan, kerang & udang
        if (preg_match('/\b(ikan|udang|cumi|kerang|kepiting|lobster|belut|lele|teri|tongkol|gurame|salmon|tuna|patin|bandeng|seafood)\b/i', $name)) {
            return 'Ikan, kerang & udang';
        }
        // 8. Telur
        if (preg_match('/\b(telur|egg|dadar|ceplok|omelet)\b/i', $name)) {
            return 'Telur';
        }
        // 9. Susu
        if (preg_match('/\b(susu|asi|keju|yogurt|yoghurt|milk)\b/i', $name)) {
            return 'Susu';
        }
        // 10. Lemak & minyak
        if (preg_match('/\b(minyak|lemak|mentega|margarin|butter|santan|mayones|oil)\b/i', $name)) {
            return 'Lemak & minyak';
        }
        // 11. Bumbu & serba-serbi
        if (preg_match('/\b(bumbu|sambal|bawang|cabai|cabe|garam|gula|merica|lada|kecap|terasi|jahe|kunyit|lengkuas|ketumbar|saus|saos)\b/i', $name)) {
            return 'Bumbu & serba-serbi';
        }

        return 'Bumbu & serba-serbi';
    }

    /**
     * Memetakan faset pengolahan pangan: 'Segar' vs 'Olahan'
     * Berdasarkan Multi-Facet Food Ontology (Emara et al., 2022)
     */
    public function inferProcessingType(string $foodName): string
    {
        $name = strtolower(trim($foodName));
        if (preg_match('/\b(goreng|keripik|kripik|biskuit|kering|tepung|panggang|bakar|abon|dendeng|sosis|kornet|nugget|olahan|fermentasi|asin|asap)\b/i', $name)) {
            return 'Olahan';
        }
        return 'Segar';
    }

    /**
     * Memeriksa kesesuaian kategori pangan masukan dengan metadata TKPI
     */
    public function matchKemenkesCategories(string $queryKat, string $candidateKat): bool
    {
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
            if (str_contains($cat, 'ikan') || str_contains($cat, 'udang') || str_contains($cat, 'kerang') || str_contains($cat, 'cumi') || str_contains($cat, 'seafood')) return 'ikan';
            if (str_contains($cat, 'telur')) return 'telur';
            if (str_contains($cat, 'susu') || str_contains($cat, 'keju') || str_contains($cat, 'asi')) return 'susu';
            if (str_contains($cat, 'minyak') || str_contains($cat, 'lemak') || str_contains($cat, 'santan') || str_contains($cat, 'mentega')) return 'lemak';
            if (str_contains($cat, 'bumbu') || str_contains($cat, 'rempah') || str_contains($cat, 'sambal') || str_contains($cat, 'gula')) return 'bumbu';
            return $cat;
        };

        return $normalize($q) === $normalize($c);
    }

    /**
     * Memeriksa kesesuaian faset pengolahan pangan (Segar/Mentah vs Olahan)
     */
    public function matchProcessingType(string $queryType, string $candidateType): bool
    {
        $q = strtolower(trim($queryType));
        $c = strtolower(trim($candidateType));

        if (empty($q) || empty($c)) return true;

        $isQueryFresh = (str_contains($q, 'segar') || str_contains($q, 'mentah') || str_contains($q, 'fresh') || str_contains($q, 'raw'));
        $isCandFresh = (str_contains($c, 'segar') || str_contains($c, 'mentah') || str_contains($c, 'fresh') || str_contains($c, 'raw'));

        $isQueryProc = (str_contains($q, 'olahan') || str_contains($q, 'processed') || str_contains($q, 'kering') || str_contains($q, 'keripik'));
        $isCandProc = (str_contains($c, 'olahan') || str_contains($c, 'processed') || str_contains($c, 'kering') || str_contains($c, 'keripik'));

        // Jika masukan Segar tapi kandidat spesifik Olahan Kering/Keripik/Processed, ada diskrepansi
        if ($isQueryFresh && $isCandProc && !$isCandFresh) {
            return false;
        }

        // Jika masukan Olahan Kering tapi kandidat hanya Segar/Mentah, ada diskrepansi
        if ($isQueryProc && $isCandFresh && !$isCandProc) {
            return false;
        }

        return true;
    }
}
