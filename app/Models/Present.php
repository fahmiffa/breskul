<?php
namespace App\Models;
use Carbon\Carbon;

use Illuminate\Database\Eloquent\Model;

class Present extends Model
{
    protected $hidden = ['created_at', 'updated_at', 'deleted_at', 'waktu'];
    protected $appends = ['time', 'name', 'tipe', 'late_time', 'early_leave'];

    public function gettimeAttribute()
    {
        $date = Carbon::parse($this->waktu)
            ->locale('id');
        return $date->translatedFormat('l, d F Y H:i:s');
    }

    public function getNameAttribute()
    {
        return $this->murid?->name ?? $this->employee?->name ?? '-';
    }

    public function getTipeAttribute()
    {
        return $this->employee_id ? 'Karyawan' : 'Murid';
    }

    private function resolveAttendanceConfig(): ?AttendanceConfig
    {
        if ($this->employee_id) {
            $config = AttendanceConfig::with('times')->where('employee_id', $this->employee_id)->first();
            if (!$config && $this->employee) {
                $config = AttendanceConfig::with('times')->whereNull('employee_id')->where('app', $this->employee->app_id)->first();
            }
            return $config;
        }

        if ($this->student_id) {
            if ($this->murid) {
                return AttendanceConfig::with('times')->whereNull('employee_id')->where('app', $this->murid->app)->where('students', 1)->first();
            }
            return null;
        }

        return AttendanceConfig::with('times')->whereNull('employee_id')->where('app', $this->app)->first();
    }

    private function parseTimeOnDate(Carbon $date, string $timeValue): Carbon
    {
        $timeParts = explode(':', $timeValue);
        $hour = isset($timeParts[0]) ? (int) $timeParts[0] : 0;
        $minute = isset($timeParts[1]) ? (int) $timeParts[1] : 0;
        $second = isset($timeParts[2]) ? (int) $timeParts[2] : 0;

        return Carbon::create($date->year, $date->month, $date->day, $hour, $minute, $second, $date->timezone);
    }

    public function getLateTimeAttribute()
    {
        if (empty($this->status) || strtolower(trim($this->status)) !== 'masuk' || empty($this->waktu)) {
            return null;
        }

        $config = $this->resolveAttendanceConfig();
        if (!$config) {
            return null;
        }

        $waktu = Carbon::parse($this->waktu);
        $dayName = AttendanceConfig::dayNameFromDate($waktu);
        $timeConfig = $config->getTimeForDay($dayName);
        $clockInEndVal = $timeConfig?->clock_in_end ?? $config->clock_in_end;

        if (!$clockInEndVal) {
            return null;
        }

        try {
            $clockInEnd = $this->parseTimeOnDate($waktu, $clockInEndVal);

            if ($waktu->greaterThan($clockInEnd)) {
                $diffInMinutes = (int) $clockInEnd->diffInMinutes($waktu);
                if ($diffInMinutes >= 60) {
                    $hours = floor($diffInMinutes / 60);
                    $minutes = $diffInMinutes % 60;
                    return $minutes > 0 ? "Telat {$hours} jam {$minutes} mnt" : "Telat {$hours} jam";
                }
                return $diffInMinutes > 0 ? "Telat {$diffInMinutes} mnt" : null;
            }
        } catch (\Exception $e) {
            return null;
        }

        return null;
    }

    /**
     * Label pulang lebih awal jika status pulang dan waktu kurang dari clock_out_start pada AttendanceConfigTime.
     */
    public function getEarlyLeaveAttribute()
    {
        if (empty($this->status) || strtolower(trim($this->status)) !== 'pulang' || empty($this->waktu)) {
            return null;
        }

        $config = $this->resolveAttendanceConfig();
        if (!$config) {
            return null;
        }

        $waktu = Carbon::parse($this->waktu);
        $dayName = AttendanceConfig::dayNameFromDate($waktu);
        $timeConfig = $config->getTimeForDay($dayName);
        $clockOutStartVal = $timeConfig?->clock_out_start ?? ($config->times->isEmpty() ? $config->clock_out_start : null);

        if (!$clockOutStartVal) {
            return null;
        }

        try {
            $clockOutStart = $this->parseTimeOnDate($waktu, $clockOutStartVal);

            if ($waktu->lessThan($clockOutStart)) {
                return 'Pulang lebih awal';
            }
        } catch (\Exception $e) {
            return null;
        }

        return null;
    }

    public function murid()
    {
        return $this->belongsTo(Students::class, 'student_id');
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }
}
