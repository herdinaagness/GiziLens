<?php

namespace App\Services;

use Illuminate\Support\Facades\File;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

class AKGCalculatorService
{
    protected array $akgData;

    public function __construct()
    {
        $path = base_path('resources/data/akg.json');
        if (File::exists($path)) {
            $this->akgData = json_decode(File::get($path), true);
        } else {
            Log::error("File akg.json tidak ditemukan di {$path}");
            $this->akgData = [];
        }
    }

    /**
     * Menghitung target AKG untuk Anak
     */
    public function calculateForChild(string $birthDate): array
    {
        $ageMonths = Carbon::parse($birthDate)->diffInMonths(Carbon::now());
        
        $key = '4-6_tahun'; // Default
        
        if ($ageMonths <= 5) {
            $key = '0-5_bulan';
        } elseif ($ageMonths <= 11) {
            $key = '6-11_bulan';
        } elseif ($ageMonths <= 36) { // 1-3 tahun
            $key = '1-3_tahun';
        }

        return $this->akgData['anak'][$key] ?? $this->getDefaultChildAkg();
    }

    /**
     * Menghitung target AKG untuk Ibu
     */
    public function calculateForMother(string $birthDate, ?string $status = null): array
    {
        $ageYears = Carbon::parse($birthDate)->diffInYears(Carbon::now());
        
        // Tentukan kategori umur basis
        $baseKey = '19-29_tahun';
        if ($ageYears >= 10 && $ageYears <= 12) {
            $baseKey = '10-12_tahun';
        } elseif ($ageYears >= 13 && $ageYears <= 15) {
            $baseKey = '13-15_tahun';
        } elseif ($ageYears >= 16 && $ageYears <= 18) {
            $baseKey = '16-18_tahun';
        } elseif ($ageYears >= 30) {
            $baseKey = '30-49_tahun';
        }

        $baseAkg = $this->akgData['perempuan_basis'][$baseKey] ?? $this->getDefaultMotherAkg();
        
        // Tentukan penambahan berdasarkan status
        $additionalAkg = null;
        if ($status) {
            $statusLower = strtolower($status);
            if (str_contains($statusLower, 'hamil trimester 1')) {
                $additionalAkg = $this->akgData['tambahan_ibu']['hamil_trimester_1'] ?? null;
            } elseif (str_contains($statusLower, 'hamil trimester 2')) {
                $additionalAkg = $this->akgData['tambahan_ibu']['hamil_trimester_2'] ?? null;
            } elseif (str_contains($statusLower, 'hamil trimester 3')) {
                $additionalAkg = $this->akgData['tambahan_ibu']['hamil_trimester_3'] ?? null;
            } elseif (str_contains($statusLower, 'menyusui 6 bulan pertama') || str_contains($statusLower, 'menyusui (< 6 bulan)')) {
                $additionalAkg = $this->akgData['tambahan_ibu']['menyusui_6_bulan_pertama'] ?? null;
            } elseif (str_contains($statusLower, 'menyusui 6 bulan kedua') || str_contains($statusLower, 'menyusui (> 6 bulan)')) {
                $additionalAkg = $this->akgData['tambahan_ibu']['menyusui_6_bulan_kedua'] ?? null;
            }
        }

        // Jumlahkan basis + tambahan
        if ($additionalAkg) {
            foreach ($baseAkg as $nutrient => $value) {
                if (isset($additionalAkg[$nutrient])) {
                    $baseAkg[$nutrient] += $additionalAkg[$nutrient];
                }
            }
        }

        return $baseAkg;
    }

    private function getDefaultChildAkg(): array
    {
        return [
            "kalori" => 1050, "protein" => 20, "lemak" => 45, "karbohidrat" => 215, 
            "serat" => 19, "air" => 1150, "kalsium" => 650, "zat_besi" => 7,
            "vitamin_a" => 400, "vitamin_c" => 40, "vitamin_d" => 15
        ];
    }

    private function getDefaultMotherAkg(): array
    {
        return [
            "kalori" => 2250, "protein" => 60, "lemak" => 65, "karbohidrat" => 360, 
            "serat" => 32, "air" => 2350, "kalsium" => 1000, "zat_besi" => 18,
            "vitamin_a" => 600, "vitamin_c" => 75, "vitamin_d" => 15
        ];
    }
}
