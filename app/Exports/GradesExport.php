<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class GradesExport implements FromCollection, WithHeadings, WithMapping, WithStyles, WithTitle, WithEvents, WithColumnWidths
{
    protected $attempts;
    protected $course;
    protected $exam;

    /**
     * Row counter for the "No" column. Kept as an instance property (instead of a
     * static) so that every export starts again from 1.
     */
    private int $no = 0;

    public function __construct($attempts, $course, $exam = null)
    {
        $this->attempts = $attempts;
        $this->course = $course;
        $this->exam = $exam;
    }

    public function collection()
    {
        $this->no = 0;

        return $this->attempts;
    }

    public function headings(): array
    {
        return [
            'No',
            'Nama ' . (auth()->user()?->getStudentLabel() ?? 'Siswa'),
            'Email',
            'Kelas',
            'Ujian',
            'Tanggal',
            'Waktu Pengerjaan (menit)',
            'Nilai (%)',
            'Poin Diperoleh',
            'Total Poin',
            'Status',
            'Keterangan',
            // Kolom baru WAJIB di-append di belakang agar indeks lama
            // ($row[7] = Nilai, headings[1] = Nama) tidak bergeser.
            'Jurusan',
            'Percobaan Ke-',
        ];
    }

    public function map($attempt): array
    {
        $this->no++;

        $studentName = $attempt->is_guest
            ? ($attempt->guest_name ?? 'Tamu')
            : optional($attempt->user)->name;

        $studentEmail = $attempt->is_guest
            ? ($attempt->guest_email ?? '-')
            : optional($attempt->user)->email;

        $className = $attempt->is_guest
            ? '-'
            : optional(optional($attempt->user)->schoolClass)->name ?? '-';

        // Jurusan berasal dari kelas (atribut kelas, bukan siswa). Guest selalu '-'.
        $majorName = $attempt->is_guest
            ? '-'
            : (optional(optional($attempt->user)->schoolClass)->major ?: '-');

        // attempts_counted diisi oleh ReportController::gradeExportBestAttempts() (C2).
        // Baris unattempted bukan percobaan -> '-'; fallback 1 untuk attempt nyata
        // yang datang dari jalur lain tanpa atribut dinamis tersebut.
        $attemptsCounted = $attempt->status === 'unattempted'
            ? '-'
            : (int) ($attempt->attempts_counted ?? 1);

        return [
            $this->no,
            $studentName ?? 'Tidak diketahui',
            $studentEmail ?? '-',
            $className,
            optional($attempt->exam)->title,
            $attempt->submitted_at ? $attempt->submitted_at->format('d/m/Y H:i') : '-',
            $attempt->time_spent ? round($attempt->time_spent / 60, 2) : '-',
            $attempt->score !== null ? number_format($attempt->score, 2) : '-',
            $attempt->total_points_earned ? number_format($attempt->total_points_earned, 2) : '-',
            $attempt->total_points_possible ? number_format($attempt->total_points_possible, 2) : '-',
            $attempt->status === 'graded' ? 'Selesai' : ($attempt->status === 'unattempted' ? 'Belum Mengerjakan' : 'Belum Dinilai'),
            $attempt->passed === true ? 'LULUS' : ($attempt->passed === false ? 'TIDAK LULUS' : '-'),
            $majorName,
            $attemptsCounted,
        ];
    }

    public function styles(Worksheet $sheet)
    {
        return [
            1 => [
                'font' => ['bold' => true],
                'fill' => [
                    'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                    'startColor' => ['rgb' => 'E2E8F0']
                ],
            ],
        ];
    }

    /**
     * Lebar kolom eksplisit. Sengaja tidak memakai ShouldAutoSize: pengukuran
     * tiap sel mahal untuk ribuan baris dan lebar AUTO tidak stabil antar Excel.
     */
    public function columnWidths(): array
    {
        return [
            'A' => 6,   // No
            'B' => 30,  // Nama
            'C' => 30,  // Email
            'D' => 18,  // Kelas
            'E' => 40,  // Ujian
            'F' => 18,  // Tanggal
            'G' => 22,  // Waktu
            'H' => 11,  // Nilai
            'I' => 15,  // Poin diperoleh
            'J' => 12,  // Total poin
            'K' => 16,  // Status
            'L' => 16,  // Keterangan
            'M' => 24,  // Jurusan
            'N' => 14,  // Percobaan ke-
        ];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();

                $highestRow = max(1, $sheet->getHighestRow());
                $highestColumn = $sheet->getHighestColumn();

                // AutoFilter mencakup header + seluruh baris data.
                // Bila hanya header (getHighestRow() < 2), range tetap valid: A1:N1.
                $sheet->setAutoFilter("A1:{$highestColumn}{$highestRow}");

                // Header tetap terlihat saat scroll.
                $sheet->freezePane('A2');
            },
        ];
    }

    public function title(): string
    {
        return $this->exam ? substr($this->exam->title, 0, 31) : substr($this->course->title, 0, 31);
    }
}
