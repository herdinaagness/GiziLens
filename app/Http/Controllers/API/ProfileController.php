<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

use App\Models\ChildProfile;
use Illuminate\Support\Facades\Validator;
use Carbon\Carbon;
use App\Models\MotherProfile;

class ProfileController extends Controller
{
    public function storeChild(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'birth_date' => 'required|date',
            'gender' => 'required|string|max:20',
            'allergies' => 'nullable',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        // Normalisasi gender ke 'L' atau 'P'
        $genderInput = strtoupper(trim($request->gender));
        $gender = (str_starts_with($genderInput, 'P') || $genderInput === 'PEREMPUAN' || $genderInput === 'F') ? 'P' : 'L';

        // Normalisasi allergies (array atau string dipisah koma)
        $allergies = $request->allergies;
        if (is_string($allergies)) {
            $allergies = array_values(array_filter(array_map('trim', explode(',', $allergies))));
        } elseif (!is_array($allergies)) {
            $allergies = [];
        }

        $child = ChildProfile::create([
            'user_id' => $request->user()->id,
            'name' => trim($request->name),
            'birth_date' => Carbon::parse($request->birth_date)->toDateString(),
            'gender' => $gender,
            'allergies' => $allergies,
        ]);

        return response()->json([
            'message' => 'Child profile successfully created',
            'data' => $child
        ], 201);
    }

    public function updateChild(Request $request, $id)
    {
        $child = ChildProfile::where('user_id', $request->user()->id)->where('id', $id)->first();

        if (!$child) {
            return response()->json(['message' => 'Child profile not found'], 404);
        }

        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'birth_date' => 'required|date',
            'gender' => 'required|string|max:20',
            'allergies' => 'nullable',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $genderInput = strtoupper(trim($request->gender));
        $gender = (str_starts_with($genderInput, 'P') || $genderInput === 'PEREMPUAN' || $genderInput === 'F') ? 'P' : 'L';

        $allergies = $request->allergies;
        if (is_string($allergies)) {
            $allergies = array_values(array_filter(array_map('trim', explode(',', $allergies))));
        } elseif (!is_array($allergies)) {
            $allergies = [];
        }

        $child->update([
            'name' => trim($request->name),
            'birth_date' => Carbon::parse($request->birth_date)->toDateString(),
            'gender' => $gender,
            'allergies' => $allergies,
        ]);

        return response()->json([
            'message' => 'Child profile updated successfully',
            'data' => $child->fresh()
        ]);
    }

    public function destroyChild(Request $request, $id)
    {
        $child = ChildProfile::where('user_id', $request->user()->id)->where('id', $id)->first();

        if (!$child) {
            return response()->json(['message' => 'Child profile not found'], 404);
        }

        $child->delete();

        return response()->json([
            'message' => 'Child profile deleted successfully'
        ]);
    }

    public function updateMotherProfile(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'nullable|string|max:255',
            'full_name' => 'nullable|string|max:255',
            'birth_date' => 'nullable|date',
            'status' => 'nullable|string|max:100',
            'allergies' => 'nullable',
            'hpl' => 'nullable|date',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $user = $request->user();

        // 1. Update nama user dan sinkronkan ke profil ibu
        $name = trim($request->input('name', $request->input('full_name', '')));
        if (!empty($name)) {
            $user->name = $name;
            $user->save();
        }

        // 2. Normalisasi allergies jika ada di request
        $allergies = null;
        if ($request->has('allergies')) {
            $rawAllergies = $request->allergies;
            if (is_string($rawAllergies)) {
                $allergies = array_values(array_filter(array_map('trim', explode(',', $rawAllergies))));
            } elseif (is_array($rawAllergies)) {
                $allergies = $rawAllergies;
            } else {
                $allergies = [];
            }
        }

        $profile = $user->motherProfile;

        if (!$profile) {
            $profile = MotherProfile::create([
                'user_id' => $user->id,
                'full_name' => !empty($name) ? $name : $user->name,
                'birth_date' => $request->birth_date ? Carbon::parse($request->birth_date)->toDateString() : now()->subYears(25)->toDateString(),
                'status' => $request->status ?? 'Sedang Menyusui',
                'allergies' => $allergies ?? [],
                'hpl' => $request->hpl ? Carbon::parse($request->hpl)->toDateString() : null,
            ]);
        } else {
            $updateData = [];
            if (!empty($name)) {
                $updateData['full_name'] = $name;
            }
            if ($request->has('birth_date') && !empty($request->birth_date)) {
                $updateData['birth_date'] = Carbon::parse($request->birth_date)->toDateString();
            }
            if ($request->has('status') && !empty($request->status)) {
                $updateData['status'] = $request->status;
            }
            if ($allergies !== null) {
                $updateData['allergies'] = $allergies;
            }
            if ($request->has('hpl')) {
                $updateData['hpl'] = !empty($request->hpl) ? Carbon::parse($request->hpl)->toDateString() : null;
            }

            if (!empty($updateData)) {
                $profile->update($updateData);
            }
        }

        return response()->json([
            'message' => 'Mother profile updated successfully',
            'data' => $profile->fresh()
        ]);
    }

    public function getProfile(Request $request)
    {
        $user = $request->user()->load(['motherProfile', 'childrenProfiles']);

        return response()->json([
            'message' => 'Profile retrieved successfully',
            'data' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'mother_profile' => $user->motherProfile,
                'children' => $user->childrenProfiles,
            ]
        ]);
    }
}
