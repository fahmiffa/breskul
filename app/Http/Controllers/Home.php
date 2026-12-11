<?php

namespace App\Http\Controllers;

use App\Models\Bill;
use App\Models\Head;
use App\Models\Present;
use App\Models\Students;
use App\Models\User;
use App\Services\BillingCodeService;
use App\Services\AppRole;
use App\Services\Midtrans\Transaction;
use Auth;
use DB;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use App\Jobs\ProcessFcm;
use App\Models\Classes;
use App\Models\Mapel;
use App\Models\Teach;
use App\Models\Extracurricular;
use App\Models\Prodi;
use App\Models\Employee;
use App\Models\AttendanceConfig;
use Carbon\Carbon;

class Home extends Controller
{

    public function midtransPay(Request $request)
    {

        $validator = Validator::make($request->all(), [
            'id' => 'required',
        ], [
            'required' => ':attribute wajib diisi.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'errors' => $validator->errors(),
            ], 400);
        }

        try {

            $kode       = 'trxb-' . date("YmdHis");
            $order      = Bill::with(['payment', 'adjustments'])->where('id', $request->id)->first();
            $order->mid = $kode;
            $order->save();

            $total = (int) round($order->total_nominal);
            $name  = $order->head->murid->name;
            $email = $order->head->murid->users->email ? $order->head->murid->users->email : "qlabcode@mail.com";
            $hp    = $order->head->murid->users->nomor ? $order->head->murid->users->nomor : "085640431181";
            $mid   = $order->mid;
            $des   = "Tagihan " . $order->payment->name;

            $params = [
                'transaction_details' => [
                    'order_id'     => $mid,
                    'gross_amount' => $total,
                ],
                'customer_details'    => [
                    'first_name' => $name,
                    'last_name'  => $name,
                    'email'      => $email,
                    'phone'      => $hp,
                ],
            ];

            $response = Http::post(env('NODE_GATEWAY_URL') . '/pay/create', $params);
            if ($response->failed()) {
                return response()->json(['error' => 'Failed to create transaction'], 500);
            }

            return $response->json();
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Gagal membuat transaksi: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function midtransHook(Request $request)
    {
        Log::info('Midtrans Webhook Received:', $request->all());
        $data = $request->all();
        return Transaction::hook($data);
    }

    public function absensi(Request $request)
    {
        if ($request->has('export') && $request->export == 'excel') {
            return $this->exportAbsensiExcel($request);
        }

        $start = $request->get('start_date', date('Y-m-d'));
        $end   = $request->get('end_date', date('Y-m-d'));
        $type  = $request->get('type');

        $role = auth()->user()->role;
        $app = auth()->user()->role == 1 ? auth()->user()->app->id : auth()->user()->employeeData->app_id;

        $jabatans = \App\Models\Jabatan::when($app, function ($query) use ($app) {
            $query->where(function ($q) use ($app) {
                $q->where('app_id', $app)->orWhereNull('app_id');
            });
        })->orderBy('name', 'asc')->get();

        $presents = Present::query()
            ->whereDate('waktu', '>=', $start)
            ->whereDate('waktu', '<=', $end)
            ->where('app',$app)
            ->when($type === 'murid', function ($query) {
                $query->whereNotNull('student_id');
            })
            ->when($type === 'karyawan', function ($query) {
                $query->whereNotNull('employee_id');
            })
            ->with(['murid', 'employee.jabatan'])
            ->orderBy('waktu', 'desc')
            ->get();

        // Kelompokkan data absensi per tanggal dan per orang agar 1 baris per nama
        $grouped = $presents->groupBy(function ($item) {
            $date = Carbon::parse($item->waktu)->format('Y-m-d');
            $userKey = $item->student_id ? 's_' . $item->student_id : ($item->employee_id ? 'e_' . $item->employee_id : 'n_' . ($item->name ?: 'unknown'));
            return $date . '_' . $userKey;
        });

        $items = $grouped->map(function ($records) {
            $first = $records->first();
            $dateCarbon = Carbon::parse($first->waktu)->locale('id');

            // Record masuk: status 'masuk', ambil yang paling awal
            $masukRecord = $records->filter(function ($r) {
                return strtolower(trim($r->status ?? '')) === 'masuk';
            })->sortBy(function ($r) {
                return Carbon::parse($r->waktu)->timestamp;
            })->first();

            // Record pulang: status 'pulang', ambil yang paling akhir
            $pulangRecord = $records->filter(function ($r) {
                return strtolower(trim($r->status ?? '')) === 'pulang';
            })->sortByDesc(function ($r) {
                return Carbon::parse($r->waktu)->timestamp;
            })->first();

            // Fallback jika tidak ada status masuk maupun pulang eksplisit
            if (!$masukRecord && !$pulangRecord && $first) {
                $masukRecord = $first;
            }

            $name = $first->name ?: ($first->murid?->name ?? $first->employee?->name ?? '-');
            $tipe = $first->employee_id ? 'Karyawan' : 'Murid';

            $masukData = null;
            if ($masukRecord) {
                $masukCarbon = Carbon::parse($masukRecord->waktu)->locale('id');
                $masukData = [
                    'id'        => $masukRecord->id,
                    'time'      => $masukCarbon->format('H:i:s'),
                    'full_time' => $masukCarbon->translatedFormat('l, d F Y H:i:s'),
                    'img'       => $masukRecord->img,
                    'late_time' => $masukRecord->late_time,
                ];
            }

            $pulangData = null;
            if ($pulangRecord) {
                $pulangCarbon = Carbon::parse($pulangRecord->waktu)->locale('id');
                $pulangData = [
                    'id'          => $pulangRecord->id,
                    'time'        => $pulangCarbon->format('H:i:s'),
                    'full_time'   => $pulangCarbon->translatedFormat('l, d F Y H:i:s'),
                    'img'         => $pulangRecord->img,
                    'early_leave' => $pulangRecord->early_leave,
                ];
            }

            $searchTime = trim(($masukData ? $masukData['time'] . ' ' . $masukData['full_time'] : '') . ' ' . ($pulangData ? $pulangData['time'] . ' ' . $pulangData['full_time'] : '') . ' ' . $dateCarbon->translatedFormat('d F Y'));
            $searchStatus = trim(($masukData ? 'masuk ' : '') . ($pulangData ? 'pulang' : '') . (!empty($pulangData['early_leave']) ? ' pulang lebih awal' : ''));

            return [
                'id'          => $first->id,
                'name'        => $name,
                'tipe'        => $tipe,
                'jabatan'     => $first->employee?->jabatan?->name,
                'student_id'  => $first->student_id,
                'employee_id' => $first->employee_id,
                'date'        => $dateCarbon->translatedFormat('d M Y'),
                'date_full'   => $dateCarbon->translatedFormat('l, d F Y'),
                'date_raw'    => $dateCarbon->format('Y-m-d'),
                'masuk'       => $masukData,
                'pulang'      => $pulangData,
                'time'        => $searchTime,
                'status'      => $searchStatus,
            ];
        })->values();

        return view('home.present.index', compact('items', 'start', 'end', 'type', 'jabatans'));
    }

    public function absensiKaryawanDetail(Request $request, $id)
    {
        $employee = Employee::with(['jabatan', 'user', 'attendanceConfig', 'app'])->findOrFail($id);

        if (auth()->check() && auth()->user()->role == 1 && auth()->user()->app) {
            if ($employee->app_id && $employee->app_id != auth()->user()->app->id) {
                abort(403, 'Akses tidak diizinkan.');
            }
        }

        $month = $request->get('month', date('Y-m'));
        try {
            $carbonMonth = Carbon::createFromFormat('Y-m', $month);
        } catch (\Exception $e) {
            $carbonMonth = Carbon::now();
            $month = $carbonMonth->format('Y-m');
        }

        $startOfMonth = $carbonMonth->copy()->startOfMonth()->startOfDay();
        $endOfMonth   = $carbonMonth->copy()->endOfMonth()->endOfDay();
        $daysInMonth  = $carbonMonth->daysInMonth;

        // Jadwal absensi karyawan (AttendanceConfig)
        $config = AttendanceConfig::where('employee_id', $employee->id)->first();
        if (!$config && $employee->app_id) {
            $config = AttendanceConfig::whereNull('employee_id')->where('app', $employee->app_id)->first();
        }

        // Ambil data absensi karyawan di bulan terpilih
        $app = AppRole::isApp();
        $jabatans = \App\Models\Jabatan::when($app, function ($query) use ($app) {
            $query->where(function ($q) use ($app) {
                $q->where('app_id', $app)->orWhereNull('app_id');
            });
        })->orderBy('name', 'asc')->get();

        $presents = Present::query()
            ->where('employee_id', $employee->id)
            ->whereBetween('waktu', [$startOfMonth, $endOfMonth])
            ->orderBy('waktu', 'asc')
            ->get();

        $presentsByDate = $presents->groupBy(function ($item) {
            return Carbon::parse($item->waktu)->format('Y-m-d');
        });

        // Persiapan data grafik dan statistik
        $chartLabels = [];
        $chartMasukHours = [];
        $chartPulangHours = [];
        $chartMasukTimes = [];
        $chartPulangTimes = [];

        $totalHadir = 0;
        $totalTepatWaktu = 0;
        $totalTerlambat = 0;

        $dailyHistory = [];

        for ($day = 1; $day <= $daysInMonth; $day++) {
            $date = Carbon::create($carbonMonth->year, $carbonMonth->month, $day);
            $dateStr = $date->format('Y-m-d');
            $chartLabels[] = $day;

            $records = $presentsByDate->get($dateStr, collect());

            $masukRecord = $records->filter(function ($r) {
                return strtolower(trim($r->status ?? '')) === 'masuk';
            })->sortBy(function ($r) {
                return Carbon::parse($r->waktu)->timestamp;
            })->first();

            $pulangRecord = $records->filter(function ($r) {
                return strtolower(trim($r->status ?? '')) === 'pulang';
            })->sortByDesc(function ($r) {
                return Carbon::parse($r->waktu)->timestamp;
            })->first();

            if (!$masukRecord && !$pulangRecord && $records->isNotEmpty()) {
                $masukRecord = $records->first();
            }

            $masukTime = null;
            $masukHourDecimal = null;
            $masukLate = null;
            $isLate = false;

            if ($masukRecord) {
                $cMasuk = Carbon::parse($masukRecord->waktu)->locale('id');
                $masukTime = $cMasuk->format('H:i:s');
                $masukHourDecimal = round($cMasuk->hour + ($cMasuk->minute / 60) + ($cMasuk->second / 3600), 2);
                $masukLate = $masukRecord->late_time;
                $isLate = !empty($masukLate);
            }

            $pulangTime = null;
            $pulangHourDecimal = null;
            if ($pulangRecord) {
                $cPulang = Carbon::parse($pulangRecord->waktu)->locale('id');
                $pulangTime = $cPulang->format('H:i:s');
                $pulangHourDecimal = round($cPulang->hour + ($cPulang->minute / 60) + ($cPulang->second / 3600), 2);
            }

            $chartMasukHours[] = $masukHourDecimal;
            $chartPulangHours[] = $pulangHourDecimal;
            $chartMasukTimes[] = $masukTime;
            $chartPulangTimes[] = $pulangTime;

            if ($masukRecord || $pulangRecord) {
                $totalHadir++;
                if ($isLate) {
                    $totalTerlambat++;
                } else {
                    $totalTepatWaktu++;
                }

                $dailyHistory[] = [
                    'id'          => $masukRecord?->id ?? $pulangRecord?->id,
                    'date_raw'    => $dateStr,
                    'day_name'    => $date->locale('id')->translatedFormat('l'),
                    'date'        => $date->locale('id')->translatedFormat('d M Y'),
                    'date_full'   => $date->locale('id')->translatedFormat('l, d F Y'),
                    'masuk'       => $masukRecord ? [
                        'id'        => $masukRecord->id,
                        'time'      => $masukTime,
                        'full_time' => Carbon::parse($masukRecord->waktu)->locale('id')->translatedFormat('l, d F Y H:i:s'),
                        'img'       => $masukRecord->img,
                        'late_time' => $masukLate,
                        'is_late'   => $isLate,
                    ] : null,
                    'pulang'      => $pulangRecord ? [
                        'id'        => $pulangRecord->id,
                        'time'      => $pulangTime,
                        'full_time' => Carbon::parse($pulangRecord->waktu)->locale('id')->translatedFormat('l, d F Y H:i:s'),
                        'img'       => $pulangRecord->img,
                    ] : null,
                    'is_late'     => $isLate,
                ];
            }
        }

        // Urutkan riwayat absensi dari tanggal terbaru ke terlama
        $dailyHistory = array_reverse($dailyHistory);

        $persentaseTepatWaktu = $totalHadir > 0 ? round(($totalTepatWaktu / $totalHadir) * 100) : 0;

        // Deadline masuk untuk baseline chart (jika ada config)
        $targetInHour = null;
        if ($config && $config->clock_in_end) {
            $parts = explode(':', $config->clock_in_end);
            $h = isset($parts[0]) ? (int)$parts[0] : 0;
            $m = isset($parts[1]) ? (int)$parts[1] : 0;
            $targetInHour = round($h + ($m / 60), 2);
        }

        return view('home.present.karyawan', compact(
            'employee',
            'month',
            'carbonMonth',
            'config',
            'totalHadir',
            'totalTepatWaktu',
            'totalTerlambat',
            'persentaseTepatWaktu',
            'chartLabels',
            'chartMasukHours',
            'chartPulangHours',
            'chartMasukTimes',
            'chartPulangTimes',
            'targetInHour',
            'dailyHistory'
        ));
    }

    public function exportAbsensiExcel(Request $request)
    {
        $type = $request->get('type', 'karyawan');
        $month = $request->get('month');
        $jabatanId = $request->get('jabatan_id');

        if (!$month && $request->has('start_date')) {
            $month = \Carbon\Carbon::parse($request->get('start_date'))->format('Y-m');
        }

        if(auth()->user()->role == 1)
        {
            $appId = auth()->user()->app->id;
        }
        else
        {
            $appId = auth()->user()->employeeData->app_id ?? null;
        }


        $export = new \App\Exports\AbsensiExport($type, $month, $appId, $jabatanId);
        return $export->export();
    }

    public function exportAbsensi($items)
    {
        $headers = [
            "Content-type"        => "text/csv",
            "Content-Disposition" => "attachment; filename=data_absensi.csv",
            "Pragma"              => "no-cache",
            "Cache-Control"       => "must-revalidate, post-check=0, pre-check=0",
            "Expires"             => "0"
        ];

        $columns = ['No', 'Nama', 'Tipe', 'Jabatan (Karyawan)', 'Waktu', 'Status'];

        $callback = function () use ($items, $columns) {
            $file = fopen('php://output', 'w');
            fputcsv($file, $columns);

            foreach ($items as $index => $item) {
                $jabatan = '-';
                if ($item->employee_id && $item->employee && $item->employee->jabatan) {
                    $jabatan = $item->employee->jabatan->name;
                }

                fputcsv($file, [
                    $index + 1,
                    $item->name,
                    $item->tipe,
                    $jabatan,
                    $item->time,
                    $item->status ?? 'Masuk'
                ]);
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    public function akun()
    {
        $appId = auth()->user()->app->id ?? null;
        $isAppUser = auth()->user()->role == 1 && $appId;

        $isApp = AppRole::isApp();

        $items = User::latest()
            ->whereIN('role', [2, 3, 4, 5, 6]) // Role 2 is Siswa, Role 3 is Guru, Role 4 is Karyawan, Role 5 is Keuangan, Role 6 is Akademik
            ->when($isAppUser, function ($query) use ($appId) {
                $query->where(function ($q) use ($appId) {
                    $q->whereHas('teacherData', function ($q) use ($appId) {
                        $q->where('app', $appId);
                    })->orWhereHas('studentData', function ($q) use ($appId) {
                        $q->where('app', $appId);
                    })->orWhereHas('employeeData', function ($q) use ($appId) {
                        $q->where('app_id', $appId);
                    })->orWhereHas('app', function ($q) use ($appId) {
                        $q->where('id', $appId);
                    });
                });
            })
            ->with(['teacherData', 'studentData.reg.kelas', 'studentData.reg.prodi', 'employeeData.jabatan', 'jabatan'])
            ->get();

        $classes = [];
        if (config('app.school_mode')) {
            $classes = Classes::when($isApp, function ($q) use ($isApp) {
                $q->where('app', $isApp);
            })->get();
        } else {
            $classes = Prodi::when($isApp, function ($q) use ($isApp) {
                $q->where('app', $isApp);
            })->get();
        }

        $jabatans = \App\Models\Jabatan::when($isApp, function ($q) use ($isApp) {
            $q->where('app_id', $isApp);
        })->orderBy('name', 'asc')->get();

        return view('master.akun.index', compact('items', 'classes', 'jabatans'));
    }

    public function exportAkun(Request $request)
    {
        $appId = auth()->user()->app->id ?? null;
        $isAppUser = auth()->user()->role == 1 && $appId;
        $filterKelas = $request->get('kelas');

        $items = User::latest()
            ->where('role', 2) // Role 2 is Siswa
            ->when($isAppUser, function ($query) use ($appId) {
                $query->whereHas('studentData', function ($q) use ($appId) {
                    $q->where('app', $appId);
                });
            })
            ->when($filterKelas, function ($query) use ($filterKelas) {
                $query->whereHas('studentData.reg', function ($q) use ($filterKelas) {
                    if (config('app.school_mode')) {
                        $q->where('class_id', $filterKelas);
                    } else {
                        $q->where('prodi_id', $filterKelas);
                    }
                });
            })
            ->with(['studentData.reg.kelas', 'studentData.reg.prodi'])
            ->get();

        $headers = [
            "Content-type"        => "text/csv",
            "Content-Disposition" => "attachment; filename=data_akun_siswa.csv",
            "Pragma"              => "no-cache",
            "Cache-Control"       => "must-revalidate, post-check=0, pre-check=0",
            "Expires"             => "0"
        ];

        $columns = ['No', 'Nama', 'Username', 'Kelas/Prodi', 'Password Default'];

        $callback = function () use ($items, $columns) {
            $file = fopen('php://output', 'w');
            fputcsv($file, $columns);

            foreach ($items as $index => $item) {
                $kelas = '-';
                if ($item->studentData && $item->studentData->reg) {
                    $kelas = config('app.school_mode')
                        ? ($item->studentData->reg->kelas->name ?? '-')
                        : ($item->studentData->reg->prodi->name ?? '-');
                }

                fputcsv($file, [
                    $index + 1,
                    $item->name,
                    $item->username,
                    $kelas,
                    'breskul'
                ]);
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    public function index(Request $request)
    {
        $isApp = AppRole::isApp();

        $year = $request->get('year', date('Y'));

        // Data Grafik Pembayaran
        $bills = Bill::where('status', 1)
            ->whereYear('updated_at', $year)
            ->when(auth()->user()->role != 0, function ($query) use ($isApp) {
                $query->whereHas('head.murid', function ($q) use ($isApp) {
                    $q->where('app', $isApp);
                });
            })
            ->with(['payment', 'adjustments'])
            ->get()
            ->groupBy(function ($item) {
                return $item->updated_at->format('n');
            });

        $paymentData = [];
        for ($i = 1; $i <= 12; $i++) {
            $paymentData[] = $bills->has($i) ? $bills[$i]->sum(function ($b) {
                return $b->total_nominal;
            }) : 0;
        }

        // Data Grafik Tagihan (Belum Lunas)
        $unpaidBills = Bill::where('status', 0)
            ->whereYear('created_at', $year)
            ->when(auth()->user()->role != 0, function ($query) use ($isApp) {
                $query->whereHas('head.murid', function ($q) use ($isApp) {
                    $q->where('app', $isApp);
                });
            })
            ->with(['payment', 'adjustments'])
            ->get()
            ->groupBy(function ($item) {
                return $item->created_at->format('n');
            });

        $unpaidPaymentData = [];
        for ($i = 1; $i <= 12; $i++) {
            $unpaidPaymentData[] = $unpaidBills->has($i) ? $unpaidBills[$i]->sum(function ($b) {
                return $b->total_nominal;
            }) : 0;
        }

    

        // Data Grafik Absensi (Bulan Ini)
        $presents = Present::whereYear('created_at', date('Y'))
            ->whereMonth('created_at', date('m'))
            ->when(auth()->user()->role != 0, function ($query) use ($isApp) {
                $query->where('app', $isApp);
            })
            ->get()
            ->groupBy(function ($item) {
                return $item->created_at->format('j');
            });

        $daysInMonth = date('t');
        $attendanceData = [];
        $attendanceLabels = [];
        for ($i = 1; $i <= $daysInMonth; $i++) {
            $attendanceLabels[] = $i;
            $attendanceData[] = $presents->has($i) ? $presents[$i]->count() : 0;
        }

        // dd($isApp,$attendanceData,$attendanceLabels);

        // Summary Counts
        $user = auth()->user();
        $appId = $isApp;
        
        $isAppUser = $user->role == 1 && $appId; // Keep existing behavior for Admin
        $isTeacherUser = $user->role == 3 && $appId;

        $totalMurid = Students::when($appId, function ($q) use ($appId) {
            $q->where('app', $appId);
        })->count();
        $totalGuru = Teach::when($appId, function ($q) use ($appId) {
            $q->where('app', $appId);
        })->count();
        $totalKelas = Classes::when($appId, function ($q) use ($appId) {
            $q->where('app', $appId);
        })->count();
        $totalMapel = Mapel::when($appId, function ($q) use ($appId) {
            $q->where('app', $appId);
        })->count();
        $totalEkskul = Extracurricular::when($appId, function ($q) use ($appId) {
            $q->where('app', $appId);
        })->count();

        $totalProdi = \App\Models\Prodi::when($appId, function ($q) use ($appId) {
            $q->where('app', $appId);
        })->count();

        $examSummary = [];
        $totalPaymentPaid = 0;
        $totalPaymentUnpaid = 0;

        if ($user->role == 3) {
            $teach = $user->teacherData;
            if ($teach) {
                // Ringkasan Ujian
                $examSummary = \App\Models\UjianStudent::whereHas('ujian', function ($q) use ($teach) {
                    $q->where('teach_id', $teach->id);
                })
                    ->join('heads', 'ujian_students.student_id', '=', 'heads.student_id')
                    ->join('classes', 'heads.class_id', '=', 'classes.id')
                    ->select(
                        'classes.name as class_name',
                        DB::raw('COUNT(CASE WHEN ujian_students.status = 2 THEN 1 END) as sudah'),
                        DB::raw('COUNT(CASE WHEN ujian_students.status != 2 THEN 1 END) as belum')
                    )
                    ->where('heads.status', 1)
                    ->groupBy('classes.name')
                    ->get();

                // Ringkasan Pembayaran Ujian
                $totalPaymentPaid = \App\Models\UjianStudent::where('payment_status', 1)
                    ->whereHas('ujian', function ($q) use ($teach) {
                        $q->where('teach_id', $teach->id);
                    })
                    ->with('ujian')
                    ->get()
                    ->sum(fn($u) => $u->ujian->harga ?? 0);

                $totalPaymentUnpaid = \App\Models\UjianStudent::where('payment_status', 0)
                    ->whereHas('ujian', function ($q) use ($teach) {
                        $q->where('teach_id', $teach->id);
                    })
                    ->with('ujian')
                    ->get()
                    ->sum(fn($u) => ($u->ujian->harga ?? 0) + ($u->unique_code ?? 0));
            }
        }

        return view('home.index', compact(
            'paymentData',
            'unpaidPaymentData',
            'attendanceData',
            'attendanceLabels',
            'year',
            'totalMurid',
            'totalGuru',
            'totalKelas',
            'totalMapel',
            'totalEkskul',
            'totalProdi',
            'examSummary',
            'totalPaymentPaid',
            'totalPaymentUnpaid'
        ));
    }

    public function pembayaran(Request $request)
    {
        $title = "Pembayaran";
        $appId = auth()->user()->app->id ?? null;
        $isAppUser = auth()->user()->role == 1 && $appId;

        if ($request->ajax() || $request->wantsJson()) {
            $query = Students::query()
                ->when($isAppUser, function ($query) use ($appId) {
                    $query->where('app', $appId);
                })
                ->has('reg');

            // Search Filter
            if ($request->filled('search')) {
                $search = trim($request->search);
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                      ->orWhere('nis', 'like', "%{$search}%");
                });
            }

            // Filter Kelas / Prodi
            if ($request->filled('kelas')) {
                $kelas = $request->kelas;
                $query->whereHas('reg', function ($q) use ($kelas) {
                    if (config('app.school_mode')) {
                        $q->whereHas('kelas', function ($k) use ($kelas) {
                            $k->where('name', $kelas)->orWhere('id', $kelas);
                        });
                    } else {
                        $q->whereHas('prodi', function ($p) use ($kelas) {
                            $p->where('name', $kelas)->orWhere('id', $kelas);
                        });
                    }
                });
            }

            // Filter Periode Bulan & Tahun, Jenis Pembayaran, serta Status Tagihan
            $monthRaw = $request->input('month');
            $yearRaw = $request->input('year');
            $billFilter = $request->input('bill_filter', '');
            $paymentFilter = is_numeric($request->input('payment_id')) ? (int) $request->input('payment_id') : null;

            $monthFilter = null;
            $yearFilter = is_numeric($yearRaw) ? (int) $yearRaw : null;

            if (is_string($monthRaw) && preg_match('/^(\d{4})-(\d{1,2})$/', $monthRaw, $matches)) {
                $yearFilter = (int) $matches[1];
                $monthFilter = (int) $matches[2];
            } elseif (is_numeric($monthRaw) && (int) $monthRaw >= 1 && (int) $monthRaw <= 12) {
                $monthFilter = (int) $monthRaw;
            }

            $applyBillScope = function ($billQuery) use ($yearFilter, $monthFilter, $paymentFilter) {
                if ($yearFilter) {
                    $billQuery->whereYear('created_at', $yearFilter);
                }
                if ($monthFilter) {
                    $billQuery->whereMonth('created_at', $monthFilter);
                }
                if ($paymentFilter) {
                    $billQuery->where('payment_id', $paymentFilter);
                }
            };

            if ($paymentFilter || in_array($billFilter, ['has_bill', 'unpaid', 'paid'], true)) {
                $query->whereHas('reg.bill', function ($billQuery) use ($applyBillScope, $billFilter) {
                    $applyBillScope($billQuery);
                    if ($billFilter === 'unpaid') {
                        $billQuery->where('status', 0);
                    } elseif ($billFilter === 'paid') {
                        $billQuery->where('status', 1);
                    }
                });
            }

            // Sorting (default: prioritaskan siswa yang memiliki tagihan pada filter terpilih)
            $sortBy = $request->get('sort_by', 'id');
            $sortDir = strtolower($request->get('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';
            if (in_array($sortBy, ['nis', 'name'])) {
                $query->orderBy($sortBy, $sortDir);
            } else {
                $query->orderByDesc(
                    Bill::selectRaw('COUNT(*)')
                        ->join('heads', 'heads.id', '=', 'bills.head_id')
                        ->whereColumn('heads.student_id', 'students.id')
                        ->where('heads.status', 1)
                        ->when($yearFilter, fn ($q) => $q->whereYear('bills.created_at', $yearFilter))
                        ->when($monthFilter, fn ($q) => $q->whereMonth('bills.created_at', $monthFilter))
                        ->when($paymentFilter, fn ($q) => $q->where('bills.payment_id', $paymentFilter))
                )->orderBy('students.id', $sortDir);
            }

            // Eager Load reg and bills filtered by period & payment
            $query->with([
                'reg.kelas',
                'reg.prodi',
                'reg.bill' => function ($billQuery) use ($applyBillScope) {
                    $applyBillScope($billQuery);
                    $billQuery->with(['payment', 'adjustments'])->latest();
                }
            ]);

            $perPage = (int) $request->get('per_page', 10);
            if ($perPage <= 0) $perPage = 10;
            $paginated = $query->paginate($perPage);

            $items = $paginated->getCollection()->map(function ($q) {
                $bills = collect($q->reg->bill ?? [])->map(function ($bill) {
                    $baseNominal = (float) ($bill->payment->nominal ?? 0);
                    $adjustmentTotal = (float) $bill->adjustments->sum('nominal');
                    $totalNominal = max(0, $baseNominal + $adjustmentTotal);

                    return [
                        'bill'                     => $bill->id ?? null,
                        'status'                   => $bill->state ?? ($bill->status == 1 ? 'Lunas' : 'Tagihan'),
                        'via'                      => $bill->via ?? null,
                        'name'                     => $bill->payment->name ?? null,
                        'date'                     => $bill->created_at?->translatedFormat('M Y'),
                        'nominal'                  => isset($bill->payment->nominal) ? number_format($totalNominal, 0, ',', '.') : null,
                        'base_nominal'             => isset($bill->payment->nominal) ? number_format($baseNominal, 0, ',', '.') : null,
                        'adjustment_total'         => $adjustmentTotal,
                        'adjustment_total_display' => ($adjustmentTotal > 0 ? '+' : ($adjustmentTotal < 0 ? '-' : '')) . 'Rp ' . number_format(abs($adjustmentTotal), 0, ',', '.'),
                        'adjustment_count'         => $bill->adjustments->count(),
                    ];
                });

                return [
                    'id'    => $q->id,
                    'head'  => $q->reg->id ?? null,
                    'nis'   => $q->nis,
                    'name'  => $q->name,
                    'kelas' => config('app.school_mode')
                        ? ($q->reg->kelas->name ?? null)
                        : ($q->reg->prodi->name ?? null),
                    'bill'  => $bills,
                ];
            });

            return response()->json([
                'data'         => $items,
                'current_page' => $paginated->currentPage(),
                'last_page'    => $paginated->lastPage(),
                'per_page'     => $paginated->perPage(),
                'total'        => $paginated->total(),
                'from'         => $paginated->firstItem() ?? 0,
                'to'           => $paginated->lastItem() ?? 0,
            ]);
        }

        if (config('app.school_mode')) {
            $classes = Classes::when($isAppUser, function ($q) use ($appId) {
                $q->where('app', $appId);
            })->get();
        } else {
            $classes = \App\Models\Prodi::when($isAppUser, function ($q) use ($appId) {
                $q->where('app', $appId);
            })->get();
        }

        $currentYear = (int) date('Y');
        $yearExpr = DB::getDriverName() === 'sqlite'
            ? "CAST(strftime('%Y', created_at) AS INTEGER)"
            : 'YEAR(created_at)';
        $billYears = Bill::whereNotNull('created_at')
            ->selectRaw("DISTINCT {$yearExpr} as year")
            ->pluck('year')
            ->filter()
            ->map(fn ($y) => (int) $y);
        $years = $billYears->merge(range($currentYear - 2, $currentYear + 1))
            ->unique()
            ->sortDesc()
            ->values();

        $months = [
            '01' => 'Januari',
            '02' => 'Februari',
            '03' => 'Maret',
            '04' => 'April',
            '05' => 'Mei',
            '06' => 'Juni',
            '07' => 'Juli',
            '08' => 'Agustus',
            '09' => 'September',
            '10' => 'Oktober',
            '11' => 'November',
            '12' => 'Desember',
        ];

        $payments = \App\Models\Payment::when($isAppUser, function ($q) use ($appId) {
            $q->where('app', $appId);
        })->latest()->get();

        $defaultMonth = '';
        $defaultYear = (string) $currentYear;

        return view('home.pay.index', compact('title', 'classes', 'payments', 'months', 'years', 'defaultMonth', 'defaultYear'));
    }

    public function assignPay(Request $request)
    {
        $rules = [
            'student_ids'   => 'required|array|min:1',
            'student_ids.*' => 'required|integer|exists:heads,id',
            'class_id'      => 'required|integer|exists:payments,id',
            'tanggal'       => 'nullable|date',
            'use_adjustment'=> 'nullable|boolean',
        ];

        if ($request->boolean('use_adjustment')) {
            $rules['adjustments'] = 'required|array|min:1';
            $rules['adjustments.*.note'] = 'required|string|max:255';
            $rules['adjustments.*.nominal'] = 'required|numeric|not_in:0';
        }

        $validator = Validator::make($request->all(), $rules, [
            'student_ids.required'            => 'Pilih minimal 1 siswa terlebih dahulu.',
            'class_id.required'               => 'Pilih jenis pembayaran terlebih dahulu.',
            'tanggal.date'                    => 'Format tanggal tidak valid.',
            'adjustments.required'            => 'Tambahkan minimal 1 biaya penyesuaian.',
            'adjustments.*.note.required'     => 'Catatan penyesuaian wajib diisi.',
            'adjustments.*.note.max'          => 'Catatan penyesuaian maksimal 255 karakter.',
            'adjustments.*.nominal.required'  => 'Nominal penyesuaian wajib diisi.',
            'adjustments.*.nominal.numeric'   => 'Nominal penyesuaian harus berupa angka.',
            'adjustments.*.nominal.not_in'    => 'Nominal penyesuaian tidak boleh 0.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => $validator->errors()->first(),
                'errors'  => $validator->errors(),
            ], 422);
        }

        DB::beginTransaction();

        try {
            $numb = 0;
            $customCreatedAt = $request->filled('tanggal')
                ? \Carbon\Carbon::parse($request->tanggal)->setTimeFrom(now())
                : null;
            $targetPeriod = $customCreatedAt ?? now();
            $useAdjustment = $request->boolean('use_adjustment');
            $adjustmentsInput = $useAdjustment ? ($request->input('adjustments', []) ?? []) : [];

            foreach ($request->student_ids as $studentId) {

                $head = Bill::where('head_id', $studentId)
                    ->where('payment_id', $request->class_id)
                    ->whereYear('created_at', $targetPeriod->year)
                    ->whereMonth('created_at', $targetPeriod->month)
                    ->first();

                if (! $head) {
                    $bill = new Bill;
                    $bill->payment_id = $request->class_id;
                    $bill->head_id    = $studentId;
                    if ($customCreatedAt) {
                        $bill->created_at = $customCreatedAt;
                    }
                    $bill->save();

                    foreach ($adjustmentsInput as $adj) {
                        $bill->adjustments()->create([
                            'note'    => trim($adj['note']),
                            'nominal' => (float) $adj['nominal'],
                        ]);
                    }

                    $numb++;

                    if ($bill->head?->murid?->users) {
                        $message = [
                            'topic' => 'user_' . $bill->head->murid->users->id,
                            'title' => 'Pembayaran',
                            'body'  => 'Anda mempunyai pembayaran ' . ($bill->payment->name ?? 'Tagihan'),
                        ];
                        ProcessFcm::dispatch($message);
                    }
                }
            }

            DB::commit();

            if ($numb > 0) {
                $studentTerm = config('app.school_mode') ? 'murid' : 'mahasiswa';
                return response()->json([
                    'message' => "Pembayaran berhasil ditambahkan untuk {$numb} $studentTerm"
                ]);
            }

            return response()->json([
                'message' => 'Tagihan pembayaran pada periode tersebut sudah ada untuk siswa terpilih'
            ], 400);
        } catch (\Throwable $e) {
            DB::rollBack();

            Log::error('assignPay error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'message' => 'Terjadi kesalahan'
            ], 500);
        }
    }

    public function manualVerify(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|exists:bills,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validasi gagal',
                'errors' => $validator->errors()
            ], 400);
        }

        try {
            DB::beginTransaction();

            $bill = Bill::with(['payment', 'adjustments', 'head.murid.users'])->find($request->id);

            if ($bill->status == 1) {
                return response()->json([
                    'message' => 'Tagihan sudah diverifikasi sebelumnya'
                ], 400);
            }

            $bill->status = 1;
            $bill->save();

            // Tambahkan ke Kas
            $student = $bill->head->murid ?? null;
            $studentName = $student ? $student->name : '-';
            
            \App\Models\Kas::create([
                'tipe'       => 'pemasukan',
                'nominal'    => $bill->total_nominal,
                'keterangan' => 'Verifikasi pembayaran tagihan: ' . ($bill->payment->name ?? 'Tagihan') . ' (Siswa: ' . $studentName . ')',
                'kategori'   => 'Pembayaran Manual',
                'tanggal'    => now()->toDateString(),
                'app'        => $student->app ?? (auth()->user()->app->id ?? null),
                'user_id'    => auth()->id(),
                'referensi'  => 'Bill ID: ' . $bill->id,
            ]);

            // Send FCM Notification
            if ($bill->head && $bill->head->murid && $bill->head->murid->users) {
                $message = [
                    'topic' => 'user_' . $bill->head->murid->users->id,
                    'title' => 'Pembayaran Berhasil',
                    'body'  => 'Tagihan ' . ($bill->payment->name ?? 'Pembayaran') . ' telah dikonfirmasi oleh Admin.',
                ];
                ProcessFcm::dispatch($message);
            }

            DB::commit();

            return response()->json([
                'message' => 'Pembayaran berhasil diverifikasi.'
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('manualVerify error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'message' => 'Terjadi kesalahan saat verifikasi'
            ], 500);
        }
    }


    public function setting()
    {
        return view('setting');
    }

    public function pass(Request $request)
    {

        $request->validate([
            'current_password'      => 'required',
            'new_password'          => 'required|min:8|same:password_confirmation',
            'password_confirmation' => 'required',
        ], [
            'current_password.required'      => 'Password sekarang wajib diisi.',
            'new_password.required'          => 'Password baru wajib diisi.',
            'new_password.min'               => 'Password baru minimal 8 karakter.',
            'new_password.same'              => 'Konfirmasi password tidak cocok.',
            'password_confirmation.required' => 'Konfirmasi password wajib diisi.',
        ]);

        if (! Hash::check($request->current_password, Auth::user()->password)) {
            return back()->withErrors(['current_password' => 'Password Sekarang salah']);
        }

        Auth::user()->update([
            'password' => Hash::make($request->new_password),
        ]);

        return back()->with('success', 'Password berhasil diperbarui.');
    }
    public function updateAccountPassword(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id'       => 'required|exists:users,id',
            'password' => 'required|min:6',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validasi gagal',
                'errors'  => $validator->errors()
            ], 400);
        }

        try {
            $user           = User::find($request->id);
            $user->password = Hash::make($request->password);
            $user->save();

            return response()->json([
                'message' => 'Password berhasil diperbarui',
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'message' => 'Terjadi kesalahan: ' . $e->getMessage()
            ], 500);
        }
    }

    public function updateAccountStatus(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id'     => 'required|exists:users,id',
            'status' => 'required|in:0,1',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validasi gagal',
                'errors'  => $validator->errors()
            ], 400);
        }

        try {
            $user         = User::find($request->id);
            $user->status = $request->status;
            $user->save();

            return response()->json([
                'message' => 'Status berhasil diperbarui',
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'message' => 'Terjadi kesalahan: ' . $e->getMessage()
            ], 500);
        }
    }

    public function updateAccountLock(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id'      => 'required|exists:users,id',
            'is_lock' => 'required',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validasi gagal',
                'errors'  => $validator->errors()
            ], 400);
        }

        try {
            $user = User::find($request->id);
            $isLock = filter_var($request->is_lock, FILTER_VALIDATE_BOOLEAN);
            $user->is_lock = $isLock;
            if (!$isLock) {
                $user->deviceId = null;
            }
            $user->save();

            return response()->json([
                'status'   => true,
                'message'  => $isLock ? 'Akun berhasil dikunci' : 'Kunci akun berhasil dibuka',
                'is_lock'  => (bool) $user->is_lock,
                'deviceId' => $user->deviceId,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'message' => 'Terjadi kesalahan: ' . $e->getMessage()
            ], 500);
        }
    }

    public function panduan()
    {
        $title = "Panduan & Petunjuk Penggunaan";
        return view('panduan.index', compact('title'));
    }
}
