<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

class SipasemEnhancementController extends Controller
{
    private function writeAudit(Request $request, string $action, string $detail): void
    {
        $user = $request->user();
        $entry = [
            'time' => now('Asia/Makassar')->format('Y-m-d H:i:s') . ' WITA',
            'user' => $user?->name ?? 'Sistem / Tamu',
            'email' => $user?->email ?? '-',
            'role' => $user?->role ?? 'guest',
            'action' => $action,
            'detail' => $detail,
            'ip' => $request->ip(),
        ];

        $path = storage_path('logs/sipasem_audit.jsonl');
        file_put_contents($path, json_encode($entry, JSON_UNESCAPED_UNICODE) . PHP_EOL, FILE_APPEND | LOCK_EX);
    }

    /**
     * 1. Anomaly Guard: Validasi kewajaran harga terhadap HET sebelum disimpan
     */
    public function validatePriceGuard(Request $request): JsonResponse
    {
        $data = $request->validate([
            'commodity_name' => ['required', 'string', 'max:120'],
            'price' => ['required', 'numeric', 'min:100'],
            'het' => ['nullable', 'numeric', 'min:100'],
        ]);

        $price = (float) $data['price'];
        $het = isset($data['het']) ? (float) $data['het'] : null;

        if ($het && $het > 0) {
            $minAllowed = $het * 0.4;
            $maxAllowed = $het * 2.5;

            if ($price < $minAllowed || $price > $maxAllowed) {
                $this->writeAudit(
                    $request,
                    'ANOMALY_GUARD_BLOCKED',
                    "Input harga tidak wajar untuk {$data['commodity_name']}: Rp " . number_format($price, 0, ',', '.') . " (HET Rp " . number_format($het, 0, ',', '.') . ")"
                );

                return response()->json([
                    'valid' => false,
                    'message' => sprintf(
                        'Anomaly Guard: Harga Rp %s untuk %s terlalu jauh dari HET (Rp %s). Rentang wajar sistem: Rp %s – Rp %s.',
                        number_format($price, 0, ',', '.'),
                        $data['commodity_name'],
                        number_format($het, 0, ',', '.'),
                        number_format($minAllowed, 0, ',', '.'),
                        number_format($maxAllowed, 0, ',', '.')
                    ),
                ], 422);
            }

            $diffPercent = round((($price - $het) / $het) * 100, 1);

            return response()->json([
                'valid' => true,
                'diff_percent' => $diffPercent,
                'status' => $diffPercent <= 0 ? 'Sesuai / Di Bawah HET' : 'Di Atas HET (+' . $diffPercent . '%)',
                'message' => 'Harga lolos validasi kewajaran sistem (Anomaly Guard).',
            ]);
        }

        return response()->json([
            'valid' => true,
            'diff_percent' => 0,
            'status' => 'Tervalidasi',
            'message' => 'Harga valid.',
        ]);
    }

    /**
     * 2. Catat aktivitas cepat (misal: Penjual konfirmasi harga hari ini)
     */
    public function recordActivity(Request $request): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', 'string', 'max:80'],
            'detail' => ['required', 'string', 'max:255'],
        ]);

        $this->writeAudit($request, $data['action'], $data['detail']);

        return response()->json([
            'message' => 'Aktivitas berhasil dicatat ke Audit Log server.',
        ]);
    }

    /**
     * 3. Jejak Audit Keamanan untuk Panel Admin
     */
    public function auditLogs(Request $request): JsonResponse
    {
        if ($request->user()?->role !== 'admin') {
            return response()->json(['message' => 'Akses ditolak. Khusus Admin Palopo.'], 403);
        }

        $path = storage_path('logs/sipasem_audit.jsonl');
        $logs = [];

        if (file_exists($path)) {
            $lines = array_filter(explode(PHP_EOL, trim(file_get_contents($path))));
            foreach (array_reverse(array_slice($lines, -25)) as $line) {
                $decoded = json_decode($line, true);
                if (is_array($decoded)) {
                    $logs[] = $decoded;
                }
            }
        }

        if (empty($logs)) {
            $logs[] = [
                'time' => now('Asia/Makassar')->format('Y-m-d H:i:s') . ' WITA',
                'user' => $request->user()->name,
                'email' => $request->user()->email,
                'role' => 'admin',
                'action' => 'SECURITY_MONITOR_ACTIVE',
                'detail' => 'Sanctum Token Guard, Throttle Rate-Limit, dan Anomaly Guard aktif.',
                'ip' => $request->ip(),
            ];
        }

        return response()->json(['logs' => $logs]);
    }

    /**
     * 4. Keluarkan sesi login di perangkat lain
     */
    public function revokeOtherSessions(Request $request): JsonResponse
    {
        $user = $request->user();
        $currentTokenId = $user->currentAccessToken()?->id;

        $revokedCount = $user->tokens()
            ->when($currentTokenId, fn ($q) => $q->where('id', '!=', $currentTokenId))
            ->delete();

        $this->writeAudit($request, 'REVOKE_OTHER_SESSIONS', "Mencabut {$revokedCount} token sesi perangkat lain.");

        return response()->json([
            'message' => "Berhasil mengamankan akun ({$revokedCount} sesi perangkat lain dikeluarkan).",
        ]);
    }

    /**
     * 5. Ganti kata sandi + rotasi ulang seluruh token Sanctum
     */
    public function changePassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'new_password' => ['required', 'string', 'min:6'],
        ]);

        $user = $request->user();

        if (! Hash::check($data['current_password'], $user->password)) {
            return response()->json(['message' => 'Kata sandi lama tidak sesuai.'], 422);
        }

        $user->update(['password' => Hash::make($data['new_password'])]);
        $user->tokens()->delete();

        $newToken = $user->createToken('sipasem-auth', [$user->role], now()->addMinutes(120))->plainTextToken;

        $this->writeAudit($request, 'PASSWORD_ROTATED', 'Kata sandi diperbarui dan seluruh token lama dicabut.');

        return response()->json([
            'message' => 'Kata sandi diperbarui dan seluruh sesi lama telah di-reset.',
            'access_token' => $newToken,
        ]);
    }

    /**
     * 6. Ekspor Rekap Data Toko & Harga Palopo ke CSV (Khusus Admin)
     */
    public function exportPricesCsv(Request $request): Response|JsonResponse
    {
        if ($request->user()?->role !== 'admin') {
            return response()->json(['message' => 'Akses ditolak. Khusus Admin Palopo.'], 403);
        }

        $rows = [
            ['Nama Toko', 'Kecamatan', 'Alamat', 'Status Verifikasi', 'Latitude', 'Longitude'],
        ];

        if (Schema::hasTable('stores')) {
            $stores = DB::table('stores')->get();
            foreach ($stores as $store) {
                $rows[] = [
                    $store->name ?? '-',
                    $store->district ?? '-',
                    $store->address ?? '-',
                    ! empty($store->is_verified) ? 'Terverifikasi' : 'Menunggu ACC',
                    $store->latitude ?? '-',
                    $store->longitude ?? '-',
                ];
            }
        }

        $csv = "\xEF\xBB\xBF";
        foreach ($rows as $row) {
            $escaped = array_map(fn ($v) => '"' . str_replace('"', '""', (string) $v) . '"', $row);
            $csv .= implode(',', $escaped) . "\r\n";
        }

        $this->writeAudit($request, 'EXPORT_CSV_REPORT', 'Mengunduh rekap laporan mitra toko & pemetaan Palopo (CSV).');

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="rekap-sipasem-palopo-' . date('Y-m-d') . '.csv"',
        ]);
    }
}