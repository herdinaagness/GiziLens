<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\FoodLog;
use App\Models\MotherProfile;
use App\Models\ChildProfile;
use App\Services\OpenRouterService;
use App\Services\AKGCalculatorService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

class WeeklyTipsController extends Controller
{
    protected OpenRouterService $openRouterService;
    protected AKGCalculatorService $akgService;

    public function __construct()
    {
        $this->openRouterService = new OpenRouterService();
        $this->akgService = new AKGCalculatorService();
    }

    /**
     * Generate weekly nutrition tips based on family's food log history
     */
    public function index(Request $request)
    {
        Log::info('════════════════════════════════════════════════════════════════');
        Log::info('║ GENERATE WEEKLY TIPS - START');
        Log::info('════════════════════════════════════════════════════════════════');

        try {
            $user = $request->user();
            
            // Get date range (last 7 days)
            $endDate = Carbon::now();
            $startDate = Carbon::now()->subDays(7);
            
            Log::info('[WeeklyTips] Date range', [
                'start' => $startDate->toDateString(),
                'end' => $endDate->toDateString(),
            ]);

            // Get all profiles for this user
            $motherProfile = MotherProfile::where('user_id', $user->id)->first();
            $childProfiles = ChildProfile::where('user_id', $user->id)->get();
            
            if (!$motherProfile && $childProfiles->isEmpty()) {
                return response()->json([
                    'message' => 'No profiles found',
                    'tips' => 'Lengkapi profil keluarga Anda untuk mendapatkan tips nutrisi personal.',
                ], 200);
            }

            $profilesData = [];

            // Process mother profile
            if ($motherProfile) {
                $motherLogs = FoodLog::where('user_id', $user->id)
                    ->where('target_type', 'MOTHER')
                    ->where('target_id', $motherProfile->id)
                    ->whereBetween('meal_time', [$startDate, $endDate])
                    ->get();

                if ($motherLogs->isEmpty()) {
                    $motherLogs = FoodLog::where('user_id', $user->id)
                        ->where('target_type', 'MOTHER')
                        ->where('target_id', $motherProfile->id)
                        ->orderBy('meal_time', 'desc')
                        ->take(15)
                        ->get();
                }

                $akgData = $this->akgService->calculateForMother($motherProfile->birth_date, $motherProfile->status);

                $profilesData[] = $this->buildProfileData(
                    $motherProfile->user->name ?? 'Ibu',
                    'Ibu (' . ($motherProfile->status ?? 'Tidak Hamil') . ')',
                    $motherProfile->status ?? 'Tidak Hamil',
                    $motherProfile->allergies ?? [],
                    null,
                    $motherLogs,
                    $akgData['kalori'] ?? 2550,
                    $akgData['protein'] ?? 75,
                    $akgData['lemak'] ?? 60,
                    $akgData['karbohidrat'] ?? 300,
                    $akgData['zat_besi'] ?? 27,
                    $akgData['kalsium'] ?? 1000
                );
            }

            // Process child profiles
            foreach ($childProfiles as $child) {
                $childLogs = FoodLog::where('user_id', $user->id)
                    ->where('target_type', 'CHILD')
                    ->where('target_id', $child->id)
                    ->whereBetween('meal_time', [$startDate, $endDate])
                    ->get();

                if ($childLogs->isEmpty()) {
                    $childLogs = FoodLog::where('user_id', $user->id)
                        ->where('target_type', 'CHILD')
                        ->where('target_id', $child->id)
                        ->orderBy('meal_time', 'desc')
                        ->take(15)
                        ->get();
                }

                $ageMonths = Carbon::parse($child->birth_date)->diffInMonths(Carbon::now());
                $akgData = $this->akgService->calculateForChild($child->birth_date);

                $profilesData[] = $this->buildProfileData(
                    $child->name,
                    "Anak (Usia: {$ageMonths} bulan)",
                    null,
                    $child->allergies ?? [],
                    $ageMonths,
                    $childLogs,
                    $akgData['kalori'] ?? 1400,
                    $akgData['protein'] ?? 40,
                    $akgData['lemak'] ?? 35,
                    $akgData['karbohidrat'] ?? 150,
                    $akgData['zat_besi'] ?? 10,
                    $akgData['kalsium'] ?? 500
                );
            }

            Log::info('[WeeklyTips] Profiles processed', [
                'count' => count($profilesData),
            ]);

            // Generate tips using OpenRouter AI
            $context = [
                'profiles' => $profilesData,
                'date_range' => [
                    'start' => $startDate->format('d M Y'),
                    'end' => $endDate->format('d M Y'),
                ],
            ];

            $tips = $this->generateWeeklyTips($context);

            Log::info('[WeeklyTips] Tips generated successfully', [
                'tips_length' => strlen($tips),
            ]);

            Log::info('════════════════════════════════════════════════════════════════');
            Log::info('║ GENERATE WEEKLY TIPS - COMPLETED');
            Log::info('════════════════════════════════════════════════════════════════');

            return response()->json([
                'message' => 'Tips generated successfully',
                'tips' => $tips,
                'generated_at' => Carbon::now()->toIso8601String(),
            ], 200);

        } catch (\Exception $e) {
            Log::error('════════════════════════════════════════════════════════════════');
            Log::error('║ GENERATE WEEKLY TIPS - ERROR');
            Log::error('════════════════════════════════════════════════════════════════');
            Log::error('[WeeklyTips] Exception', [
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'message' => 'Failed to generate tips',
                'error' => $e->getMessage(),
                'tips' => 'Terjadi kesalahan saat membuat tips. Silakan coba lagi nanti.',
            ], 500);
        }
    }

    /**
     * Build profile data for AI context
     */
    private function buildProfileData(
        string $name,
        string $role,
        ?string $status,
        array $allergies,
        ?int $ageMonths,
        $logs,
        int $targetCalories,
        int $targetProtein,
        int $targetFat,
        int $targetCarbs,
        int $targetIron,
        int $targetCalcium
    ): array {
        $logsCount = $logs->count();
        
        $recentFoods = $logs->pluck('food_name_detected')
            ->filter()
            ->unique()
            ->values()
            ->toArray();
        
        // Calculate averages
        $avgCalories = $logsCount > 0 ? $logs->avg('calories_kcal') : 0;
        $avgProtein = $logsCount > 0 ? $logs->avg('protein_g') : 0;
        $avgFat = $logsCount > 0 ? $logs->avg('fat_g') : 0;
        $avgCarbs = $logsCount > 0 ? $logs->avg('carbs_g') : 0;
        $avgIron = $logsCount > 0 ? $logs->avg('iron_mg') : 0;
        $avgCalcium = $logsCount > 0 ? $logs->avg('calcium_mg') : 0;

        // Calculate compliance (average of all nutrients)
        $caloriesPercent = $targetCalories > 0 ? ($avgCalories / $targetCalories) * 100 : 0;
        $proteinPercent = $targetProtein > 0 ? ($avgProtein / $targetProtein) * 100 : 0;
        $fatPercent = $targetFat > 0 ? ($avgFat / $targetFat) * 100 : 0;
        $carbsPercent = $targetCarbs > 0 ? ($avgCarbs / $targetCarbs) * 100 : 0;
        $ironPercent = $targetIron > 0 ? ($avgIron / $targetIron) * 100 : 0;
        $calciumPercent = $targetCalcium > 0 ? ($avgCalcium / $targetCalcium) * 100 : 0;

        $compliance = ($caloriesPercent + $proteinPercent + $fatPercent + $carbsPercent + $ironPercent + $calciumPercent) / 6;

        // Determine status
        $statusLabel = $compliance >= 80 ? 'Baik' : ($compliance >= 50 ? 'Cukup' : 'Perlu Perhatian');

        // Find deficiencies
        $deficiencies = [];
        if ($proteinPercent < 80) $deficiencies[] = 'Protein';
        if ($ironPercent < 80) $deficiencies[] = 'Zat Besi';
        if ($calciumPercent < 80) $deficiencies[] = 'Kalsium';
        if ($carbsPercent < 80) $deficiencies[] = 'Karbohidrat';
        if ($fatPercent < 80) $deficiencies[] = 'Lemak';

        $data = [
            'name' => $name,
            'role' => $role,
            'compliance' => round($compliance, 1),
            'status_label' => $statusLabel,
            'logs_count' => $logsCount,
            'recent_foods' => $recentFoods,
            'allergies' => $allergies,
            'macros' => [
                'Kalori' => [
                    'avg' => round($avgCalories, 1),
                    'target' => $targetCalories,
                    'percent' => round($caloriesPercent, 1),
                ],
                'Protein' => [
                    'avg' => round($avgProtein, 1),
                    'target' => $targetProtein,
                    'percent' => round($proteinPercent, 1),
                ],
                'Lemak' => [
                    'avg' => round($avgFat, 1),
                    'target' => $targetFat,
                    'percent' => round($fatPercent, 1),
                ],
                'Karbohidrat' => [
                    'avg' => round($avgCarbs, 1),
                    'target' => $targetCarbs,
                    'percent' => round($carbsPercent, 1),
                ],
                'Zat Besi' => [
                    'avg' => round($avgIron, 1),
                    'target' => $targetIron,
                    'percent' => round($ironPercent, 1),
                ],
                'Kalsium' => [
                    'avg' => round($avgCalcium, 1),
                    'target' => $targetCalcium,
                    'percent' => round($calciumPercent, 1),
                ],
            ],
            'deficiencies' => $deficiencies,
        ];

        if ($status) {
            $data['status'] = $status;
        }

        if ($ageMonths !== null) {
            $data['age_months'] = $ageMonths;
        }

        return $data;
    }

    /**
     * Generate weekly tips using OpenRouter
     */
    private function generateWeeklyTips(array $context): string
    {
        Log::info('[WeeklyTips] Generating tips with OpenRouter', [
            'profiles_count' => count($context['profiles'] ?? []),
        ]);
        
        $prompt = $this->buildTipsPrompt($context);
        
        $systemPrompt = 'Anda adalah Konsultan Medis Spesialis Nutrisi Ibu & Anak dan Pakar Pencegahan Stunting (Stunting Prevention Specialist) dari Gizilens. Tugas Anda adalah memberikan panduan dan analisis gizi mingguan yang sangat relevan, berbasis bukti medis, profesional, empati, singkat, padat, dan mudah diterapkan.';
        
        return $this->openRouterService->chat($systemPrompt, $prompt, 0.5, 750);
    }
    
    /**
     * Build prompt for weekly tips generation
     */
    private function buildTipsPrompt(array $context): string
    {
        $prompt = "Berdasarkan data rekam asupan makanan dan profil kesehatan keluarga minggu ini, susunlah Panduan Evaluasi Nutrisi & Pencegahan Stunting Personal.\n\n";
        
        $prompt .= "## PROFIL KELUARGA & RIWAYAT ASUPAN:\n\n";
        
        foreach ($context['profiles'] as $profile) {
            $prompt .= "### Nama: {$profile['name']} ({$profile['role']})\n";
            
            if (isset($profile['age_months'])) {
                $prompt .= "- Usia Balita: {$profile['age_months']} bulan\n";
            }
            
            if (isset($profile['status'])) {
                $prompt .= "- Status Ibu: {$profile['status']}\n";
            }
            
            if (!empty($profile['allergies'])) {
                $prompt .= "- Riwayat Alergi: " . implode(', ', $profile['allergies']) . "\n";
            } else {
                $prompt .= "- Riwayat Alergi: Tidak ada\n";
            }
            
            $prompt .= "- Riwayat Makanan Terbaru: " . (!empty($profile['recent_foods']) ? implode(', ', $profile['recent_foods']) : 'Belum ada catatan makanan khusus') . "\n";
            $prompt .= "- Tingkat Kepatuhan Gizi: {$profile['compliance']}%\n";
            $prompt .= "- Status Kelengkapan Gizi: {$profile['status_label']}\n\n";
            
            $prompt .= "**Asupan Nutrisi Harian vs Target AKG:**\n";
            foreach ($profile['macros'] as $nutrient => $data) {
                $percent = round($data['percent']);
                $emoji = $percent >= 80 ? '✅ (Cukup)' : ($percent >= 50 ? '⚠️ (Kurang)' : '❌ (Sangat Kurang)');
                $prompt .= "- {$nutrient}: Rata-rata {$data['avg']} (Target: {$data['target']}) -> {$percent}% {$emoji}\n";
            }
            
            if (!empty($profile['deficiencies'])) {
                $prompt .= "- Defisit Nutrisi Utama: " . implode(', ', $profile['deficiencies']) . "\n";
            }
            
            $prompt .= "\n---\n\n";
        }
        
        $prompt .= "## PETUNJUK PENULISAN PANDUAN GIZI:\n";
        $prompt .= "1. **SINGKAT & PADAT**: Tuliskan respon secara ringkas, padat, dan direct to the point (maksimal 180-250 kata). Hindari basa-basi berlebih.\n";
        $prompt .= "2. **Evaluasi Riwayat Makanan**: Sebutkan makanan yang telah dicatat (misal: " . ($context['profiles'][0]['recent_foods'][0] ?? 'makanan harian') . ") dan evaluasi kecukupan nutrisinya.\n";
        $prompt .= "3. **Fokus Pencegahan Stunting**: Untuk anak balita, berikan rekomendasi spesifik protein hewani (telur, ikan kembung, ayam, daging), kalsium, zat besi, dan zinc yang krusial mencegah stunting.\n";
        $prompt .= "4. **Nutrisi Ibu**: Berikan saran asupan energi, zat besi, asam folat, dan kalsium untuk menjaga kesehatan ibu hamil/menyusui/pascamelahirkan.\n";
        $prompt .= "5. **Keamanan Alergi**: Pastikan hindari bahan makanan yang terdaftar dalam riwayat alergi.\n";
        $prompt .= "6. **Tabel Markdown Rapi**: Jika menyajikan ide jadwal menu harian atau ringkasan nutrisi, gunakan format Tabel Markdown (contoh: | Waktu | Menu Makanan | Manfaat Nutrisi |) agar sangat rapi dan profesional.\n\n";
        $prompt .= "Sajikan respon dalam format Markdown rapi yang mudah dibaca pada layar HP.";
        
        return $prompt;
    }
}
