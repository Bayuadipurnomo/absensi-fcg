<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Model\sUser;
use App\Models\FaceEmbedding;
use App\Models\Attendance;

class FaceRecognitionController extends Controller
{
    public function showForm()
    {
        return view('attendance.from');
    }

    // helper jarak equirectangular
    protected function distanceMeters($lat1, $lon1, $lat2, $lon2)
    {
        $R = 6371000; // meter
        $x = deg2rad($lon2 - $lon1) * cos(deg2rad(($lat1 + $lat2)/2));
        $y = deg2rad($lat2 - $lat1);
        return (int) round(sqrt($x*$x + $y*$y) * $R);
    }

    // API: simpan descriptor wajah user
    public function storeEmbedding(Request $request)
    {
        $request->validate([
            'user_id' => 'required|exists:users,id',
            'descriptor' => 'required|array|size:128', // face-api.js menghasilkan 128 dimensi
            'label' => 'nullable|string',
        ]);

        $user = User::find($request->user_id);

        FaceEmbedding::create([
            'user_id' => $request->user_id,
            'descriptor' => json_encode($request->descriptor),
            'label' => $request->label ?? $user->name,
        ]);

        return response()->json(['success' => true, 'message' => 'Wajah berhasil diregistrasi.']);
    }

    // API: ambil semua embedding untuk FaceMatcher di client
    public function getEmbeddings()
    {
        $embeddings = FaceEmbedding::with('user')->get()->map(function($emb) {
            return [
                'user_id' => $emb->user_id,
                'label' => $emb->label,
                'descriptor' => $emb->descriptorArray,
            ];
        });

        return response()->json($embeddings);
    }

    // API: simpan attendance setelah face match + validasi geofence
    public function mark(Request $request)
    {
        $request->validate([
            'user_id' => 'required|exists:users,id',
            'lat' => 'required|numeric',
            'lng' => 'required|numeric',
        ]);

        $officeLat = (float) env('OFFICE_LAT', -6.200000);
        $officeLng = (float) env('OFFICE_LNG', 106.816666);
        $radius = (int) env('OFFICE_RADIUS_M', 150);

        $lat = (float) $request->lat;
        $lng = (float) $request->lng;
        $distance = $this->distanceMeters($lat, $lng, $officeLat, $officeLng);

        if ($distance > $radius) {
            return response()->json([
                'success' => false,
                'message' => "Di luar area absen (jarak ~{$distance} m)."
            ], 400);
        }

        Attendance::create([
            'user_id' => $request->user_id,
            'checked_at' => now(),
            'lat' => $lat,
            'lng' => $lng,
            'distance_m' => $distance,
            'is_within_geofence' => true,
        ]);

        $user = User::find($request->user_id);

        return response()->json([
            'success' => true,
            'message' => "Absensi tercatat untuk: {$user->name} (jarak ~{$distance} m)."
        ]);
    }
}