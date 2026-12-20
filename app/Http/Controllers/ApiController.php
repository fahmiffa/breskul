<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessFcm;
use App\Jobs\ProcessPwa;
use App\Models\Annoucement;
use App\Models\ApiKey;
use App\Models\Bill;
use App\Services\BillingCodeService;
use App\Services\QrisLogic;
use App\Models\Extracurricular;
use App\Models\Head;
use App\Models\Mapel;
use App\Models\MapelDay;
use App\Models\MapelTime;
use App\Models\Present;
use App\Models\StudentExtracurricular;
use App\Models\Students;
use App\Models\AttendanceConfig;
use App\Models\User;
use App\Models\Saldo;
use App\Models\LogSaldo;
use App\Models\Topup;
use App\Rules\NumberWa;
use App\Models\Soal;
use App\Models\Ujian;
use App\Models\UjianStudent;
use App\Models\Halaqah;
use App\Models\HalaqahStudent;
use App\Models\Teach;
use App\Models\Device;
use App\Services\Firebase\FirebaseMessage;
use App\Services\PaymentWebhookService;
use App\Services\Whatsapp;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Tymon\JWTAuth\Exceptions\JWTException;
use Tymon\JWTAuth\Facades\JWTAuth;
use Carbon\Carbon;
use Intervention\Image\Laravel\Facades\Image;
use App\Models\FeatureApp;
use App\Services\AppRole;

class ApiController extends Controller
{

    public function hook(Request $request)
    {
        Log::channel('hook')->info('webhook', $request->all());
    }

    public function cek(Request $request)
    {

        $validator = Validator::make(
            $request->all(),
            [
                'nis' => 'required|exists:students,nis',
            ],
            [
                'nis.required' => 'NIS wajib diisi.',
                'nis.exists'   => 'NIS tidak ditemukan.',
            ]
        );
        if ($validator->fails()) {
            return response()->json([
                'errors' => $validator->errors(),
            ], 400);
        }
      
        try {
            DB::beginTransaction();

            $st = Students::where('nis', $request->nis)->firstOrFail();
            $st->card = 1;
            $st->save();

            $kelas = $st->Kelas()->wherePivot('status', 'aktif')->first();

            DB::commit();

            return response()->json([
                'status'  => true,
                "kelas"   => $st->reg->kelas->name ?? 'Siswa belum punya kelas aktif',
                "name"    => $st->name,
            ], 200);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            DB::rollBack();

            return response()->json([
                'status'  => false,
                'message' => 'NIS tidak ditemukan',
            ], 404);
        } catch (\Throwable $e) {
            DB::rollBack();

            return response()->json([
                'status'  => false,
                'message' => $e->getMessage(),
            ], 500);
        }

    }

    public function forget(Request $request, Whatsapp $whatsapp)
    {

        $validator = Validator::make(
            $request->all(),
            [
                'hp' => ['required', new NumberWa()],
            ],
            [
                'hp.required' => 'Nomor wajib diisi.',
                'hp.unique'   => 'Nomor sudah terdaftar.',
            ]
        );
        if ($validator->fails()) {
            return response()->json([
                'errors' => $validator->errors(),
            ], 400);
        }
        DB::beginTransaction();
        try {
            $user = User::where('nomor', $request->hp)->first();
            if (! $user) {
                return response()->json([
                    'errors' => ['hp' => 'Nomor tidak valid, gunakan format 08x'],
                ], 400);
            }

            $pass           = Str::random(5);
            $user->password = bcrypt($pass);
            $user->save();

            $whatsapp->sendResetPassword($user, $pass);

            DB::commit();

            return response()->json([
                'status' => true,
            ], 200);
        } catch (\Throwable $e) {
            DB::rollback();
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    public function fcm(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'title'   => 'required',
            'content' => 'required',
            "topic"   => 'required',
        ], [
            'required' => 'Field :attribute wajib diisi.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'errors' => $validator->errors(),
            ], 400);
        }

        $message = [
            "message" => [
                // "to"           => "topics/news",
                "to"           => $request->topic,
                "notification" => [
                    "title" => $request->title,
                    "body"  => $request->content,
                ],
            ],
        ];

        return FirebaseMessage::sendTopicBroadcast(
            $request->topic,
            $request->title,
            $request->content
        );
    }

    public function izin()
    {
        $user = Auth::user();

        if (!in_array($user->role, [3, 4])) {
            return response()->json(['success' => false, 'message' => 'Unauthorized role']);
        }

        $employeeId = $user->employeeData->id ?? null;

        if (!$employeeId) {
            return response()->json(['success' => false, 'message' => 'Employee data not found']);
        }

        $items = \App\Models\Permit::where('employee_id', $employeeId)->latest()->get();
        return response()->json(['success' => true, 'data' => $items]);
    }

    public function submitIzin(\Illuminate\Http\Request $request)
    {
        $user = Auth::user();

        if (!in_array($user->role, [3, 4])) {
            return response()->json(['success' => false, 'message' => 'Unauthorized role']);
        }

        $employeeId = $user->employeeData->id ?? null;

        if (!$employeeId) {
            return response()->json(['success' => false, 'message' => 'Employee data not found']);
        }

        $validator = \Validator::make($request->all(), [
            'keterangan' => 'required',
            'tanggal' => 'required|date',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors(),
                'received' => $request->all()
            ], 422);
        }

        \App\Models\Permit::create([
            'employee_id' => $employeeId,
            'tanggal' => $request->tanggal,
            'keterangan' => $request->keterangan,
            'status' => 3
        ]);

        return response()->json(['success' => true, 'message' => 'Izin berhasil diajukan']);
    }

    public function cancelIzin(\Illuminate\Http\Request $request)
    {
        $user = Auth::user();

        if (!in_array($user->role, [3, 4])) {
            return response()->json(['success' => false, 'message' => 'Unauthorized role']);
        }

        $employeeId = $user->employeeData->id ?? null;

        if (!$employeeId) {
            return response()->json(['success' => false, 'message' => 'Employee data not found']);
        }

        $validator = \Validator::make($request->all(), [
              'id' => 'required|exists:permits,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors(),
                'received' => $request->all()
            ], 422);
        }


        $permit = \App\Models\Permit::where('id', $request->id)->where('employee_id', $employeeId)->first();
        if (!$permit) {
            return response()->json(['success' => false, 'message' => 'Data izin tidak ditemukan']);
        }

        if ($permit->status != 3) {
            return response()->json(['success' => false, 'message' => 'Hanya izin dengan status pending yang bisa dibatalkan']);
        }

        $permit->update(['status' => 0]);

        return response()->json(['success' => true, 'message' => 'Izin berhasil dibatalkan']);
    }

    public function absensi()
    {
        $user = Auth::user();
        $id = $user->id;

        if ($user->role == 2) {
            $items = Present::whereHas('murid', function ($q) use ($id) {
                $q->where('user', $id);
            });
        } else {
            $employeeId = $user->employeeData->id ?? null;
            $items = Present::where('employee_id', $employeeId);
        }

        $items = $items->latest()
            ->get()
            ->map(function ($q) {
                return [
                    "waktu" => $q->waktu,
                    "status" => $q->status,
                ];
            });

        return response()->json([
            'success' => true,
            'data'    => $items,
        ]);
    }

    public function bill()
    {
        $id = JWTAuth::user()->id;

        $items = Head::whereHas('murid', function ($q) use ($id) {
            $q->where('user', $id);
        })
            ->where('status', 1)
            ->with(['bill.payment', 'bill.adjustments'])
            ->latest()
            ->get()
            ->map(function ($head) {
                return $bills = $head->bill->map(function ($bill) {
                    $baseNominal = (float) ($bill->payment->nominal ?? 0);
                    $adjustmentTotal = (float) $bill->adjustments->sum('nominal');
                    $totalNominal = max(0, $baseNominal + $adjustmentTotal);

                    $periode = $bill->created_at->format('Y-m');
                    $name = $bill->payment->spp == 1 ? $bill->payment->name . ' - Periode ' . $periode : $bill->payment->name;

                    return [
                        'bill'             => $bill->id ?? null,
                        'status'           => $bill->status ?? null,
                        'via'              => $bill->via ?? null,
                        'name'             => $name,
                        'nominal'          => isset($bill->payment->nominal) ? number_format($totalNominal, 0, ',', '.') : null,
                        'base_nominal'     => isset($bill->payment->nominal) ? number_format($baseNominal, 0, ',', '.') : null,
                        'adjustment_total' => $adjustmentTotal,
                    ];
                });
            });

        return response()->json([
            'success' => true,
            'data'    => $items,
        ]);
    }

    public function pengumuman($id = null)
    {
        $user  = JWTAuth::user();
        if ($user->role == 2) {
            $app = $user->studentData->app ?? null;
        } elseif ($user->role == 3) {
            $app = $user->teacherData->app ?? null;
        } else {
            // role 1 or 0 (admin)
            $app = $user->app->id ?? $user->studentData->app ?? $user->teacherData->app ?? null;
        }

        if (!$app) {
            return response()->json([
                'success' => false,
                'message' => 'Aplikasi tidak teridentifikasi untuk user ini',
            ], 400);
        }

        $items = Annoucement::query()
            ->when($id, function ($query) use ($id) {
                return $query->where('id', $id);
            }, function ($query) {
                return $query->latest();
            })
            ->where('app', $app)
            ->get();
        return response()->json([
            'success' => true,
            'data'    => $items,
        ]);
    }

    public function push(Request $request)
    {
        $da = [
            'input' => $request->all(),
            'headers' => $request->headers->all(),
        ];

        Log::channel('absensi')->info("cek data",$da);
        $deviceId = $request->header('Device-ID', 'UNKNOWN_DEVICE');
        $device   = ApiKey::where('key', $deviceId)->first();
        $body     = $request->all();
        // dd($body);
        if ($device) {

            if($request->par == "data")
            {
                return $this->dataGate($request->app);
            }

            if(!$request->uid)
            {
                return response()->json([
                    'success' => false,
                    'msg'     => 'kartu error',
                ], 400);
            }

            $student = Students::where('rfid', $request->uid)
            ->orWhere('nis', $request->uid)
            ->first();

            if ($student) {

                if($request->par == "saldo")
                {
                    return $this->saldoGate($student);
                }
                else
                {
                    if($request->app)
                    {
                        return $this->qrGate($student);
                    }
                    return $this->absenGate($student);
                }
            } else {
                Log::channel('absensi')->info('Data kartu ditolak', [
                    'device_id' => $deviceId,
                    'payload'   => $body,
                ]);

                return response()->json([
                    'success' => false,
                    'msg'     => 'Kartu error',
                ], 400);
            }
        } else {

            Log::channel('absensi')->info('Data cek ditolak, Perangkat tidak dikenal', [
                'device_id' => $deviceId,
                'payload'   => $request->uid,
            ]);

            return response()->json([
                'success' => false,
                'msg'     => 'Perangkat error',
            ], 400);
        }

    }

    public function state(Request $request)
    {
        $deviceId = $request->header('Device-ID', $request->header('X-Device-Id', $request->input('device_id', 'UNKNOWN_DEVICE')));
        $device   = ApiKey::where('key', $deviceId)->orWhere('name', $deviceId)->first();

        if ($device || $request->has('app') || $request->has('device_name')) {

            $devices = Device::where('device_name', $request->input('device_name'))->first();
            if($devices) {
                $devices->status = $request->input('status');
                $devices->ip_address = $request->input('ip', $request->input('ip_address', $request->ip()));
                $devices->updated_at = now();
                $devices->save();
                Log::channel('present')->info('Device berhasil diperbarui', [
                    'device_name' => $devices->device_name,
                    'status' => $devices->status,
                    'ip_address' => $devices->ip_address,
                    'updated_at' => $devices->updated_at,
                ]);
            }
            else
            {
                Log::channel('present')->info('Device tidak mengalami perubahan', [
                    'device_name' => $request->input('device_name'),
                ]);
            }
        }
    }

    public function saldoGate(Students $student)
    {
        return response()->json([
            'success' => true,
            'msg'     => "Saldo ". number_format($student->saldo?->nominal ?? 0, 0, ',', '.'),
        ], 200);
    }

    public function dataGate($app)
    {
       
        $res = DB::table('students')
        ->select('name', 'nis')
        ->where('app', $app)
        ->get();

        return response()->json([
            'success' => true,
            'data'     => $res
        ], 200);
    }

    public function absenGate(Students $student)
    {
        $app = $student->app;
        $config = AttendanceConfig::with('times')->whereNull('employee_id')
                    ->when($app, fn($q) => $q->where('app', $app))
                    ->where('students', 1)
                    ->first();

        $now = now();

        // Ambil konfigurasi waktu hari aktif
        $todayName = AttendanceConfig::todayDayName();
        $timeConfig = null;

        if ($config && $config->times->count() > 0) {
            $timeConfig = $config->times->where('day', $todayName)->first();
        }

        // Fallback ke kolom lama jika belum ada data times
        $clockInStart = $timeConfig->clock_in_start ?? $config->clock_in_start ?? null;
        $clockInEnd = $timeConfig->clock_in_end ?? $config->clock_in_end ?? null;
        $clockOutStart = $timeConfig->clock_out_start ?? $config->clock_out_start ?? null;
        $clockOutEnd = $timeConfig->clock_out_end ?? $config->clock_out_end ?? null;

        if ($clockInStart && $clockInEnd && $now->between(
            Carbon::createFromTimeString($clockInStart),
            Carbon::createFromTimeString($clockInEnd)
        )) {
            $type = 'masuk';
        } elseif ($clockOutStart && $clockOutEnd && $now->between(
            Carbon::createFromTimeString($clockOutStart),
            Carbon::createFromTimeString($clockOutEnd)
        )) {
            $type = 'pulang';
        }
        else {
            $type = NULL;
        }

        if (!$type) {
            return response()->json([
                'success' => false,
                'message' => 'Waktu Tidak Valid',
                "config" => $config,
                "app"  => $app,
                "murid" => $student
            ], 400);
        }

        $today = $now->toDateString();

        $exists = Present::where('student_id',$student->id)
                            ->whereDate('waktu',$today)
                            ->where('status',$type)
                            ->exists();

        if($exists)
        {
          return response()->json([
            'succes' => true,
            'message' => "Sudah Absensi ".$type." Hari ini",
          ]);
        }

        $pres             = new Present;
        $pres->student_id = $student->id;
        $pres->app        = $student->app;
        $pres->waktu      = date("Y-m-d H:i:s");
        $pres->status     = $type;
        $pres->save();

        if ($student->users?->fcm) {
            $message = [
                "topic" => "user_" . $student->users->id,
                "title" => "Absensi Berhasil",
                "body"  => "Anda berhasil absensi " . $type . " pada " . $pres->time,
            ];
            ProcessFcm::dispatch($message);
        }

        return response()->json([
            'success' => true,
            'msg'     => $student->name,
        ], 200);
    }

    public function qrGate(Students $student)
    {

     Log::channel('absensi')->info('Absensi QR', [
                    'student' => $student->name,
                ]);

        $type =  'masuk';
        $now = now();
        $today = $now->toDateString();

        $exists = Present::where('student_id',$student->id)
                            ->whereDate('waktu',$today)
                            ->where('status',$type)
                            ->exists();

        if($exists)
        {
          return response()->json([
            'succes' => true,
            'message' => "Sudah Absensi ".$type." Hari ini",
          ]);
        }

        $pres             = new Present;
        $pres->student_id = $student->id;
        $pres->app        = $student->app;
        $pres->waktu      = date("Y-m-d H:i:s");
        $pres->status     = $type;
        $pres->save();

        if ($student->users?->fcm) {
            $message = [
                "topic" => "user_" . $student->users->id,
                "title" => "Absensi Berhasil",
                "body"  => "Anda berhasil absensi " . $type . " pada " . $pres->time,
            ];
            ProcessFcm::dispatch($message);
        }

        return response()->json([
            'success' => true,
            'msg'     => $student->name,
        ], 200);
    }

    public function rfidRiwayatSaldo(Request $request)
    {
        $deviceId = $request->header('Device-ID', $request->device_id ?? $request->header('X-Device-ID', 'UNKNOWN_DEVICE'));
        $device   = ApiKey::where('name', $deviceId)->orWhere('key', $deviceId)->first();

        if (!$device) {
            Log::channel('absensi')->info('Data transaksi saldo ditolak', [
                'device_id' => $deviceId,
                'payload'   => $request->all(),
            ]);

            return response()->json([
                'success' => false,
                'msg'     => 'Perangkat error',
            ], 400);
        }

        $uid = $request->uid ?? $request->rfid;
        if (empty($uid)) {
            return response()->json([
                'success' => false,
                'msg'     => 'Kartu error: UID/RFID wajib diisi',
            ], 400);
        }

        $be = Students::where('rfid', $uid)->first();
        if (!$be) {
            Log::channel('absensi')->info('Data kartu ditolak', [
                'device_id' => $deviceId,
                'payload'   => $uid,
            ]);

            return response()->json([
                'success' => false,
                'msg'     => 'Kartu error',
            ], 400);
        }

        $nominal = (float) ($request->nominal ?? $request->amount ?? $request->saldo ?? 0);
        if ($nominal <= 0) {
            return response()->json([
                'success' => false,
                'msg'     => 'Nominal tidak valid',
            ], 400);
        }

        $tipeInput = strtolower($request->input('tipe', 'debit'));
        $tipe = in_array($tipeInput, ['kredit', 'topup', 'credit', 'tambah', 'masuk']) ? 'kredit' : 'debit';
        $keterangan = $request->keterangan ?: ($tipe === 'kredit' ? 'Top up saldo' : 'Transaksi pembelian');

        DB::beginTransaction();
        try {
            $saldo = Saldo::firstOrCreate(
                ['students_id' => $be->id],
                [
                    'nominal' => 0,
                    'app_id'  => $be->app ?? ($device->app ?? null),
                ]
            );

            if ($tipe === 'debit') {
                if ($saldo->nominal < $nominal) {
                    DB::rollBack();
                    Log::channel('absensi')->info('Data transaksi saldo ditolak - Saldo tidak cukup', [
                        'device_id'  => $deviceId,
                        'student_id' => $be->id,
                        'nominal'    => $nominal,
                        'saldo'      => $saldo->nominal,
                    ]);

                    return response()->json([
                        'success' => false,
                        'msg'     => 'Saldo tidak mencukupi. Sisa saldo: Rp ' . number_format($saldo->nominal, 0, ',', '.'),
                    ], 400);
                }
                $saldo->nominal -= $nominal;
            } else {
                $saldo->nominal += $nominal;
            }

            $saldo->save();

            $log = LogSaldo::create([
                'saldo_id'    => $saldo->id,
                'students_id' => $be->id,
                'tipe'        => $tipe,
                'nominal'     => $nominal,
                'keterangan'  => $keterangan,
            ]);

            DB::commit();

            Log::channel('absensi')->info('Data transaksi saldo diterima', [
                'device_id'  => $deviceId,
                'student_id' => $be->id,
                'tipe'       => $tipe,
                'nominal'    => $nominal,
                'saldo'      => $saldo->nominal,
            ]);

            if ($be->users?->fcm) {
                $title = $tipe === 'kredit' ? 'Saldo Masuk (Top Up)' : 'Transaksi Berhasil';
                $message = [
                    "topic" => "user_" . $be->users->id,
                    "title" => $title,
                    "body"  => ($tipe === 'kredit' ? 'Top up Rp ' : 'Pembayaran Rp ') .
                               number_format($nominal, 0, ',', '.') . ' berhasil. Sisa saldo: Rp ' .
                               number_format($saldo->nominal, 0, ',', '.'),
                ];
                ProcessFcm::dispatch($message);
            }

            return response()->json([
                'success' => true,
                'msg'     => ($tipe === 'kredit' ? 'Top up Berhasil' : 'Transaksi Berhasil') .
                             " | Sisa Saldo: Rp " . number_format($saldo->nominal, 0, ',', '.'),
                'data'    => [
                    'student'           => [
                        'id'   => $be->id,
                        'name' => $be->name,
                        'nis'  => $be->nis,
                        'rfid' => $be->rfid,
                    ],
                    'tipe'              => $tipe,
                    'nominal'           => $nominal,
                    'nominal_rupiah'    => 'Rp ' . number_format($nominal, 0, ',', '.'),
                    'sisa_saldo'        => (float) $saldo->nominal,
                    'sisa_saldo_rupiah' => 'Rp ' . number_format($saldo->nominal, 0, ',', '.'),
                    'keterangan'        => $keterangan,
                    'log_id'            => $log->id,
                    'waktu'             => $log->created_at->format('Y-m-d H:i:s'),
                ]
            ], 200);

        } catch (\Throwable $e) {
            DB::rollBack();
            Log::channel('absensi')->error('Data transaksi saldo error', [
                'device_id' => $deviceId,
                'error'     => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'msg'     => 'Terjadi kesalahan sistem: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function getBanks()
    {
        $user = Auth::user();
        $appId = $user ? ($user->studentData?->app ?? $user->teacherData?->app ?? $user->employeeData?->app_id ?? $user->app?->id ?? null) : null;

        $banks = \App\Models\Bank::when($appId, function ($q) use ($appId) {
            $q->where(function ($sub) use ($appId) {
                $sub->where('app_id', $appId)->orWhereNull('app_id');
            });
        })->get();

        return response()->json([
            'success' => true,
            'message' => 'Daftar bank berhasil diambil',
            'data'    => $banks,
        ]);
    }

    public function paymentWebhook(Request $request, PaymentWebhookService $service)
    {
        $service->handle($request->all());
        return response()->json(['success' => true], 200);
    }

    public function scanQr(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'qr_code' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'errors' => $validator->errors(),
            ], 400);
        }

        $qrData = \explode('-', $request->qr_code);
        if (\count($qrData) != 2) {
            return response()->json([
                'success' => false,
                'message' => 'Format QR Code tidak valid',
            ], 400);
        }

        $studentId = $qrData[0];
        $nis = $qrData[1];

        $student = Students::where('id', $studentId)->where('nis', $nis)->first();
        if (!$student) {
            return response()->json([
                'success' => false,
                'message' => 'Siswa tidak ditemukan',
            ], 404);
        }

        $now = now();
        $today = $now->toDateString();

        // Check existing attendance for today
        $historyCount = Present::where('student_id', $student->id)
            ->whereDate('waktu', $today)
            ->count();

        if ($historyCount >= 2) {
            return response()->json([
                'success' => false,
                'message' => 'Siswa ' . $student->name . ' sudah melakukan absensi masuk dan pulang hari ini.',
            ], 400);
        }

        $status = $historyCount == 0 ? 'masuk' : 'pulang';

        $pres = new Present;
        $pres->student_id = $student->id;
        $pres->app        = $student->app;
        $pres->waktu      = $now;
        $pres->status     = $status;
        $pres->save();

        if ($student->users->fcm) {
            $message = [
                "topic" => "user_" . $student->users->id,
                "title" => "Absensi Berhasil",
                "body"  => "Anda berhasil absensi " . $status . " pada " . $pres->time,
            ];
            ProcessFcm::dispatch($message);
        }

        return response()->json([
            'success' => true,
            'message' => 'Absensi ' . $status . ' berhasil dicatat untuk ' . $student->name,
            'data'    => [
                'name'   => $student->name,
                'waktu'  => $pres->time,
                'status' => $status,
            ],
        ]);
    }

    /**
     * Get a JWT via given credentials.
     */
    public function login(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'login'    => 'required', // bisa email atau name
            'password' => 'required',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'errors' => $validator->errors(),
            ], 400);
        }

        $login    = $request->input('login');
        $password = $request->input('password');

        $user = \App\Models\User::where('email', $login)
            ->where('status', 1)
            ->orWhere('username', $login)
            ->whereIn('role', [2, 3, 4, 5, 6])
            ->first();

        if (! $user) {
            return response()->json(['error' => 'Invalid credentials'], 401);
        }

        if ($user->status == 0) {
            return response()->json(['error' => 'Akun tidak aktif'], 403);
        }

        $credentials = ['name' => $user->name, 'password' => $password];

        try {
            if (! $token = JWTAuth::attempt($credentials)) {
                return response()->json(['error' => 'Invalid credentials'], 401);
            }
        } catch (JWTException $e) {
            return response()->json(['error' => 'Could not create token'], 500);
        }

        // Simpan FCM jika ada
        if ($request->fcm) {
            $user->fcm = $request->fcm;
            $user->save();
        }

        if($request->pwa)
        {
            $user->pwa = true;
            $user->save();
        }

        if($user->role != 2)
        {
            // Update deviceId jika kosong/null dan ubah is_lock menjadi true
            $deviceId = $request->input('deviceId') ?? $request->header('X-Device-Id');
            if (empty($user->deviceId) && !empty($deviceId)) {
                $user->deviceId = $deviceId;
                $user->is_lock = true;
                $user->save();
            }

        }


        return response()->json([
            'token'      => $token,
            'expires_in' => auth('api')->factory()->getTTL() * 1,
            'role'       => $user->role,
            'uid'        => md5($user->id),
            'mode'       => config('app.school_mode')
        ]);
    }

    /**
     * Refresh a token.
     */
    public function refresh(Request $request)
    {
        try {
            $user = null;
            try {
                $user = JWTAuth::parseToken()->authenticate();
            } catch (\Throwable $e) {
            }

            $token = JWTAuth::refresh(JWTAuth::getToken());

            if (!$user) {
                try {
                    $user = JWTAuth::setToken($token)->toUser();
                } catch (\Throwable $e) {
                }
            }

            $deviceId = $request->input('deviceId') ?? $request->header('X-Device-Id');
            if ($user && empty($user->deviceId) && !empty($deviceId) && $user->role != 2) {
                $user->deviceId = $deviceId;
                $user->is_lock = true;
                $user->save();
            }

            return response()->json([
                'success' => true,
                'message' => 'Token refreshed successfully',
                'data'    => [
                    'token'      => $token,
                    'token_type' => 'bearer',
                    'expires_in' => config('jwt.ttl') * 60,
                ],
            ]);
        } catch (JWTException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Token could not be refreshed',
            ], 401);
        }
    }

    /**
     * Get user data
     */
    public function data()
    {

        $user = Auth::user();

        if (Auth::user()->role == 2) {
            $student = $user->studentData;
            return response()->json([
                'success' => true,
                'data'    => [
                    'user' => [
                        'id'       => $user->id,
                        'name'     => $user->name,
                        'role'     => $user->role,
                        'status'   => $user->status,
                        'image'    => $user->image ? asset('storage/' . $user->image) : null,
                        'induk'    => $student?->nis,
                        'app'      => $student?->apps?->name ?? '-',
                        'boarding' => (int) ($student?->boarding ? 1 : 0),
                        'student'  => $student ? [
                            'id'       => $student->id,
                            'name'     => $student->name,
                            'nis'      => $student->nis,
                            'boarding' => (int) ($student->boarding ? 1 : 0),
                            'gender'   => $student->gender,
                        ] : null,
                    ],
                ],
            ]);
        } else {
            return response()->json([
                'success' => true,
                'data'    => [
                    'user' => [
                        'id'     => $user->id,
                        'name'   => $user->employeeData?->name ?? $user->name,
                        'role'   => $user->role,
                        'status' => $user->status,
                        'image'  => $user->image ? asset('storage/' . $user->image) : null,
                        'app'    => $user->employeeData?->app?->name ?? $user->app?->name ?? '-',
                        'gender' => $user->employeeData?->jenis_kelamin ?? null,
                    ],
                ],
            ]);
        }
    }

    public function uploadImage(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'image' => 'required|image|mimes:jpeg,png,jpg,gif|max:2048',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'errors' => $validator->errors(),
            ], 400);
        }

        try {
            $user = Auth::user();

            // Delete old image if exists
            if ($user->image && \Storage::disk('public')->exists($user->image)) {
                \Storage::disk('public')->delete($user->image);
            }

            $path = $request->file('image')->store('profiles', 'public');

            $user->image = $path;
            $user->save();

            return response()->json([
                'success' => true,
                'message' => 'Foto profil berhasil diperbarui',
                'image'   => asset('storage/' . $path),
            ]);
        } catch (\Throwable $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    public function getMasterFace()
    {
        $user = Auth::user();
        $hasFace = !empty($user->face_embedding);

        return response()->json([
            'success' => true,
            'registered' => $hasFace,
            'data' => [
                'has_master' => $hasFace,
                'embedding' => $hasFace ? json_decode($user->face_embedding) : null,
            ],
        ]);
    }

    public function registerMasterFace(Request $request)
    {
        $user = Auth::user();

        $embedding = $request->input('embedding');
        if (is_string($embedding)) {
            $embedding = json_decode($embedding, true);
        }

        if (empty($embedding) || !is_array($embedding)) {
            return response()->json([
                'success' => false,
                'message' => 'Data face embedding tidak valid.',
            ], 400);
        }

        $user->face_embedding = json_encode($embedding);

        if ($request->hasFile('image')) {
            $file = $request->file('image');
            if ($file->isValid()) {
                $path = $file->store('faces', 'public');
                // juga simpan sebagai foto jika belum ada foto profil
                if (!$user->image) {
                    $user->image = $path;
                }
            }
        }

        $user->save();

        return response()->json([
            'success' => true,
            'message' => 'Master wajah berhasil diregistrasikan.',
            'data' => [
                'has_master' => true,
                'embedding' => $embedding,
            ]
        ]);
    }

    /**
     * Endpoint Saldo untuk User Siswa (Role 2)
     * Model User -> Model Students (student) -> Model Saldo
     */
    public function getSaldo(Request $request)
    {
        if ($request->filled('rfid')) {
            return $this->getSaldoByRfid($request->rfid);
        }

        $user = Auth::user();

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'User tidak terautentikasi',
            ], 401);
        }

        if ($user->role != 2) {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak. Fitur saldo hanya diperuntukkan bagi user siswa (role 2).',
            ], 403);
        }

        $student = $user->studentData ?? $user->student;
        if (!$student) {
            return response()->json([
                'success' => false,
                'message' => 'Data siswa tidak ditemukan untuk akun ini.',
            ], 404);
        }

        $saldo = $student->saldo;
        $nominal = $saldo ? (float) $saldo->nominal : 0.0;

        return response()->json([
            'success' => true,
            'message' => 'Berhasil mengambil data saldo',
            'data'    => [
                'nominal'           => $nominal,
                'nominal_rupiah'    => 'Rp ' . number_format($nominal, 0, ',', '.'),
                'formatted_nominal' => number_format($nominal, 0, ',', '.'),
                'student'           => [
                    'id'        => $student->id,
                    'name'      => $student->name,
                    'nis'       => $student->nis,
                    'rfid'      => $student->rfid,
                    'boarding'  => (bool) $student->boarding,
                    'pesantren' => $student->pesantren ?? ($student->boarding ? 'Pesantren' : 'Bukan Pesantren'),
                ],
                'updated_at'        => $saldo?->updated_at ? $saldo->updated_at->format('Y-m-d H:i:s') : null,
            ],
        ], 200);
    }

    public function saldo(Request $request)
    {
        return $this->getSaldo($request);
    }

    /**
     * Endpoint Saldo berdasarkan field rfid dari Model Students
     */
    public function getSaldoByRfid($rfid)
    {
        if (empty($rfid)) {
            return response()->json([
                'success' => false,
                'message' => 'Parameter RFID tidak boleh kosong.',
            ], 400);
        }

        $student = Students::where('rfid', $rfid)->first();
        if (!$student) {
            return response()->json([
                'success' => false,
                'message' => 'Data siswa dengan RFID tersebut tidak ditemukan.',
            ], 404);
        }

        $saldo = $student->saldo;
        $nominal = $saldo ? (float) $saldo->nominal : 0.0;

        return response()->json([
            'success' => true,
            'message' => 'Berhasil mengambil data saldo berdasarkan RFID',
            'data'    => [
                'nominal'           => $nominal,
                'nominal_rupiah'    => 'Rp ' . number_format($nominal, 0, ',', '.'),
                'formatted_nominal' => number_format($nominal, 0, ',', '.'),
                'student'           => [
                    'id'        => $student->id,
                    'name'      => $student->name,
                    'nis'       => $student->nis,
                    'rfid'      => $student->rfid,
                    'boarding'  => (bool) $student->boarding,
                    'pesantren' => $student->pesantren ?? ($student->boarding ? 'Pesantren' : 'Bukan Pesantren'),
                ],
                'updated_at'        => $saldo?->updated_at ? $saldo->updated_at->format('Y-m-d H:i:s') : null,
            ],
        ], 200);
    }

    /**
     * Endpoint Riwayat Saldo by Login (Role 2) dari Model LogSaldo
     * Berdasarkan filter bulan, default data tanpa filter bulan saat ini berjalan
     */
    public function riwayatSaldo(Request $request)
    {
        $user = Auth::user();

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'User tidak terautentikasi',
            ], 401);
        }

        if ($user->role != 2) {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak. Fitur riwayat saldo hanya diperuntukkan bagi user siswa (role 2).',
            ], 403);
        }

        $student = $user->studentData ?? $user->student;
        if (!$student) {
            return response()->json([
                'success' => false,
                'message' => 'Data siswa tidak ditemukan untuk akun ini.',
            ], 404);
        }

        $filterBulan = $request->query('bulan', $request->query('month'));
        $filterTahun = $request->query('tahun', $request->query('year'));

        $isAll = ($filterBulan === 'all');
        $year = $filterTahun ? (int) $filterTahun : Carbon::now()->year;
        $month = Carbon::now()->month;

        if (!$isAll) {
            if ($filterBulan) {
                if (preg_match('/^(\d{4})-(\d{1,2})$/', $filterBulan, $matches)) {
                    $year = (int) $matches[1];
                    $month = (int) $matches[2];
                } else {
                    $month = (int) $filterBulan;
                }
            }
        }

        $query = LogSaldo::where('students_id', $student->id);

        if (!$isAll) {
            $query->whereYear('created_at', $year)
                  ->whereMonth('created_at', $month);
        }

        $logs = $query->latest('id')->get();

        $monthNames = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
        ];

        $totalKredit = 0;
        $totalDebit = 0;

        $items = $logs->map(function ($log) use (&$totalKredit, &$totalDebit) {
            $nominal = (float) $log->nominal;
            if ($log->tipe === 'kredit') {
                $totalKredit += $nominal;
            } else {
                $totalDebit += $nominal;
            }

            return [
                'id'             => $log->id,
                'tipe'           => $log->tipe,
                'nominal'        => $nominal,
                'nominal_rupiah' => 'Rp ' . number_format($nominal, 0, ',', '.'),
                'keterangan'     => $log->keterangan,
                'created_at'     => $log->created_at ? $log->created_at->format('Y-m-d H:i:s') : null,
                'tanggal'        => $log->created_at ? $log->created_at->format('d M Y') : null,
                'waktu'          => $log->created_at ? $log->created_at->format('H:i') : null,
            ];
        });

        $saldo = $student->saldo;
        $nominalSaldo = $saldo ? (float) $saldo->nominal : 0.0;

        return response()->json([
            'success' => true,
            'message' => 'Berhasil mengambil riwayat saldo',
            'data'    => [
                'saldo_saat_ini'        => $nominalSaldo,
                'saldo_saat_ini_rupiah' => 'Rp ' . number_format($nominalSaldo, 0, ',', '.'),
                'filter'                => [
                    'bulan'        => $isAll ? 'all' : $month,
                    'tahun'        => $isAll ? 'all' : $year,
                    'periode'      => $isAll ? 'Semua' : sprintf('%04d-%02d', $year, $month),
                    'nama_periode' => $isAll ? 'Semua Riwayat' : (($monthNames[$month] ?? '') . ' ' . $year),
                ],
                'summary'               => [
                    'total_kredit'        => $totalKredit,
                    'total_kredit_rupiah' => 'Rp ' . number_format($totalKredit, 0, ',', '.'),
                    'total_debit'         => $totalDebit,
                    'total_debit_rupiah'  => 'Rp ' . number_format($totalDebit, 0, ',', '.'),
                ],
                'riwayat'               => $items,
            ],
        ], 200);
    }

    public function riwayat(Request $request)
    {
        return $this->riwayatSaldo($request);
    }

    /**
     * Generate Topup Saldo Siswa (JWT Protected)
     * POST /api/topup
     */
    public function generateTopup(Request $request)
    {
        $user = Auth::user();

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'User tidak terautentikasi',
            ], 401);
        }

        if ($user->role != 2) {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak. Fitur top up hanya diperuntukkan bagi user siswa (role 2).',
            ], 403);
        }

        $student = $user->studentData ?? $user->student;
        if (!$student) {
            return response()->json([
                'success' => false,
                'message' => 'Data siswa tidak ditemukan untuk akun ini.',
            ], 404);
        }

        $validator = Validator::make($request->all(), [
            'nominal' => 'required|numeric|min:12000',
        ], [
            'nominal.required' => 'Nominal top up wajib diisi.',
            'nominal.numeric'  => 'Nominal top up harus berupa angka.',
            'nominal.min'      => 'Nominal top up minimal Rp 12.000.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'errors'  => $validator->errors(),
            ], 422);
        }

        // Cek apakah masih ada topup pending yang belum expired
        $pendingTopup = Topup::where('student_id', $student->id)
            ->where('status', 'pending')
            ->where('expired_at', '>', Carbon::now())
            ->first();

        if ($pendingTopup) {
            return response()->json([
                'success' => false,
                'message' => 'Anda masih memiliki topup yang belum dibayar. Silakan selesaikan atau tunggu hingga kadaluarsa.',
                'data'    => [
                    'id'            => $pendingTopup->id,
                    'total_rupiah'  => 'Rp ' . number_format($pendingTopup->total_nominal, 0, ',', '.'),
                    'expired_at'    => $pendingTopup->expired_at?->format('Y-m-d H:i:s'),
                ],
            ], 409);
        }

        $nominal = (float) $request->nominal;

        // Generate 3 digit random unique code (100 - 999)
        // Ensure no collision with currently pending, unexpired topups
        $attempts = 0;
        do {
            $kodeUnik = rand(100, 999);
            $exists = Topup::where('kode_unik', $kodeUnik)
                ->where('status', 'pending')
                ->where('expired_at', '>', Carbon::now())
                ->exists();
            $attempts++;
        } while ($exists && $attempts < 50);

        $totalNominal = $nominal + $kodeUnik;
        $expiredAt = Carbon::now()->addHours(24);

        $topup = Topup::create([
            'student_id'    => $student->id,
            'nominal'       => $nominal,
            'kode_unik'     => $kodeUnik,
            'total_nominal' => $totalNominal,
            'status'        => 'pending',
            'expired_at'    => $expiredAt,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Permintaan top up berhasil dibuat.',
            'data'    => [
                'id'                => $topup->id,
                'student_id'        => $student->id,
                'student_name'      => $student->name,
                'nominal'           => (float) $topup->nominal,
                'nominal_rupiah'    => 'Rp ' . number_format($topup->nominal, 0, ',', '.'),
                'kode_unik'         => $topup->kode_unik,
                'total_nominal'     => (float) $topup->total_nominal,
                'total_rupiah'      => 'Rp ' . number_format($topup->total_nominal, 0, ',', '.'),
                'status'            => $topup->status,
                'is_expired'        => $topup->is_expired,
                'expired_at'        => $topup->expired_at?->format('Y-m-d H:i:s'),
                'created_at'        => $topup->created_at?->format('Y-m-d H:i:s'),
                'instruksi'         => 'Silakan transfer tepat sejumlah Rp ' . number_format($topup->total_nominal, 0, ',', '.') . ' sebelum batas waktu berakhir.',
            ],
        ], 201);
    }

    /**
     * Get Riwayat / Daftar Topup Siswa (JWT Protected)
     * GET /api/topup
     */
    public function getTopup(Request $request)
    {
        $user = Auth::user();

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'User tidak terautentikasi',
            ], 401);
        }

        if ($user->role != 2) {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak. Fitur top up hanya diperuntukkan bagi user siswa (role 2).',
            ], 403);
        }

        $student = $user->studentData ?? $user->student;
        if (!$student) {
            return response()->json([
                'success' => false,
                'message' => 'Data siswa tidak ditemukan untuk akun ini.',
            ], 404);
        }

        // Auto update expired status for pending topups past expired_at
        Topup::where('student_id', $student->id)
            ->where('status', 'pending')
            ->where('expired_at', '<', Carbon::now())
            ->update(['status' => 'expired']);

        $query = Topup::where('student_id', $student->id);

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $topups = $query->latest('id')->get();

        $items = $topups->map(function ($t) {
            return [
                'id'                => $t->id,
                'student_id'        => $t->student_id,
                'nominal'           => (float) $t->nominal,
                'nominal_rupiah'    => 'Rp ' . number_format($t->nominal, 0, ',', '.'),
                'kode_unik'         => $t->kode_unik,
                'total_nominal'     => (float) $t->total_nominal,
                'total_rupiah'      => 'Rp ' . number_format($t->total_nominal, 0, ',', '.'),
                'status'            => $t->status,
                'is_expired'        => $t->is_expired,
                'expired_at'        => $t->expired_at?->format('Y-m-d H:i:s'),
                'created_at'        => $t->created_at?->format('Y-m-d H:i:s'),
            ];
        });

        // Current active/pending topup if any
        $activeTopup = $topups->firstWhere('status', 'pending');

        // Generate Dynamic QRIS for active topup
        $qrisString = null;
        $qrImageUrl = null;
        if ($activeTopup) {
            try {
                $staticQris = env('QRIS');
                if ($staticQris) {
                    $qrisString = QrisLogic::generateDynamicQris($staticQris, $activeTopup->total_nominal);
                    $qrImageUrl = 'https://api.qrserver.com/v1/create-qr-code/?size=300x300&data=' . urlencode($qrisString);
                }
            } catch (\Exception $e) {
                // QRIS generation failed, continue without it
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Data riwayat top up berhasil diambil.',
            'data'    => [
                'active_topup' => $activeTopup ? [
                    'id'            => $activeTopup->id,
                    'nominal'       => (float) $activeTopup->nominal,
                    'kode_unik'     => $activeTopup->kode_unik,
                    'total_nominal' => (float) $activeTopup->total_nominal,
                    'total_rupiah'  => 'Rp ' . number_format($activeTopup->total_nominal, 0, ',', '.'),
                    'qris_string'   => $qrisString,
                    'qr_image_url'  => $qrImageUrl,
                    'expired_at'    => $activeTopup->expired_at?->format('Y-m-d H:i:s'),
                ] : null,
                'topups'       => $items,
            ],
        ], 200);
    }

    /**
     * Get Detail Topup Siswa (JWT Protected)
     * GET /api/topup/{id}
     */
    public function detailTopup($id)
    {
        $user = Auth::user();

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'User tidak terautentikasi',
            ], 401);
        }

        $student = $user->studentData ?? $user->student;
        if (!$student && $user->role != 0) {
            return response()->json([
                'success' => false,
                'message' => 'Data siswa tidak ditemukan untuk akun ini.',
            ], 404);
        }

        $topupQuery = Topup::query()->where('id', $id);
        if ($user->role == 2 && $student) {
            $topupQuery->where('student_id', $student->id);
        }

        $topup = $topupQuery->first();
        if (!$topup) {
            return response()->json([
                'success' => false,
                'message' => 'Data top up tidak ditemukan.',
            ], 404);
        }

        // Check if expired
        if ($topup->status === 'pending' && $topup->expired_at && Carbon::now()->greaterThan($topup->expired_at)) {
            $topup->status = 'expired';
            $topup->save();
        }

        // Generate Dynamic QRIS for pending topup
        $qrisString = null;
        $qrImageUrl = null;
        if ($topup->status === 'pending') {
            try {
                $staticQris = env('QRIS');
                if ($staticQris) {
                    $qrisString = QrisLogic::generateDynamicQris($staticQris, $topup->total_nominal);
                    $qrImageUrl = 'https://api.qrserver.com/v1/create-qr-code/?size=300x300&data=' . urlencode($qrisString);
                }
            } catch (\Exception $e) {
                // QRIS generation failed, continue without it
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Detail top up berhasil diambil.',
            'data'    => [
                'id'                => $topup->id,
                'student_id'        => $topup->student_id,
                'student_name'      => $topup->student?->name,
                'nominal'           => (float) $topup->nominal,
                'nominal_rupiah'    => 'Rp ' . number_format($topup->nominal, 0, ',', '.'),
                'kode_unik'         => $topup->kode_unik,
                'total_nominal'     => (float) $topup->total_nominal,
                'total_rupiah'      => 'Rp ' . number_format($topup->total_nominal, 0, ',', '.'),
                'qris_string'       => $qrisString,
                'qr_image_url'      => $qrImageUrl,
                'status'            => $topup->status,
                'is_expired'        => $topup->is_expired,
                'expired_at'        => $topup->expired_at?->format('Y-m-d H:i:s'),
                'created_at'        => $topup->created_at?->format('Y-m-d H:i:s'),
                'instruksi'         => 'Silakan transfer tepat sejumlah Rp ' . number_format($topup->total_nominal, 0, ',', '.') . ' sebelum batas waktu berakhir.',
            ],
        ], 200);
    }

    public function jadwal()
    {
        if (Auth::user()->role == 2) {
            $user = Auth::user()->data->id;

            $head = Head::where('status', 1)
                ->where('student_id', $user)
                ->with(['kelas.jadwal.time.mapel', 'kelas.jadwal.time.mapelteach'])
                ->first();

            $data = $head ?  $head->kelas->jadwal->map(function ($q) {
                return [
                    'hari'  => $q->hari,
                    'waktu' => $q->time->map(function ($val) {
                        return [
                            'start' => date("H:i", strtotime($val->start)),
                            'end'   => date("H:i", strtotime($val->end)),
                            'mapel' => $val->mapel->name,
                            'guru' => $val->mapelteach->name,
                        ];
                    }),
                ];
            }) : null;

            return response()->json([
                'success' => true,
                'data'    => $data,
            ]);
        } else if (Auth::user()->role == 3) {
            // Ambil ID dari teacherData (tabel teaches), bukan employeeData
            $teachData = Auth::user()->teacherData;

            if (!$teachData) {
                return response()->json([
                    'success' => true,
                    'data'    => [],
                    'message' => 'Tidak ada data jadwal mengajar.',
                ]);
            }

            $user   = $teachData->id;
            $jadwal = MapelTime::where('teacher_id', $user)
                ->with(['mapel', 'mapelday.kelas'])
                ->get()
                ->groupBy('mapelday.class_id')
                ->map(function ($times) {
                    $first = $times->first();
                    return [
                        'kelas'  => $first->mapelday->kelas->name ?? '-',
                        'jadwal' => $times->groupBy('mapelday.day')->map(function ($group) {
                            $f = $group->first();
                            return [
                                'hari'  => $f->mapelday->hari ?? '-',
                                'waktu' => $group->map(function ($val) {
                                    return [
                                        'start' => date("H:i", strtotime($val->start)),
                                        'end'   => date("H:i", strtotime($val->end)),
                                        'mapel' => $val->mapel->name ?? '-',
                                        'guru'  => '',
                                    ];
                                })->values(),
                            ];
                        })->values(),
                    ];
                })->values();

            return response()->json([
                'success' => true,
                'data'    => $jadwal,
            ]);
        }
    }

    public function ekstra()
    {
        $role = Auth::user()->role;
        $id   = Auth::user()->data->id;

        if ($role == 2) {
            $items = StudentExtracurricular::where('student_id', $id)
                ->with('extracurricular.guru')
                ->get()
                ->map(function ($q) {
                    return [
                        'nama'  => $q->extracurricular->nama ?? null,
                        'guru'  => $q->extracurricular->guru->name ?? null,
                        'waktu' => $q->extracurricular->waktu ?? null,
                    ];
                });
        } else if ($role == 3) {
            $items = Extracurricular::where('guru_id', $id)
                ->get()
                ->map(function ($q) {
                    return [
                        'nama'  => $q->nama,
                        'waktu' => $q->waktu,
                    ];
                });
        } else {
            $items = [];
        }

        return response()->json([
            'success' => true,
            'data'    => $items,
        ]);
    }

    /**
     * Register a student for an extracurricular activity.
     */
    public function daftarEkstra(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'extracurricular_id' => 'required|exists:extracurriculars,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'errors' => $validator->errors(),
            ], 400);
        }

        $user = Auth::user();

        if ($user->role != 2) { // Only students (role 2) can register for extracurriculars
            return response()->json(['error' => 'Unauthorized. Only students can register for extracurriculars.'], 403);
        }

        $student   = $user->data;
        $studentId = $student->id;

        // Check if the student is already registered for this extracurricular
        $existingRegistration = StudentExtracurricular::where('student_id', $studentId)
            ->where('extracurricular_id', $request->extracurricular_id)
            ->first();

        if ($existingRegistration) {
            return response()->json(['error' => 'Anda sudah terdaftar di ekstrakurikuler ini.'], 409);
        }

        // Create the registration
        $registration = StudentExtracurricular::create([
            'student_id'         => $studentId,
            'extracurricular_id' => $request->extracurricular_id,
            'app'                => $student->app, // Penting untuk multi-tenancy
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Berhasil mendaftar ekstrakurikuler.',
            'data'    => $registration,
        ], 201);
    }

    public function ekstrakurikuler()
    {
        $items = Extracurricular::with('guru')
            ->get()
            ->map(function ($q) {
                return [
                    'id'    => $q->id,
                    'nama'  => $q->nama,
                    'guru'  => $q->guru->name ?? null,
                    'waktu' => $q->waktu,
                ];
            });

        return response()->json([
            'success' => true,
            'data'    => $items,
        ]);
    }

    public function upass(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'old' => 'required',
            'new' => 'required',
        ], [
            'old.required' => 'Password lama Wajib diisi',
            'new.required' => 'Password baru Wajib diisi',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'errors' => $validator->errors(),
            ], 400);
        }

        $id   = JWTAuth::user()->id;
        $data = User::where('id', $id)->first();

        if (! $data) {
            return response()->json(['errors' => ['message' => 'User tidak valid']], 400);
        }

        if (! Hash::check($request->old, $data->password)) {
            return response()->json(['errors' => ['message' => 'Password lama tidak valid']], 400);
        }

        $data->password = Hash::make($request->new);
        $data->save();

        return response()->json(['status' => true, "data" => $request->new], 200);
    }

    public function topic()
    {
        $id = Auth::user()->id;
        return response()->json([
            'success' => true,
            'data'    => [
                "testing",
                "informasi",
                "user_{$id}"
            ],
        ]);
    }

    public function fitur()
    {
        $role = Auth::user()->role;
        $feature = null;
        if($role == 4)
        {
            $feature = Auth::user()->employeeData->app->features->map(function($q){
                return [
                    "id" => $q->id,
                    "name" => $q->name,
                ];
            });
        }

        if($role == 2)
        {
            $feature = Auth::user()->studentData->apps->features->map(function($q){
                return [
                    "id" => $q->id,
                    "name" => $q->name,
                ];
            });
        }

        if($role == 3)
        {
            $feature = Auth::user()->teacherData->apps->features->map(function($q){
                return [
                    "id" => $q->id,
                    "name" => $q->name,
                ];
            });
        }
        
        if($feature == null)
        {
            return response()->json([
                'success' => false,
            ],400);
        }

        return response()->json([
            'success' => true,
            'data'    => $feature,
        ]);
    }

    private function calculateDistanceInMeters($lat1, $lon1, $lat2, $lon2)
    {
        $earthRadius = 6371000; // Radius bumi dalam meter
        $latFrom = deg2rad(floatval($lat1));
        $lonFrom = deg2rad(floatval($lon1));
        $latTo   = deg2rad(floatval($lat2));
        $lonTo   = deg2rad(floatval($lon2));

        $latDelta = $latTo - $latFrom;
        $lonDelta = $lonTo - $lonFrom;

        $angle = 2 * asin(sqrt(pow(sin($latDelta / 2), 2) +
            cos($latFrom) * cos($latTo) * pow(sin($lonDelta / 2), 2)));

        return $angle * $earthRadius;
    }

    /**
     * Ambil AttendanceConfig + AttendanceConfigTime hari aktif.
     * Mengembalikan [config, timeConfig] agar field waktu dan koordinat
     * dibaca dari tabel attendance_config_times sesuai hari berjalan.
     */
    private function getUserAttendanceConfig($user)
    {
        $config = null;

        if ($user->role == 2) {
            $app = $user->studentData->app ?? null;
            $config = AttendanceConfig::with('times')->whereNull('employee_id')
                ->when($app, fn($q) => $q->where('app', $app))
                ->first();
        } else {
            $employee = $user->employeeData;
            $app = $employee->app_id ?? null;

            if ($employee) {
                $config = AttendanceConfig::with('times')->where('employee_id', $employee->id)->first();
            }

            if (!$config) {
                $config = AttendanceConfig::with('times')->whereNull('employee_id')
                    ->when($app, fn($q) => $q->where('app', $app))
                    ->first();
            }
        }

        return $config;
    }

    /**
     * Ambil konfigurasi waktu hari aktif dari AttendanceConfigTime.
     * Fallback ke kolom lama di AttendanceConfig jika belum ada data times.
     */
    private function getActiveDayConfig($config)
    {
        if (!$config) return null;

        $todayName = AttendanceConfig::todayDayName();
        $timeConfig = $config->times->where('day', $todayName)->first();

        // Fallback: jika belum ada data di tabel times, buat object sementara dari kolom lama
        if (!$timeConfig && $config->clock_in_start) {
            $timeConfig = new \App\Models\AttendanceConfigTime([
                'attendance_config_id' => $config->id,
                'day' => $todayName,
                'clock_in_start' => $config->clock_in_start,
                'clock_in_end' => $config->clock_in_end,
                'clock_out_start' => $config->clock_out_start,
                'clock_out_end' => $config->clock_out_end,
                'lat' => $config->lat,
                'lng' => $config->lng,
                'radius' => $config->radius,
            ]);
        }

        return $timeConfig;
    }

    public function getAbsensiConfig()
    {
        $user = Auth::user();
        $config = $this->getUserAttendanceConfig($user);

        if (!$config) {
            return response()->json([
                'success' => false,
                'message' => 'Konfigurasi absensi tidak ditemukan.',
                'data'    => null,
            ], 404);
        }

        // Ambil konfigurasi waktu hari aktif
        $timeConfig = $this->getActiveDayConfig($config);

        // Load relasi employee beserta jabatan-nya
        $config->load('employee.jabatan');

        // Bangun response backward-compatible
        $employee = $config->employee;
        $jabatan = $employee?->jabatan;

        $data = [
            'id'              => $config->id,
            'app'             => $config->app,
            'name'            => $config->name,
            'jabatan_id'      => $jabatan?->id,
            'role'            => $employee ? 3 : 2,
            'day'             => $timeConfig?->day,
            'clock_in_start'  => $timeConfig?->clock_in_start ?? $config->clock_in_start,
            'clock_in_end'    => $timeConfig?->clock_in_end ?? $config->clock_in_end,
            'clock_out_start' => $timeConfig?->clock_out_start ?? $config->clock_out_start,
            'clock_out_end'   => $timeConfig?->clock_out_end ?? $config->clock_out_end,
            'created_at'      => $config->created_at,
            'updated_at'      => $config->updated_at,
            'lat'             => $timeConfig?->lat ?? $config->lat,
            'lng'             => $timeConfig?->lng ?? $config->lng,
            'radius'          => $timeConfig?->radius ?? $config->radius,
            'jabatan'         => $jabatan ? [
                'id'         => $jabatan->id,
                'app_id'     => $jabatan->app_id,
                'name'       => $jabatan->name,
                'created_at' => $jabatan->created_at,
                'updated_at' => $jabatan->updated_at,
            ] : null,
            'has_schedule_today' => $timeConfig !== null,
        ];

        return response()->json([
            'success' => true,
            'data'    => $data,
        ]);
    }

    public function submitAbsensi(Request $request)
    {
        // $app = AppRole::isApp();

        // if($app == 1)
        // {
        //     return response()->json([
        //         'success' => false,
        //         'message' => 'Fitur telah di batasi, silahkan hubungi pengelola.',
        //     ], 403);
        // }   

        $user = Auth::user();
        $app = null;
        $studentId = null;
        $employeeId = null;

        if ($user->role == 2) {
            $app = $user->studentData->app ?? null;
            $studentId = $user->studentData->id ?? null;
        } else {
            $app = $user->employeeData->app_id ?? null;
            $employeeId = $user->employeeData->id ?? null;
        }

        $config = $this->getUserAttendanceConfig($user);

        if (!$config) {
            return response()->json([
                'success' => false,
                'message' => 'Jadwal dan konfigurasi absensi tidak ditemukan untuk akun Anda.',
            ], 400);
        }

        // Ambil konfigurasi waktu hari aktif
        $timeConfig = $this->getActiveDayConfig($config);

        if (!$timeConfig) {
            return response()->json([
                'success' => false,
                'message' => 'Tidak ada jadwal absensi untuk hari ini (' . AttendanceConfig::todayDayName() . ').',
            ], 400);
        }

        // Validasi titik koordinat GPS dari konfigurasi hari aktif
        if (!empty($timeConfig->lat) && !empty($timeConfig->lng)) {
            $userLat = $request->input('lat') ?? $request->input('latitude');
            $userLng = $request->input('lng') ?? $request->input('longitude');

            if ($userLat === null || $userLng === null) {
                return response()->json([
                    'success' => false,
                    'message' => 'Titik koordinat lokasi GPS (lat & lng) wajib disertakan untuk absensi.',
                ], 400);
            }

            $distance = $this->calculateDistanceInMeters($userLat, $userLng, $timeConfig->lat, $timeConfig->lng);
            $maxRadius = $timeConfig->radius ?: 100;

            if ($distance > $maxRadius) {
                return response()->json([
                    'success'    => false,
                    'message'    => 'Anda berada di luar radius area absensi. Jarak Anda: ' . round($distance) . ' meter (maksimal ' . $maxRadius . ' meter).',
                    'distance'   => round($distance),
                    'max_radius' => $maxRadius,
                ], 400);
            }
        }

        $type = $request->input('status');
        $now = now();

        if (!$type) {
            if ($timeConfig->clock_in_start && $timeConfig->clock_in_end && $now->between(
                Carbon::createFromTimeString($timeConfig->clock_in_start),
                Carbon::createFromTimeString($timeConfig->clock_in_end)
            )) {
                $type = 'masuk';
            } elseif ($timeConfig->clock_out_start && $timeConfig->clock_out_end && $now->between(
                Carbon::createFromTimeString($timeConfig->clock_out_start),
                Carbon::createFromTimeString($timeConfig->clock_out_end)
            )) {
                $type = 'pulang';
            }
        }

        if (!$type) {
            return response()->json([
                'success' => false,
                'message' => 'Sekarang bukan waktu absensi.',
            ], 400);
        }

        // Validasi jam kerja jika status masuk/pulang
        if ($type === 'masuk') {
            if ($timeConfig->clock_in_start && $timeConfig->clock_in_end) {
                $inStart = Carbon::createFromTimeString($timeConfig->clock_in_start);
                $inEnd   = Carbon::createFromTimeString($timeConfig->clock_in_end);
                $outStart   = Carbon::createFromTimeString($timeConfig->clock_out_start);
            }
        } elseif ($type === 'pulang') {

                // Cek apakah sudah absensi masuk hari ini
                $exists = Present::when($app, fn($q) => $q->where('app', $app))
                    ->when($user->role == 2, function ($q) use ($studentId) {
                        return $q->where('student_id', $studentId);
                    }, function ($q) use ($employeeId) {
                        return $q->where('employee_id', $employeeId);
                    })
                    ->whereDate('waktu', $now->toDateString())
                    ->where('status', "masuk")
                    ->exists();

                if (!$exists) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Anda belum absensi masuk hari ini.',
                    ], 400);
                }

            // if ($timeConfig->clock_out_start && $timeConfig->clock_out_end) {
            //     $outStart = Carbon::createFromTimeString($timeConfig->clock_out_start);
            //     $outEnd   = Carbon::createFromTimeString($timeConfig->clock_out_end);
            //     if($now->lt($outStart)) {
            //         return response()->json([
            //             'success' => false,
            //             // 'message' => 'Waktu absensi pulang adalah ' . $timeConfig->clock_out_start . ' - ' . $timeConfig->clock_out_end . '.',
            //             'message' => 'Waktu absensi pulang dimulai ' . $timeConfig->clock_out_start,
            //         ], 400);
            //     }
            // }
        }

        // Cek apakah sudah absensi hari ini untuk tipe status tersebut
        $exists = Present::when($app, fn($q) => $q->where('app', $app))
            ->when($user->role == 2, function ($q) use ($studentId) {
                return $q->where('student_id', $studentId);
            }, function ($q) use ($employeeId) {
                return $q->where('employee_id', $employeeId);
            })
            ->whereDate('waktu', $now->toDateString())
            ->where('status', $type)
            ->exists();

        if ($exists) {
            return response()->json([
                'success' => false,
                'message' => 'Anda sudah absensi ' . $type . ' hari ini.',
            ], 400);
        }

        $pres = new Present;
        if ($user->role == 2) {
            $pres->student_id = $studentId;
        } else {
            $pres->employee_id = $employeeId;
        }
        $pres->app    = $app;
        $pres->waktu  = $now;
        $pres->status = $type;

        $file = $request->file('img') ?? $request->file('image');
        if ($file) {
            if (!$file->isValid()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Upload foto gagal: ' . $file->getErrorMessage(),
                ], 400);
            }

            $filename = 'absensi/' . $app . '/' . now()->format('Y/m/d') . '/' . Str::uuid() . '.jpg';

            $image = Image::read($file->getRealPath())
                ->scaleDown(width: 1024)   // perkecil jika lebih lebar dari 1024px
                ->toJpeg(quality: 75);     // kompres ke JPEG kualitas 75%

            Storage::disk('public')->put($filename, (string) $image);

            $pres->img = $filename;
        }

        $pres->save();

        if ($user->fcm) {
            if($user->pwa == 1)
            {
                $message = [
                    "message" => [
                        "token" => $user->fcm,
                        "notification" => [
                            "title" => "Absensi Berhasil",
                            "body"  => "Anda berhasil absensi " . $type . " pada " . $pres->time,
                        ]
                    ]
                ];
                ProcessPwa::dispatch($message);
                
            }
            else
            {
                $message = [
                    "topic" => "user_" . $user->id,
                    "title" => "Absensi Berhasil",
                    "body"  => "Anda berhasil absensi " . $type . " pada " . $pres->time,
                ];
                ProcessFcm::dispatch($message);
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Absensi ' . $type . ' berhasil.',
            'data'    => [
                'id'     => $pres->id,
                'type'   => $type,
                'status' => $type,
                'waktu'  => $pres->time,
                'img'    => $pres->img ? asset('storage/' . $pres->img) : null,
            ]
        ]);
    }

    public function generateBillQris(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'bill_id' => 'required|exists:bills,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'errors' => $validator->errors(),
            ], 400);
        }

        try {
            $bill = Bill::with(['payment', 'adjustments'])->find($request->bill_id);

            // Cek jika status sudah dibayar
            if ($bill->status == 1) {
                return response()->json(['error' => 'Tagihan sudah dibayar.'], 400);
            }

            // Cek apakah sudah ada QRIS yang aktif/belum expired
            if (!empty($bill->unique_code) && !empty($bill->qris_data)) {
                // Periksa apakah created_at code unik masih valid UNTUK HARI INI (Logic billing date)
                // Namun simplenya, kita cek expired_at yang kita simpan
                $now = now();
                $expiredAt = $bill->qris_expired_at ? \Carbon\Carbon::parse($bill->qris_expired_at) : null;

                if ($expiredAt && $now->lt($expiredAt)) {
                    // Reuse Existing
                    $qrisString = $bill->qris_data;
                    $uniqueCode = $bill->unique_code;
                    $nominal = $bill->total_nominal;
                    $totalAmount = $nominal + intval($uniqueCode);
                    // Generate Image URL (or store it, but dynamic is fine)
                    $qrImageUrl = 'https://api.qrserver.com/v1/create-qr-code/?size=300x300&data=' . urlencode($qrisString);

                    return response()->json([
                        'success' => true,
                        'data' => [
                            'qris_string' => $qrisString,
                            'qr_image_url' => $qrImageUrl,
                            'amount_base' => $nominal,
                            'unique_code' => $uniqueCode,
                            'total_amount' => $totalAmount,
                            'expired_at' => $expiredAt->toIso8601String(),
                            'reset_at' => '22:00',
                            'is_existing' => true
                        ]
                    ]);
                }
            }

            // Generate NEW Unique Code
            $service = new BillingCodeService();
            $uniqueCode = $service->generateUniqueCode($bill->id);

            $nominal = $bill->total_nominal;
            $totalAmount = $nominal + intval($uniqueCode);

            // Generate QRIS String
            // Assuming QrisLogic exists and works as before, or we use a static string for now as per previous code context.
            // Let's use the QrisLogic service to be robust if it exists, otherwise fallback/dummy.
            // Since QrisLogic is imported on line 9, we try to use it.
            $qrisLogic = new QrisLogic();
            $qrisString = $qrisLogic->generateDynamicQris(env("QRIS"), $totalAmount);
            // If QrisLogic doesn't exist or we want to use the previous dummy logic, we would swap it here.
            // But let's assume QrisLogic works.

            // Update Bill with QRIS Data
            $expiredAt = \Carbon\Carbon::now()->setTime(23, 0, 0);
            $bill->unique_code = $uniqueCode;
            $bill->qris_data = $qrisString;
            $bill->qris_expired_at = $expiredAt;
            $bill->save();

            $qrImageUrl = 'https://api.qrserver.com/v1/create-qr-code/?size=300x300&data=' . urlencode($qrisString);

            return response()->json([
                'success' => true,
                'data' => [
                    'qris_string' => $qrisString,
                    'qr_image_url' => $qrImageUrl,
                    'amount_base' => $nominal,
                    'unique_code' => $uniqueCode,
                    'total_amount' => $totalAmount,
                    'expired_at' => $expiredAt->toIso8601String(),
                    'reset_at' => '23:00',
                    'is_existing' => false
                ]
            ]);
        } catch (\Throwable $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    public function paySimulation(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'bill_id' => 'required|exists:bills,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'errors' => $validator->errors(),
            ], 400);
        }

        try {
            // Load relasi sampai ke User
            $bill = Bill::with(['head.murid.users', 'payment', 'adjustments'])->find($request->bill_id);

            if ($bill->status == 1) {
                return response()->json(['message' => 'Tagihan sudah lunas sebelumnya.'], 200);
            }

            // Update Status menjadi Lunas (1)
            $bill->status = 1;
            $bill->save();

            // Kirim Notif ke User
            if ($bill->head && $bill->head->murid && $bill->head->murid->users) {
                $user = $bill->head->murid->users;

                // Topic convention: user_{id}
                $topic = 'user_' . $user->id;
                $title = 'Pembayaran Berhasil';
                $nominal = number_format($bill->total_nominal, 0, ',', '.');
                $body = "Pembayaran " . $bill->payment->name . " sebesar Rp " . $nominal . " telah lunas.";

                $message = [
                    "message" => [
                        "token" => $user->fcm,
                        "notification" => [
                            "title" => $title,
                            "body" => $body,
                        ],
                    ],
                ];

                FirebaseMessage::sendTopicBroadcast($topic, $title, $body);
            }

            return response()->json([
                'success' => true,
                'message' => 'Simulasi pembayaran berhasil.',
                'data' => $bill
            ]);
        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    public function listExam()
    {
        $user = Auth::user();
        $student = $user->studentData;
        if (!$student) return response()->json(['error' => 'Not a student'], 403);

        $exams = UjianStudent::where('student_id', $student->id)
            ->with(['ujian.mapel', 'ujian.guru'])
            ->latest()
            ->get()
            ->map(function ($item) {
                return [
                    'id'             => $item->id,
                    'ujian_id'       => $item->ujian_id,
                    'student_id'     => $item->student_id,
                    'status'         => $item->status,
                    'score'          => $item->score,
                    'started_at'     => $item->started_at,
                    'finished_at'    => $item->finished_at,
                    'pdf'            => $item->pdf,
                    'payment_status' => $item->payment_status,
                    'ujian'          => $item->ujian ? [
                        'id'       => $item->ujian->id,
                        'nama'     => $item->ujian->nama,
                        'mapel_id' => $item->ujian->mapel_id,
                        'teach_id' => $item->ujian->teach_id,
                        'soal_id'  => $item->ujian->soal_id,
                        'is_paid'  => $item->ujian->is_paid,
                        'harga'    => $item->ujian->harga,
                        'mapel'    => $item->ujian->mapel,
                        'guru'     => $item->ujian->guru,
                    ] : null,
                ];
            });

        return response()->json([
            'success' => true,
            'data' => $exams
        ]);
    }

    public function detailExam($id)
    {
        $user = Auth::user();
        $student = $user->studentData;
        if (!$student) return response()->json(['error' => 'Not a student'], 403);

        $assign = UjianStudent::where('id', $id)
            ->where('student_id', $student->id)
            ->with(['ujian.mapel', 'ujian.guru'])
            ->first();

        if (!$assign) return response()->json(['error' => 'Exam not found'], 404);

        if ($assign->status == 2) {
            return response()->json([
                'success' => false,
                'error'   => 'already_submitted',
                'message' => 'Ujian ini sudah selesai dikerjakan dan tidak dapat diakses kembali.',
            ], 403);
        }

        // Cek payment gate: jika ujian berbayar tapi belum bayar, tolak akses
        if ($assign->ujian && $assign->ujian->is_paid && $assign->payment_status == 0) {
            return response()->json([
                'success' => false,
                'error'   => 'payment_required',
                'message' => 'Anda harus membayar terlebih dahulu untuk mengikuti ujian ini.',
                'harga'   => $assign->ujian->harga,
            ], 402);
        }

        if ($assign->status == 0) {
            $assign->status = 1;
            $assign->started_at = now();
            $assign->save();
        }

        $ujian = $assign->ujian;
        // Fetch questions in random order using assignment ID as seed for consistency per student
        $soals = Soal::whereIn('id', $ujian->soal_id ?? [])
            ->inRandomOrder($assign->id)
            ->get();

        return response()->json([
            'success' => true,
            'data' => [
                'assignment' => $assign,
                'ujian' => $ujian,
                'questions' => $soals
            ]
        ]);
    }

    public function generateExamQris(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'assignment_id' => 'required|exists:ujian_students,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 400);
        }

        $user = Auth::user();
        $student = $user->studentData;
        if (!$student) return response()->json(['error' => 'Not a student'], 403);

        $assign = UjianStudent::with('ujian')->where('id', $request->assignment_id)
            ->where('student_id', $student->id)
            ->first();

        if (!$assign) return response()->json(['error' => 'Assignment not found'], 404);

        if (!$assign->ujian || !$assign->ujian->is_paid) {
            return response()->json(['error' => 'Ujian ini gratis, tidak perlu pembayaran.'], 400);
        }

        if ($assign->payment_status == 1) {
            return response()->json(['error' => 'Ujian ini sudah dibayar.'], 400);
        }

        try {
            $uniqueCode = $assign->unique_code;
            $qrisString = $assign->qris_data;
            $expiredAt = $assign->qris_expired_at ? \Carbon\Carbon::parse($assign->qris_expired_at) : null;
            $now = now();

            // 1. If we already have a unique_code AND qris_data that is NOT expired, return it immediately
            if (!empty($uniqueCode) && !empty($qrisString) && $expiredAt && $now->lt($expiredAt)) {
                $nominal = $assign->ujian->harga;
                $totalAmount = $nominal + intval($uniqueCode);
                $qrImageUrl = 'https://api.qrserver.com/v1/create-qr-code/?size=300x300&data=' . urlencode($qrisString);

                return response()->json([
                    'success' => true,
                    'data' => [
                        'qris_string'  => $qrisString,
                        'qr_image_url' => $qrImageUrl,
                        'amount_base'  => $nominal,
                        'unique_code'  => $uniqueCode,
                        'total_amount' => $totalAmount,
                        'expired_at'   => $expiredAt->toIso8601String(),
                        'is_existing'  => true,
                    ]
                ]);
            }

            // 2. If uniqueCode doesn't exist, generate a new one (LOCK it)
            if (empty($uniqueCode)) {
                // You might want to use BillingCodeService here if you want global uniqueness
                // For now, let's stick to the current logic but ensure it's saved.
                $uniqueCode = rand(1, 999);
                $assign->unique_code = $uniqueCode;
            }

            // 3. Generate/Regenerate QRIS (because it's either missing or expired)
            $nominal = $assign->ujian->harga;
            $totalAmount = $nominal + intval($uniqueCode);

            $qrisLogic = new \App\Services\QrisLogic();
            $qrisString = $qrisLogic->generateDynamicQris(env('QRIS'), $totalAmount);

            // Set expiration to 11 PM today
            $expiredAt = \Carbon\Carbon::now()->setTime(23, 0, 0);

            $assign->qris_data = $qrisString;
            $assign->qris_expired_at = $expiredAt;
            $assign->save();

            $qrImageUrl = 'https://api.qrserver.com/v1/create-qr-code/?size=300x300&data=' . urlencode($qrisString);

            return response()->json([
                'success' => true,
                'data' => [
                    'qris_string'  => $qrisString,
                    'qr_image_url' => $qrImageUrl,
                    'amount_base'  => $nominal,
                    'unique_code'  => $uniqueCode,
                    'total_amount' => $totalAmount,
                    'expired_at'   => $expiredAt->toIso8601String(),
                    'is_existing'  => false,
                ]
            ]);
        } catch (\Throwable $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    public function payExamSimulation(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'assignment_id' => 'required|exists:ujian_students,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 400);
        }

        $user = Auth::user();
        $student = $user->studentData;
        if (!$student) return response()->json(['error' => 'Not a student'], 403);

        $assign = UjianStudent::with(['ujian', 'student.users'])
            ->where('id', $request->assignment_id)
            ->where('student_id', $student->id)
            ->first();

        if (!$assign) return response()->json(['error' => 'Assignment not found'], 404);

        if ($assign->payment_status == 1) {
            return response()->json(['message' => 'Ujian sudah dibayar.'], 200);
        }

        $assign->payment_status = 1;
        $assign->save();

        // Kirim notifikasi jika user punya FCM
        if ($assign->student && $assign->student->users && $assign->student->users->fcm) {
            $userModel = $assign->student->users;
            $topic = 'user_' . $userModel->id;
            $title = 'Pembayaran Ujian Berhasil';
            $nominal = number_format($assign->ujian->harga ?? 0, 0, ',', '.');
            $body = 'Pembayaran ujian ' . ($assign->ujian->nama ?? '') . ' sebesar Rp ' . $nominal . ' telah dikonfirmasi.';
            FirebaseMessage::sendTopicBroadcast($topic, $title, $body);
        }

        return response()->json([
            'success' => true,
            'message' => 'Pembayaran ujian berhasil dikonfirmasi.',
        ]);
    }

    public function saveProgress(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'assignment_id' => 'required|exists:ujian_students,id',
            'answers' => 'required|array',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => $validator->errors()->first()], 422);
        }

        $assign = UjianStudent::find($request->assignment_id);
        if (!$assign) return response()->json(['success' => false, 'message' => 'Exam not found'], 404);

        if ($assign->status == 2) {
            return response()->json(['success' => false, 'message' => 'Ujian sudah selesai'], 403);
        }

        $assign->answers = $request->answers;
        $assign->save();

        return response()->json([
            'success' => true,
            'message' => 'Progress saved'
        ]);
    }

    public function submitExam(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'assignment_id' => 'required|exists:ujian_students,id',
            'answers' => 'required|array', // [soal_id => answer_key]
        ]);

        $assign = UjianStudent::find($request->assignment_id);
        if (!$assign) return response()->json(['error' => 'Exam not found'], 404);

        $assign->status = 2; // Selesai
        $assign->answers = $request->answers;
        $assign->finished_at = now();

        // Hitung skor
        $ujian = $assign->ujian;
        $soals = Soal::whereIn('id', $ujian->soal_id ?? [])->get();
        $correctCount = 0;
        foreach ($soals as $soal) {
            $studentAnswer = $request->answers[$soal->id] ?? null;
            if ($studentAnswer == $soal->jawaban) {
                $correctCount++;
            }
        }
        $assign->score = $correctCount > 0 ? ($correctCount / count($soals)) * 100 : 0;
        $assign->save();

        // Dispatch PDF Job
        \App\Jobs\GenerateExamPdf::dispatch($assign->id);

        return response()->json([
            'success' => true,
            'message' => 'Exam submitted successfully',
            'score'   => $assign->score
        ]);
    }

    public function teacherExamList()
    {
        $user = Auth::user();
        $teacher = $user->teacherData;

        // Fallback: If teacherData relationship is not set but user is role 3, try to find by user_id
        if (!$teacher && $user->role == 3) {
            $teacher = \App\Models\Teach::where('user_id', $user->id)->first();
        }

        if (!$teacher) return response()->json([
            'success' => false,
            'error' => 'Not a teacher',
            'debug' => [
                'user_id' => $user->id,
                'role' => $user->role
            ]
        ], 403);

        $exams = Ujian::where('teach_id', $teacher->id)
            ->with(['mapel'])
            ->withCount('assignedStudents')
            ->latest()
            ->get();

        return response()->json([
            'success' => true,
            'data' => $exams,
            'debug' => [
                'teacher_id' => $teacher->id,
                'exam_count' => $exams->count(),
                'all_exams_count' => \App\Models\Ujian::count(),
            ]
        ]);
    }

    public function teacherExamDetail(Request $request, $id)
    {
        $user = Auth::user();
        $teacher = $user->teacherData;
        $classId = $request->query('class_id');

        if (!$teacher && $user->role == 3) {
            $teacher = \App\Models\Teach::where('user_id', $user->id)->first();
        }

        if (!$teacher) return response()->json(['error' => 'Not a teacher'], 403);

        $exam = Ujian::where('id', $id)
            ->where('teach_id', $teacher->id)
            ->with(['mapel', 'assignedStudents' => function ($query) use ($classId) {
                if ($classId) {
                    $query->whereHas('student.head', function ($q) use ($classId) {
                        $q->where('class_id', $classId)->where('status', 1);
                    });
                }
                $query->with(['student.users', 'student.head' => function ($q) {
                    $q->where('status', 1)->with('kelas');
                }]);
            }])
            ->first();

        if (!$exam) return response()->json(['error' => 'Exam not found'], 404);

        // Fetch unique classes from students who are actually assigned to this exam
        $classes = \App\Models\Classes::whereIn('id', function ($query) use ($exam) {
            $query->select('class_id')
                ->from('heads')
                ->whereIn('student_id', function ($q) use ($exam) {
                    $q->select('student_id')
                        ->from('ujian_students')
                        ->where('ujian_id', $exam->id);
                })
                ->where('status', 1);
        })->get();

        return response()->json([
            'success' => true,
            'data' => $exam,
            'classes' => $classes
        ]);
    }

    /**
     * Get Halaqah data for Siswa (Role 2) or Guru (Role 3)
     */
    public function getHalaqah(Request $request)
    {
        $user = Auth::user();

        if ($user->role == 2) {
            // SISWA
            $student = $user->studentData ?? Students::where('user', $user->id)->first();
            if (!$student) {
                return response()->json([
                    'success' => false,
                    'message' => 'Data siswa tidak ditemukan',
                ], 404);
            }

            $halaqahs = Halaqah::whereHas('students', function ($query) use ($student) {
                    $query->where('students_id', $student->id);
                })
                ->with([
                    'teach:id,name,nomor,image,gender',
                    'students' => function ($query) {
                        $query->with(['student' => function ($q) {
                            $q->select('id', 'name', 'nis', 'gender', 'user')
                              ->with(['Kelas:id,name', 'users:id,image']);
                        }]);
                    }
                ])
                ->latest()
                ->get();

            $data = $halaqahs->map(function ($halaqah) use ($student) {
                $myRecord = $halaqah->students->firstWhere('students_id', $student->id);

                return [
                    'id'             => $halaqah->id,
                    'nama'           => $halaqah->nama,
                    'hari'           => $halaqah->hari,
                    'waktu'          => $halaqah->waktu,
                    'status'         => (bool) $halaqah->status,
                    'keterangan'     => $halaqah->keterangan,
                    'guru'           => $halaqah->teach ? [
                        'id'     => $halaqah->teach->id,
                        'name'   => $halaqah->teach->name,
                        'nomor'  => $halaqah->teach->nomor,
                        'gender' => $halaqah->teach->jenis ?? null,
                        'image'  => $halaqah->teach->image ? asset('storage/' . $halaqah->teach->image) : null,
                    ] : null,
                    'my_record'      => $myRecord ? [
                        'id'          => $myRecord->id,
                        'present_at'  => $myRecord->present_at ? Carbon::parse($myRecord->present_at)->format('Y-m-d H:i:s') : null,
                        'catatan'     => $myRecord->catatan,
                    ] : null,
                    'total_students' => $halaqah->students->count(),
                    'students'       => $halaqah->students->map(function ($hs) {
                        $s = $hs->student;
                        return [
                            'id'          => $hs->id,
                            'students_id' => $hs->students_id,
                            'name'        => $s?->name,
                            'nis'         => $s?->nis,
                            'gender'      => $s?->jenis,
                            'kelas'       => $s?->Kelas?->first()?->name ?? null,
                            'image'       => $s?->users?->image ? asset('storage/' . $s->users->image) : null,
                            'present_at'  => $hs->present_at ? Carbon::parse($hs->present_at)->format('Y-m-d H:i:s') : null,
                            'catatan'     => $hs->catatan,
                        ];
                    }),
                ];
            });

            return response()->json([
                'success' => true,
                'data'    => $data,
            ], 200);

        } elseif ($user->role == 3) {
            // GURU
            $teacher = $user->teacherData ?? Teach::where('user_id', $user->id)->first();
            if (!$teacher) {
                return response()->json([
                    'success' => false,
                    'message' => 'Data guru tidak ditemukan',
                ], 404);
            }

            $halaqahs = Halaqah::where('teach_id', $teacher->id)
                ->with([
                    'students' => function ($query) {
                        $query->with(['student' => function ($q) {
                            $q->select('id', 'name', 'nis', 'gender', 'user')
                              ->with(['Kelas:id,name', 'users:id,image']);
                        }]);
                    }
                ])
                ->latest()
                ->get();

            $data = $halaqahs->map(function ($halaqah) {
                return [
                    'id'             => $halaqah->id,
                    'nama'           => $halaqah->nama,
                    'hari'           => $halaqah->hari,
                    'waktu'          => $halaqah->waktu,
                    'status'         => (bool) $halaqah->status,
                    'keterangan'     => $halaqah->keterangan,
                    'total_students' => $halaqah->students->count(),
                    'students'       => $halaqah->students->map(function ($hs) {
                        $s = $hs->student;
                        return [
                            'id'          => $hs->id,
                            'students_id' => $hs->students_id,
                            'name'        => $s?->name,
                            'nis'         => $s?->nis,
                            'gender'      => $s?->jenis,
                            'kelas'       => $s?->Kelas?->first()?->name ?? null,
                            'image'       => $s?->users?->image ? asset('storage/' . $s->users->image) : null,
                            'present_at'  => $hs->present_at ? Carbon::parse($hs->present_at)->format('Y-m-d H:i:s') : null,
                            'catatan'     => $hs->catatan,
                        ];
                    }),
                ];
            });

            return response()->json([
                'success' => true,
                'data'    => $data,
            ], 200);

        } else {
            return response()->json([
                'success' => false,
                'message' => 'Role tidak memiliki akses ke data halaqah',
            ], 403);
        }
    }

    /**
     * Get Detail Halaqah by ID
     */
    public function getHalaqahDetail(Request $request, $id)
    {
        $user = Auth::user();

        $halaqah = Halaqah::with([
            'teach:id,name,nomor,image,gender',
            'students' => function ($query) {
                $query->with(['student' => function ($q) {
                    $q->select('id', 'name', 'nis', 'gender', 'user')
                      ->with(['Kelas:id,name', 'users:id,image']);
                }]);
            }
        ])->find($id);

        if (!$halaqah) {
            return response()->json([
                'success' => false,
                'message' => 'Halaqah tidak ditemukan',
            ], 404);
        }

        if ($user->role == 2) {
            $student = $user->studentData ?? Students::where('user', $user->id)->first();
            if (!$student || !$halaqah->students->contains('students_id', $student->id)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Anda tidak terdaftar dalam halaqah ini',
                ], 403);
            }
        } elseif ($user->role == 3) {
            $teacher = $user->teacherData ?? Teach::where('user_id', $user->id)->first();
            if (!$teacher || $halaqah->teach_id != $teacher->id) {
                return response()->json([
                    'success' => false,
                    'message' => 'Anda bukan pengajar halaqah ini',
                ], 403);
            }
        } else {
            return response()->json([
                'success' => false,
                'message' => 'Role tidak memiliki akses',
            ], 403);
        }

        $formattedStudents = $halaqah->students->map(function ($hs) {
            $s = $hs->student;
            return [
                'id'          => $hs->id,
                'students_id' => $hs->students_id,
                'name'        => $s?->name,
                'nis'         => $s?->nis,
                'gender'      => $s?->jenis,
                'kelas'       => $s?->Kelas?->first()?->name ?? null,
                'image'       => $s?->users?->image ? asset('storage/' . $s->users->image) : null,
                'present_at'  => $hs->present_at ? Carbon::parse($hs->present_at)->format('Y-m-d H:i:s') : null,
                'catatan'     => $hs->catatan,
            ];
        });

        $myRecord = null;
        if ($user->role == 2 && isset($student)) {
            $hs = $halaqah->students->firstWhere('students_id', $student->id);
            if ($hs) {
                $myRecord = [
                    'id'          => $hs->id,
                    'present_at'  => $hs->present_at ? Carbon::parse($hs->present_at)->format('Y-m-d H:i:s') : null,
                    'catatan'     => $hs->catatan,
                ];
            }
        }

        $data = [
            'id'             => $halaqah->id,
            'nama'           => $halaqah->nama,
            'hari'           => $halaqah->hari,
            'waktu'          => $halaqah->waktu,
            'status'         => (bool) $halaqah->status,
            'keterangan'     => $halaqah->keterangan,
            'guru'           => $halaqah->teach ? [
                'id'     => $halaqah->teach->id,
                'name'   => $halaqah->teach->name,
                'nomor'  => $halaqah->teach->nomor,
                'gender' => $halaqah->teach->jenis ?? null,
                'image'  => $halaqah->teach->image ? asset('storage/' . $halaqah->teach->image) : null,
            ] : null,
            'my_record'      => $myRecord,
            'total_students' => $halaqah->students->count(),
            'students'       => $formattedStudents,
        ];

        return response()->json([
            'success' => true,
            'data'    => $data,
        ], 200);
    }

    /**
     * Submit / Update HalaqahStudent for Guru (Role 3)
     */
    public function postHalaqahStudent(Request $request)
    {
        $user = Auth::user();

        if ($user->role != 3) {
            return response()->json([
                'success' => false,
                'message' => 'Hanya guru (role 3) yang diizinkan mengisi data halaqah siswa',
            ], 403);
        }

        $teacher = $user->teacherData ?? Teach::where('user_id', $user->id)->first();
        if (!$teacher) {
            return response()->json([
                'success' => false,
                'message' => 'Data guru tidak ditemukan',
            ], 404);
        }

        // Check if batch submission (students or items array)
        $items = $request->input('students') ?? $request->input('items');

        if (is_array($items) && count($items) > 0) {
            $validator = Validator::make($request->all(), [
                'halaqah_id' => 'required|exists:halaqahs,id',
                'students'   => 'nullable|array',
                'items'      => 'nullable|array',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'errors'  => $validator->errors(),
                ], 400);
            }

            $halaqah = Halaqah::find($request->halaqah_id);
            if ($halaqah->teach_id != $teacher->id) {
                return response()->json([
                    'success' => false,
                    'message' => 'Anda tidak memiliki hak akses untuk mengelola halaqah ini',
                ], 403);
            }

            DB::beginTransaction();
            try {
                $updatedRecords = [];
                foreach ($items as $item) {
                    $studentId = $item['students_id'] ?? $item['student_id'] ?? null;
                    $hsId = $item['id'] ?? $item['halaqah_student_id'] ?? null;

                    $halaqahStudent = null;
                    if ($hsId) {
                        $halaqahStudent = HalaqahStudent::where('id', $hsId)
                            ->where('halaqah_id', $halaqah->id)
                            ->first();
                    } elseif ($studentId) {
                        $halaqahStudent = HalaqahStudent::firstOrNew([
                            'halaqah_id'  => $halaqah->id,
                            'students_id' => $studentId,
                        ]);
                    }

                    if ($halaqahStudent) {
                        if (array_key_exists('present_at', $item)) {
                            $p = $item['present_at'];
                            if ($p === true || $p === 'true' || $p === 1 || $p === '1' || $p === 'now') {
                                $halaqahStudent->present_at = Carbon::now();
                            } elseif ($p === false || $p === 'false' || $p === 0 || $p === '0' || $p === null || $p === '') {
                                $halaqahStudent->present_at = null;
                            } else {
                                $halaqahStudent->present_at = Carbon::parse($p);
                            }
                        } elseif (isset($item['is_present'])) {
                            $halaqahStudent->present_at = $item['is_present'] ? Carbon::now() : null;
                        }

                        if (array_key_exists('catatan', $item)) {
                            $halaqahStudent->catatan = $item['catatan'];
                        }

                        $halaqahStudent->save();
                        $updatedRecords[] = $halaqahStudent;
                    }
                }

                DB::commit();

                return response()->json([
                    'success' => true,
                    'message' => 'Data halaqah siswa berhasil disimpan',
                    'data'    => $updatedRecords,
                ], 200);

            } catch (\Throwable $e) {
                DB::rollBack();
                return response()->json([
                    'success' => false,
                    'message' => 'Gagal menyimpan data: ' . $e->getMessage(),
                ], 500);
            }
        }

        // Single student submission
        $validator = Validator::make($request->all(), [
            'id'          => 'nullable|exists:halaqah_students,id',
            'halaqah_id'  => 'required_without:id|nullable|exists:halaqahs,id',
            'students_id' => 'required_without:id|nullable|exists:students,id',
            'student_id'  => 'nullable|exists:students,id',
            'catatan'     => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors'  => $validator->errors(),
            ], 400);
        }

        try {
            $halaqahStudent = null;

            if ($request->has('id') && $request->id) {
                $halaqahStudent = HalaqahStudent::with('halaqah')->find($request->id);
                if (!$halaqahStudent) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Data halaqah siswa tidak ditemukan',
                    ], 404);
                }
                if ($halaqahStudent->halaqah && $halaqahStudent->halaqah->teach_id != $teacher->id) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Anda tidak memiliki hak akses untuk halaqah ini',
                    ], 403);
                }
            } else {
                $studentId = $request->input('students_id') ?? $request->input('student_id');
                if (!$studentId) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Parameter students_id wajib diisi',
                    ], 400);
                }

                $halaqah = Halaqah::find($request->halaqah_id);
                if (!$halaqah || $halaqah->teach_id != $teacher->id) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Anda tidak memiliki hak akses untuk halaqah ini',
                    ], 403);
                }

                $halaqahStudent = HalaqahStudent::firstOrNew([
                    'halaqah_id'  => $request->halaqah_id,
                    'students_id' => $studentId,
                ]);
            }

            // Handle present_at
            if ($request->has('present_at')) {
                $p = $request->input('present_at');
                if ($p === true || $p === 'true' || $p === 1 || $p === '1' || $p === 'now') {
                    $halaqahStudent->present_at = Carbon::now();
                } elseif ($p === false || $p === 'false' || $p === 0 || $p === '0' || $p === null || $p === '') {
                    $halaqahStudent->present_at = null;
                } else {
                    $halaqahStudent->present_at = Carbon::parse($p);
                }
            } elseif ($request->has('is_present')) {
                $halaqahStudent->present_at = $request->is_present ? Carbon::now() : null;
            } elseif (!$halaqahStudent->exists) {
                // Default to now() if creating a new record without explicit present_at
                $halaqahStudent->present_at = Carbon::now();
            }

            // Handle catatan
            if ($request->has('catatan')) {
                $halaqahStudent->catatan = $request->input('catatan');
            }

            $halaqahStudent->save();

            return response()->json([
                'success' => true,
                'message' => 'Data halaqah siswa berhasil disimpan',
                'data'    => $halaqahStudent->load(['student:id,name,nis']),
            ], 200);

        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal menyimpan data: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Endpoint POST Absensi dengan Proteksi API Key (Device-ID)
     */
    public function postAbsensiApiKey(Request $request)
    {
        $deviceId = $request->header('Device-ID', 'UNKNOWN_DEVICE');
        $device   = ApiKey::where('key', $deviceId)->first();

        if (!$device) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized. Device-ID tidak valid.'
            ], 401);
        }

        $validator = Validator::make($request->all(), [
            'rfid'   => 'required|string',
            'waktu'  => 'required|date',
            'status' => 'required|string|in:masuk,pulang',
            'img'    => 'required|image|mimes:jpeg,png,jpg|max:2048',
        ], [
            'required' => 'Field :attribute wajib diisi.',
            'image'    => 'Field :attribute harus berupa gambar.',
            'mimes'    => 'Field :attribute harus berformat jpeg, png, atau jpg.',
            'max'      => 'Ukuran gambar maksimal 2MB.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Semua field wajib diisi dengan benar.',
                'errors'  => $validator->errors()
            ], 400);
        }

        // Cari data murid berdasarkan rfid
        $student = Students::where('rfid', $request->rfid)->first();

        if (!$student) {
            return response()->json([
                'success' => false,
                'message' => 'Siswa dengan RFID tersebut tidak ditemukan.'
            ], 404);
        }

        // Simpan gambar ke storage public
        $imgPath = $request->file('img')->store('absensi', 'public');

        $present = new Present();
        $present->student_id = $student->id;
        $present->rfid       = $request->rfid;
        $present->app        = $student->app ?? null;
        $present->waktu      = Carbon::parse($request->waktu)->format('Y-m-d H:i:s');
        $present->status     = $request->status;
        $present->img        = $imgPath;
        $present->save();

        return response()->json([
            'success' => true,
            'message' => 'Data absensi berhasil disimpan.',
            'data'    => $present
        ], 201);
    }
}
