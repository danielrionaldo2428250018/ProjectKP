<?php

namespace App\Http\Controllers;

use App\Support\HadirRuntime;
use DomainException;
use Illuminate\Http\Request;
use InvalidArgumentException;
use JsonException;
use Throwable;

class IntegrationController extends Controller
{
    private function payload(Request $request): array
    {
        $raw = $request->getContent();
        abort_if(strlen($raw) > 1048576, 413);
        try {
            $data = json_decode($raw, true, 32, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        } catch (JsonException) {
            abort(400, 'JSON tidak valid.');
        }
        abort_unless(is_array($data), 422);

        return $data;
    }

    public function cloud(Request $request, string $secret)
    {
        $expected = (string) setting('FINGERSPOT_WEBHOOK_SECRET');
        abort_unless(cloud_enabled() && preg_match('/^[a-f0-9]{64}$/D', $expected), 503);
        abort_unless(hash_equals($expected, $secret), 401);
        $payload = $this->payload($request);
        abort_unless(is_string($payload['type'] ?? null), 422);
        HadirRuntime::database();
        try {
            $result = import_cloud_attlog($payload);
        } catch (DomainException) {
            abort(403);
        } catch (InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json(['success' => true] + $result);
    }

    public function lan(Request $request)
    {
        $expected = (string) setting('LAN_INGEST_TOKEN');
        abort_unless(strlen($expected) >= 32, 503);
        abort_unless(hash_equals($expected, (string) $request->header('X-Ingest-Token')), 401);
        $data = $this->payload($request);
        abort_unless(is_string($data['serial_number'] ?? null) && is_array($data['data'] ?? null)
            && array_is_list($data['data']) && count($data['data']) <= 1000, 422);
        HadirRuntime::database();
        abort_unless(row('SELECT id FROM devices WHERE serial_number=? AND active=1', [$data['serial_number']]), 403);
        try {
            $stats = import_easylink($data['serial_number'], $data['data']);
        } catch (InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json(['success' => true] + $stats);
    }

    public function chat(Request $request)
    {
        require_role(['ADMIN', 'SUPER_ADMIN']);
        require_features();
        if (time() - (int) ($_SESSION['chat_last_request'] ?? 0) < 5) {
            return response()->json(['error' => 'Tunggu lima detik sebelum pertanyaan berikutnya.'], 429);
        }
        $_SESSION['chat_last_request'] = time();
        try {
            foreach (['question', 'from', 'to'] as $field) {
                if (! is_string($request->input($field))) {
                    throw new InvalidArgumentException('Formulir tidak valid.');
                }
            }
            $employee = $request->input('employee_id');
            if (! is_string($employee) || ($employee !== 'all' && filter_var($employee, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false)) {
                throw new InvalidArgumentException('Pilih satu karyawan atau Seluruh karyawan.');
            }

            return response()->json(chat_answer($request->input('question'), $request->input('from'), $request->input('to'), $employee === 'all' ? null : (int) $employee));
        } catch (InvalidArgumentException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['error' => 'Asisten belum tersedia. Periksa akun database khusus baca dan konfigurasi fitur.'], 503);
        }
    }

    public function evidence(Request $request)
    {
        $params = [(int) $request->query('id')];
        $scope = '';
        if (! is_admin()) {
            $scope = ' AND o.user_id=?';
            $params[] = (int) auth()->id();
        }
        $photo = row('SELECT e.file_key,e.mime FROM attendance_evidence e JOIN attendance_outside o ON o.id=e.outside_id WHERE e.id=?'.$scope, $params);
        abort_unless($photo && preg_match('/^[a-f0-9]{64}\.jpg$/D', $photo['file_key']), 404);
        $path = evidence_directory().DIRECTORY_SEPARATOR.$photo['file_key'];
        abort_unless(is_file($path) && ! is_link($path), 404);

        return response()->file($path, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, no-store']);
    }

    public function profile(string $name)
    {
        abort_unless(preg_match('/^[a-zA-Z0-9_-]+\.jpe?g$/D', $name), 404);
        $path = storage_path('app/private/profiles/'.$name);
        abort_unless(is_file($path) && ! is_link($path), 404);

        return response()->file($path, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, no-store']);
    }
}
