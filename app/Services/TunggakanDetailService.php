<?php

namespace App\Services;

use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use App\Models\Students;

/**
 * Membaca file tunggakan (ods/xlsx/xls) lalu menghasilkan sheet "Detail Tunggakan":
 * satu baris per (santri, jenis pembayaran, rincian) yang nominalnya > 0.
 *
 * Aturan:
 *  - Hanya sel berisi ANGKA > 0 yang dihitung sebagai tunggakan.
 *    Sel teks (mis. "sdh punya", "takhossus", "gratis") diabaikan.
 *  - Kolom pembayaran = semua kolom dari kolom SPP pertama (mis. SPP9-25)
 *    sampai sebelum kolom "TunggakanNon-SPP".
 */
class TunggakanDetailService
{
    public const HEADERS = ['Nama', 'L/P', 'Status', 'Jenis Pembayaran', 'Rincian / Periode', 'Nominal', 'Status Pembayaran'];

    /** Jumlah baris yang dilewati karena nama siswa tidak ditemukan di database. */
    public int $lastSkippedCount = 0;

    /** Nama kolom identitas di file sumber (dibandingkan tanpa beda huruf besar/kecil). */
    protected array $identityColumns = [
        'nama'   => ['nama di pondok', 'nama'],
        'status' => ['keaktifab di pondok', 'keaktifan di pondok', 'keaktifan'],
        'gender' => ['l/p', 'jk', 'jenis kelamin'],
    ];

    /** Kolom non-SPP yang namanya dipetakan ke jenis pembayaran yang lebih rapi. */
    protected array $jenisMap = [
        'kartu absensi'               => 'Kartu Absensi',
        'ldks/rihlah 2026'            => 'LDKS/Rihlah',
        'dftrulang26'                 => 'Daftar Ulang 2026',
        'ujian paket kesetaraan 2026' => 'Ujian Paket Kesetaraan',
        'dftrmasuk 2026'              => 'Daftar Masuk 2026',
        'dftrmasuk 2027'              => 'Daftar Masuk 2027',
        'kompensasi tdk ngabdi'       => 'Kompensasi Tdk Ngabdi',
    ];

    /**
     * @return array<int, array{0:string,1:?string,2:?string,3:string,4:string,5:float}>
     */
    public function extract(string $path, bool $includeLunas = false): array
    {
        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(true);
        $spreadsheet = $reader->load($path);

        // Pakai sheet pertama; kalau ada sheet yang memuat kolom "Nama Di Pondok", pilih itu.
        $sheet = $spreadsheet->getSheet(0);
        foreach ($spreadsheet->getWorksheetIterator() as $ws) {
            $headerProbe = array_map(
                fn ($h) => $this->normalizeHeader($h),
                $ws->rangeToArray('A1:' . $ws->getHighestColumn() . '1', null, true, false)[0] ?? []
            );
            if ($this->findColumn($headerProbe, $this->identityColumns['nama']) !== null) {
                $sheet = $ws;
                break;
            }
        }

        $rows = $sheet->toArray(null, true, true, false);
        if (count($rows) < 2) {
            throw new InvalidArgumentException('File kosong atau hanya berisi header.');
        }

        $header = array_map(fn ($h) => $this->normalizeHeader($h), $rows[0]);

        $colNama   = $this->findColumn($header, $this->identityColumns['nama']);
        $colStatus = $this->findColumn($header, $this->identityColumns['status']);
        $colGender = $this->findColumn($header, $this->identityColumns['gender']);

        if ($colNama === null) {
            throw new InvalidArgumentException('Kolom "Nama Di Pondok" tidak ditemukan di baris pertama.');
        }

        // Tentukan rentang kolom pembayaran.
        $firstSpp = null;
        foreach ($header as $i => $h) {
            if ($this->isSppColumn($h)) {
                $firstSpp = $i;
                break;
            }
        }
        if ($firstSpp === null) {
            throw new InvalidArgumentException('Kolom SPP (mis. "SPP9-25") tidak ditemukan.');
        }

        $endCol = null;
        foreach ($header as $i => $h) {
            if ($i > $firstSpp && in_array(mb_strtolower($h), ['tunggakannon-spp', 'tunggakan non-spp'], true)) {
                $endCol = $i;
                break;
            }
        }
        if ($endCol === null) {
            throw new InvalidArgumentException('Kolom "TunggakanNon-SPP" tidak ditemukan sebagai penutup kolom pembayaran.');
        }

        $result = [];
        $total = count($rows);
        for ($r = 1; $r < $total; $r++) {
            $row  = $rows[$r];
            $nama = $this->clean($row[$colNama] ?? null);
            if ($nama === null) {
                continue;
            }

            $status = $colStatus !== null ? $this->clean($row[$colStatus] ?? null) : null;
            $gender = $colGender !== null ? $this->clean($row[$colGender] ?? null) : null;
            $adaTunggakan = false;

            for ($c = $firstSpp; $c < $endCol; $c++) {
                $nominal = $this->toNumber($row[$c] ?? null);
                if ($nominal === null || $nominal <= 0) {
                    continue;
                }

                $label = $header[$c] !== '' ? $header[$c] : 'Kolom ' . Coordinate::stringFromColumnIndex($c + 1);
                $result[] = [$nama, $gender, $status, $this->jenisFor($label), $label, $nominal, 'belum'];
                $adaTunggakan = true;
            }

            // Santri tanpa satu pun tunggakan dianggap lunas (satu baris per santri).
            if ($includeLunas && ! $adaTunggakan) {
                $result[] = [$nama, $gender, $status, null, null, 0.0, 'lunas'];
            }
        }

        // Urutkan: Nama, lalu Jenis Pembayaran (urutan kolom asli dipertahankan untuk rincian).
        $idx = 0;
        foreach ($result as &$x) {
            $x[] = $idx++;
        }
        unset($x);
        usort($result, function ($a, $b) {
            return [mb_strtolower($a[0]), mb_strtolower((string) $a[3]), $a[7]]
            <=> [mb_strtolower($b[0]), mb_strtolower((string) $b[3]), $b[7]];
        });

        return array_map(fn ($x) => array_slice($x, 0, 7), $result);
    }

  
    public function toArray(string $path, ?int $appId = null, bool $includeLunas = false): array
    {
        $query = Students::query()->select('id', 'name')->orderBy('id');
        if ($appId !== null) {
            $query->where('app', $appId);
        }

        // Peta: nama (huruf kecil, spasi dirapikan) => id santri.
        // Kalau ada nama kembar, id terkecil yang dipakai.
        $map = [];
        foreach ($query->get() as $s) {
            $key = mb_strtolower(trim(preg_replace('/\s+/', ' ', (string) $s->name)));
            if (! isset($map[$key])) {
                $map[$key] = $s->id;
            }
        }

        $result = [];
        $skipped = 0;

        foreach ($this->extract($path, $includeLunas) as $r) {
            $key = mb_strtolower(trim(preg_replace('/\s+/', ' ', $r[0])));
            $studentId = $map[$key] ?? null;

            if ($studentId === null) {
                $skipped++;
                continue; // nama tidak ada di database, lewati
            }

            $result[] = [
                'student_id' => $studentId,
                'nama'       => $r[0],
                'type'       => $r[3],
                'keterangan' => $r[4],
                'nominal'    => (int) round($r[5]),
                'status'     => $r[6] === 'belum' ? 0 : 1,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        $this->lastSkippedCount = $skipped;

        return $result;
    }

    public function buildSpreadsheet(array $rows): Spreadsheet
    {
        $spreadsheet = new Spreadsheet();
        $ws = $spreadsheet->getActiveSheet();
        $ws->setTitle('Detail Tunggakan');

        $ws->fromArray(self::HEADERS, null, 'A1');
        if ($rows) {
            $ws->fromArray($rows, null, 'A2');
        }

        $lastRow = max(count($rows) + 1, 1);
        $range   = 'A1:F' . $lastRow;

        $ws->getStyle('A1:F1')->applyFromArray([
            'font'      => ['bold' => true],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'D9D9D9']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $ws->getStyle($range)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $ws->getStyle('F2:F' . $lastRow)->getNumberFormat()->setFormatCode('#,##0');

        foreach (['A' => 30, 'B' => 6, 'C' => 18, 'D' => 26, 'E' => 46, 'F' => 14] as $col => $w) {
            $ws->getColumnDimension($col)->setWidth($w);
        }
        $ws->freezePane('B2');
        $ws->setAutoFilter($range);

        return $spreadsheet;
    }

    // ---------------------------------------------------------------- helpers

    protected function findColumn(array $header, array $candidates): ?int
    {
        foreach ($header as $i => $h) {
            if (in_array(mb_strtolower(trim((string) $h)), $candidates, true)) {
                return $i;
            }
        }
        return null;
    }

    protected function isSppColumn(string $h): bool
    {
        return (bool) preg_match('/^SPP\s?\d{1,2}-\d{2,4}$/i', $h);
    }

    protected function jenisFor(string $header): string
    {
        if ($this->isSppColumn($header)) {
            return 'SPP';
        }
        if (stripos($header, 'Kitab') === 0) {
            return 'Kitab';
        }
        return $this->jenisMap[mb_strtolower($header)] ?? $header;
    }

    /**
     * Header di file sering berisi baris baru (mis. "Tunggakan\nNon-SPP", "SPP\n9-25")
     * karena teks dipecah agar kolom sempit. Baris baru dibuang supaya menjadi
     * "TunggakanNon-SPP" / "SPP9-25"; sisa spasi dirapikan.
     */
    protected function normalizeHeader($h): string
    {
        $s = str_replace(["\r\n", "\n", "\r"], '', (string) $h);
        return trim(preg_replace('/\s+/u', ' ', $s));
    }

    protected function clean($v): ?string
    {
        if ($v === null) {
            return null;
        }
        $s = trim(preg_replace('/\s+/', ' ', (string) $v));
        return $s === '' ? null : $s;
    }

    /** Hanya nilai yang murni angka (int/float atau string angka) yang dianggap nominal. */
    protected function toNumber($v): ?float
    {
        if (is_int($v) || is_float($v)) {
            return (float) $v;
        }
        if (is_string($v)) {
            $s = trim($v);
            if ($s !== '' && is_numeric($s)) {
                return (float) $s;
            }
        }
        return null;
    }
}
