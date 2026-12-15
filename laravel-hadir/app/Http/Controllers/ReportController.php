<?php

namespace App\Http\Controllers;

use FPDF;

class ReportController extends Controller
{
    public function pdf()
    {
        global $conn;
        require_role(['ADMIN', 'SUPER_ADMIN']);
        extract(report_context());

        $pdf = new FPDF('L', 'mm', 'A4');
        $pdf->SetAutoPageBreak(false);
        $widths = [58, 24, 27, 24, 28, 28, 31, 57];
        $headers = ['Nama karyawan', 'Hari', 'Tanggal', 'Status', 'Masuk', 'Pulang', 'Sumber', 'Keterangan'];
        if (! checkout_enabled()) {
            array_splice($widths, 5, 1);
            array_splice($headers, 5, 1);
            $widths[6] += 28;
        }

        report_header($pdf, $widths, $headers, $period);
        foreach ($reportRows as $r) {
            if ($pdf->GetY() > 183) {
                report_header($pdf, $widths, $headers, $period);
            }
            $values = [$r['nama'], day_name($r['tanggal']), $r['tanggal'], labelStatus($r['status']), $r['jam_masuk'] ?? '-', $r['jam_pulang'] ?? '-', source_label(attendance_source($r)), $r['catatan'] ?? ''];
            if (! checkout_enabled()) {
                array_splice($values, 5, 1);
            }
            foreach ($values as $i => $value) {
                $pdf->Cell($widths[$i], 8, fit_text($pdf, (string) $value, $widths[$i]), 1);
            }
            $pdf->Ln();
        }
        if (! $reportRows) {
            $pdf->Cell(array_sum($widths), 12, 'Belum ada catatan pada periode ini.', 1, 1, 'C');
        }
        $pdf->SetFont('Helvetica', '', 8);
        $pdf->Ln(4);
        $pdf->Cell(0, 5, 'Nama/keterangan panjang disingkat. Unduh CSV untuk teks lengkap. Catatan mesin pada hari libur tetap dicantumkan.', 0, 1);

        return response($pdf->Output('S'), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename=absensi_'.$tahun.'_'.sprintf('%02d', $bulan).'.pdf']);

    }

    public function csv()
    {
        global $conn;
        require_role(['ADMIN', 'SUPER_ADMIN']);
        $data = report_context();

        return response()->streamDownload(function () use ($data) {
            global $conn;
            extract($data);

            // A real UTF-8 CSV, rather than HTML mislabeled as .xls.

            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");

            $headers = ['Nama', 'Hari', 'Tanggal', 'Status', 'Jam masuk'];
            if (checkout_enabled()) {
                $headers[] = 'Jam pulang';
            }
            fputcsv($out, array_merge($headers, ['Sumber', 'Keterangan', 'Hari libur']), ';', '"', '');
            foreach ($reportRows as $r) {
                $values = [$r['nama'], day_name($r['tanggal']), $r['tanggal'], labelStatus($r['status']), $r['jam_masuk']];
                if (checkout_enabled()) {
                    $values[] = $r['jam_pulang'];
                }
                fputcsv($out, array_map('csv_safe', array_merge($values, [source_label(attendance_source($r)), $r['catatan'], isHariLibur($conn, $r['tanggal']) ? 'Ya' : 'Tidak'])), ';', '"', '');
            }
            fclose($out);

        }, 'absensi.csv', ['Content-Type' => 'text/csv; charset=utf-8']);
    }
}
