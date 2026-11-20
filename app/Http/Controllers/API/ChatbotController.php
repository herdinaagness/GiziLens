<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use App\Models\FoodLog;
use App\Models\MotherProfile;
use App\Models\ChildProfile;
use App\Models\GrowthRecord;
use App\Services\OpenRouterService;
use App\Services\AKGCalculatorService;
use Carbon\Carbon;

class ChatbotController extends Controller
{
    protected OpenRouterService $openRouterService;
    protected AKGCalculatorService $akgService;

    public function __construct()
    {
        $this->openRouterService = new OpenRouterService();
        $this->akgService = new AKGCalculatorService();
    }

    public function chat(Request $request)
    {
        set_time_limit(60);
        
        $request->validate([
            'message' => 'required|string',
            'target_profile' => 'nullable|string',
        ]);

        Log::info("Chatbot endpoint hit", [
            'message' => $request->message,
            'target_profile' => $request->target_profile,
        ]);

        $user = $request->user();

        $targetProfileName = $request->input('target_profile', 'Saya');

        // 1. Identify Subject (Mother or Child)
        $targetType = 'MOTHER';
        $targetId = null;
        $subjectName = $user->name;
        $subjectRole = 'Ibu';
        $allergies = [];
        $additionalContext = '';

        if ($targetProfileName === 'Saya' || empty($targetProfileName)) {
            $motherProfile = MotherProfile::where('user_id', $user->id)->first();
            if ($motherProfile) {
                $targetId = $motherProfile->id;
                $subjectRole = "Ibu (Status: " . ($motherProfile->status ?? 'Tidak Hamil') . ")";
                $allergies = $motherProfile->allergies ?? [];
            }
        } else {
            // Find child profile by name
            $childProfile = ChildProfile::where('user_id', $user->id)
                ->where('name', $targetProfileName)
                ->first();

            if (!$childProfile) {
                $childProfile = ChildProfile::where('user_id', $user->id)->first();
            }

            if ($childProfile) {
                $targetType = 'CHILD';
                $targetId = $childProfile->id;
                $subjectName = $childProfile->name;
                $ageMonths = Carbon::parse($childProfile->birth_date)->diffInMonths(Carbon::now());
                $subjectRole = "Anak Balita (Usia: {$ageMonths} bulan)";
                $allergies = $childProfile->allergies ?? [];

                // Fetch growth record for child
                $latestGrowth = GrowthRecord::where('user_id', $user->id)
                    ->where('target_type', 'CHILD')
                    ->where('target_id', $childProfile->id)
                    ->orderBy('measured_at', 'desc')
                    ->first();

                if ($latestGrowth) {
                    $additionalContext .= "\n- Data Tumbuh Kembang Terakhir: BB {$latestGrowth->weight_kg} kg, TB {$latestGrowth->height_cm} cm (Status: {$latestGrowth->status})";
                }
            }
        }

        // 2. Query Food Logs
        $todayLogs = [];
        $recentLogs = [];
        $todayCalories = 0;
        $todayProtein = 0;
        $todayCarbs = 0;
        $todayFat = 0;

        if ($targetId) {
            // Today's logs
            $todayLogsCollection = FoodLog::where('user_id', $user->id)
                ->where('target_type', $targetType)
                ->where('target_id', $targetId)
                ->whereDate('meal_time', Carbon::today())
                ->orderBy('meal_time', 'asc')
                ->get();

            foreach ($todayLogsCollection as $log) {
                $todayCalories += $log->calories_kcal;
                $todayProtein += $log->protein_g;
                $todayCarbs += $log->carbs_g;
                $todayFat += $log->fat_g;
                
                $time = $log->meal_time ? $log->meal_time->format('H:i') : '-';
                $todayLogs[] = "[{$time}] {$log->food_name_detected} ({$log->calories_kcal} kkal, {$log->protein_g}g protein, {$log->carbs_g}g karbo, {$log->fat_g}g lemak)";
            }

            // Recent 7-day logs
            $recentLogsCollection = FoodLog::where('user_id', $user->id)
                ->where('target_type', $targetType)
                ->where('target_id', $targetId)
                ->orderBy('meal_time', 'desc')
                ->take(15)
                ->get();

            foreach ($recentLogsCollection as $log) {
                $dateStr = $log->meal_time ? $log->meal_time->format('d M Y H:i') : '-';
                $recentLogs[] = "- {$dateStr}: {$log->food_name_detected} (" . round($log->calories_kcal) . " kkal, " . round($log->protein_g, 1) . "g protein)";
            }
        }

        // Build context prompt
        $todayLogsString = !empty($todayLogs) ? implode("\n", $todayLogs) : "Belum ada rekam asupan makanan yang di-scan/dicatat pada hari ini.";
        $recentLogsString = !empty($recentLogs) ? implode("\n", $recentLogs) : "Belum ada riwayat asupan makanan sebelumnya.";
        $allergiesString = !empty($allergies) ? implode(', ', $allergies) : 'Tidak ada alergi terdaftar';

        $akgData = [];
        if ($targetType === 'MOTHER' && isset($motherProfile)) {
            $akgData = $this->akgService->calculateForMother($motherProfile->birth_date, $motherProfile->status);
        } elseif ($targetType === 'CHILD' && isset($childProfile)) {
            $akgData = $this->akgService->calculateForChild($childProfile->birth_date);
        }

        $akgString = "";
        if (!empty($akgData)) {
            $akgString = "\nTARGET AKG HARIAN:\n- Kalori: {$akgData['kalori']} kkal\n- Protein: {$akgData['protein']}g\n- Lemak: {$akgData['lemak']}g\n- Karbo: {$akgData['karbohidrat']}g\n- Kalsium: {$akgData['kalsium']}mg";
        }

        $systemPrompt = "Anda adalah Gizilens AI, asisten & konsultan spesialis medis gizi profesional untuk ibu hamil, ibu menyusui, dan balita.

KONTEKS SUBJEK PENGGUNA TERPILIH:
- Subjek Aktif: {$subjectName}
- Kategori/Peran: {$subjectRole}
- Riwayat Alergi: {$allergiesString}{$additionalContext}{$akgString}

SUMMARY ASUPAN HARI INI (" . Carbon::now()->format('d M Y') . "):
- Total Kalori Hari Ini: " . round($todayCalories, 1) . " kkal (Target: " . ($akgData['kalori'] ?? '-') . " kkal)
- Total Protein Hari Ini: " . round($todayProtein, 1) . " gram (Target: " . ($akgData['protein'] ?? '-') . " g)
- Total Karbohidrat Hari Ini: " . round($todayCarbs, 1) . " gram (Target: " . ($akgData['karbohidrat'] ?? '-') . " g)
- Total Lemak Hari Ini: " . round($todayFat, 1) . " gram (Target: " . ($akgData['lemak'] ?? '-') . " g)

DAFTAR MAKANAN HARI INI:
{$todayLogsString}

RIWAYAT MAKANAN TERBARU (BEBERAPA HARI TERAKHIR):
{$recentLogsString}

PETUNJUK RESPONS:
1. Anda memegang data riwayat makanan dan profil subjek di atas secara REALTIME. Jika user bertanya seputar \"rekapan makanan\", \"makanan hari ini\", \"menu makanan\", \"apa yang saya/anak makan\", JAWAB DENGAN MENDAFTARKAN SECARA EKSPLISIT makanan dan total gizi dari data di atas!
2. Jika user bertanya seputar tumbuh kembang atau alergi, cocokkan dengan data profil subjek di atas.
3. Berikan saran yang ramah, medis, empati, singkat, padat, jelas, dan profesional (maksimal 2-3 paragraf ringkas).
4. Jika user bertanya di luar topik kesehatan gizi dan tumbuh kembang, ingatkan secara halus bahwa Anda adalah spesialis gizi.";

        try {
            $reply = $this->openRouterService->chat(
                $systemPrompt,
                $request->message,
                0.6,
                800
            );

            return response()->json([
                'reply' => $reply
            ]);

        } catch (\Exception $e) {
            Log::error("Chatbot Exception", ['message' => $e->getMessage()]);
            return response()->json([
                'message' => 'Internal Server Error',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}
