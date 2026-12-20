<?php

namespace App\Http\Controllers;

use App\Models\paymentPonpes;
use App\Models\Students;
use App\Services\TunggakanDetailService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class TunggakanController extends Controller
{
    public function index(Request $request)
    {
        $studentId = trim((string) $request->query('student_id', ''));
        $type      = trim((string) $request->query('type', ''));

        $query = paymentPonpes::query()->with('student');

        if ($studentId !== '') {
            $query->where('student_id', $studentId);
        }

        if ($type !== '') {
            $query->where('type', $type);
        }

        $totalRows    = (clone $query)->count();
        $totalNominal = (clone $query)->sum('nominal');
        $types        = paymentPonpes::query()
            ->whereNotNull('type')
            ->where('type', '!=', '')
            ->distinct()
            ->orderBy('type')
            ->pluck('type');
        $students     = Students::query()
            ->whereIn('id', paymentPonpes::query()->select('student_id')->whereNotNull('student_id'))
            ->orderBy('name')
            ->get(['id', 'name']);

        $items = $query->orderByDesc('id')->paginate(20)->withQueryString();
        $title = 'Data Tunggakan';

        return view('tunggakan.index', compact(
            'items',
            'types',
            'students',
            'title',
            'studentId',
            'type',
            'totalRows',
            'totalNominal'
        ));
    }

    public function create()
    {
        $title = 'Tambah Data Tunggakan';

        return view('tunggakan.create', compact('title'));
    }

    public function store(Request $request, TunggakanDetailService $service)
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls,ods', 'max:10240'],
        ], [
            'file.required' => 'Pilih file terlebih dahulu.',
            'file.mimes'    => 'Format file harus .ods, .xlsx, atau .xls.',
            'file.max'      => 'Ukuran file maksimal 10 MB.',
        ]);

        try {
            $rows = $service->toArray($request->file('file')->getRealPath(), 1, false);
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['file' => $e->getMessage()]);
        } catch (\Throwable $e) {
            report($e);

            return back()->withInput()->withErrors(['file' => 'File tidak bisa dibaca.']);
        }

        $skipped = $service->lastSkippedCount;

        $data = array_map(fn (array $row) => [
            'student_id' => $row['student_id'],
            'nominal'    => $row['nominal'],
            'keterangan' => $row['keterangan'],
            'type'       => $row['type'],
            'status'     => $row['status'],
            'created_at' => $row['created_at'],
            'updated_at' => $row['updated_at'],
        ], $rows);

        if (count($data) === 0) {
            $message = 'Tidak ada data tunggakan yang bisa disimpan.';
            if ($skipped > 0) {
                $message .= " {$skipped} baris dilewati karena nama siswa tidak ditemukan.";
            }

            return back()->withInput()->withErrors(['file' => $message]);
        }

        $fresh = $request->boolean('fresh');

        DB::transaction(function () use ($fresh, $data) {
            if ($fresh) {
                paymentPonpes::query()->delete();
            }

            foreach (array_chunk($data, 500) as $chunk) {
                paymentPonpes::insert($chunk);
            }
        });

        $message = 'Berhasil menambahkan ' . number_format(count($data), 0, ',', '.') . ' data tunggakan.';
        if ($skipped > 0) {
            $message .= ' ' . $skipped . ' baris dilewati karena nama siswa tidak ditemukan.';
        }

        return redirect()->route('dashboard.tunggakan.index')->with('success', $message);
    }

    public function detail(Request $request, TunggakanDetailService $service)
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls,ods', 'max:10240'],
        ]);

        try {
            $data = $service->toArray($request->file('file')->getRealPath(), 1, true);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['message' => 'File tidak bisa dibaca.'], 422);
        }

        return response()->json([
            'total_rows'    => count($data),
            'total_nominal' => array_sum(array_column($data, 'nominal')),
            'data'          => $data,
        ]);
    }
}
