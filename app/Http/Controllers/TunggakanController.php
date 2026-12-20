<?php

namespace App\Http\Controllers;

use App\Services\TunggakanDetailService;
use Illuminate\Http\Request;
use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use App\Models\Students;

class TunggakanController extends Controller
{
    public function index()
    {
        return view('tunggakan.index');
    }

    // public function detail(Request $request, TunggakanDetailService $service)
    // {
    //     $request->validate([
    //         'file' => ['required', 'file', 'mimes:xlsx,xls,ods', 'max:10240'], // 10 MB
    //     ], [
    //         'file.required' => 'Pilih file terlebih dahulu.',
    //         'file.mimes'    => 'Format file harus .ods, .xlsx, atau .xls.',
    //         'file.max'      => 'Ukuran file maksimal 10 MB.',
    //     ]);

    //     try {
    //         $rows = $service->extract($request->file('file')->getRealPath());
    //     } catch (InvalidArgumentException $e) {
    //         return back()->withErrors(['file' => $e->getMessage()]);
    //     } catch (\Throwable $e) {
    //         report($e);
    //         return back()->withErrors(['file' => 'File tidak bisa dibaca. Pastikan formatnya benar dan tidak rusak.']);
    //     }

    //     if (empty($rows)) {
    //         return back()->withErrors(['file' => 'Tidak ada tunggakan (nominal > 0) yang ditemukan di file ini.']);
    //     }

    //     $spreadsheet = $service->buildSpreadsheet($rows);
    //     dd($spreadsheet);
    //     $filename    = 'detail_tunggakan_' . now()->format('Ymd_His') . '.xlsx';

    //     return response()->streamDownload(function () use ($spreadsheet) {
    //         (new Xlsx($spreadsheet))->save('php://output');
    //         $spreadsheet->disconnectWorksheets();
    //     }, $filename, [
    //         'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    //     ]);
    // }
    

    public function detail(Request $request, TunggakanDetailService $service)
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls,ods', 'max:10240'],
        ]);

        try {
            $data = $service->toArray($request->file('file')->getRealPath());
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            dd($e);
            report($e);
            return response()->json(['message' => 'File tidak bisa dibaca.'], 422);
        }
        dd($data);

        return response()->json([
            'total_rows'    => count($data),
            'total_nominal' => array_sum(array_column($data, 'nominal')),
            'data'          => $data,
        ]);
    }
}
