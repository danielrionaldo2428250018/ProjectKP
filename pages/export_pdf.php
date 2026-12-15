<?php
require_once __DIR__.'/../config/report.php';
require_once __DIR__.'/../config/fpdf.php';
function pdf_text(string $value): string { return iconv('UTF-8','windows-1252//TRANSLIT//IGNORE',$value)?:''; }
$pdf=new FPDF('L','mm','A4');$pdf->SetAutoPageBreak(false);
$checkout=checkout_enabled();
$widths=[58,24,27,24,28];$headers=['Nama karyawan','Hari','Tanggal','Status','Masuk'];
if($checkout){$widths[]=28;$headers[]='Pulang';}
$widths[]=20;$headers[]='Terlambat';
$widths[]=31;$headers[]='Sumber';
$widths[]=37;$headers[]='Keterangan';
if(!$checkout)$widths[count($widths)-1]+=28;
function report_header(FPDF $pdf,array $widths,array $headers,string $period):void{
 $pdf->AddPage();$pdf->SetFont('Helvetica','B',15);$pdf->SetTextColor(25,65,55);$pdf->Cell(0,10,'LAPORAN KEHADIRAN KARYAWAN',0,1);
 $pdf->SetFont('Helvetica','',10);$pdf->Cell(0,7,pdf_text('Mitra Mas Motor | '.$period.' | '.date_default_timezone_get()),0,1);$pdf->Ln(5);
 $pdf->SetFillColor(232,242,237);$pdf->SetFont('Helvetica','B',9);
 foreach($headers as $i=>$heading)$pdf->Cell($widths[$i],9,$heading,1,0,'L',true);
 $pdf->Ln();$pdf->SetFont('Helvetica','',9);$pdf->SetTextColor(35,45,45);
}
function fit_text(FPDF $pdf,string $value,float $width):string{
 $value=pdf_text(preg_replace('/\s+/u',' ',$value));$original=$value;
 while($value!==''&&$pdf->GetStringWidth($value)>$width-4)$value=substr($value,0,-1);
 if($value!==$original){while($value!==''&&$pdf->GetStringWidth($value.'...')>$width-4)$value=substr($value,0,-1);$value.='...';}
 return $value;
}
report_header($pdf,$widths,$headers,$period);
foreach($reportRows as $r){
 if($pdf->GetY()>183)report_header($pdf,$widths,$headers,$period);
 $late=late_status($r['tanggal'],$r['jam_masuk'],$r['status']);
 $values=[$r['nama'],day_name($r['tanggal']),$r['tanggal'],labelStatus($r['status']),$r['jam_masuk']??'-'];
 if($checkout)$values[]=$r['jam_pulang']??'-';
 $values[]=$late['minutes']===null?'-':($late['minutes']===0?'Tepat':$late['minutes'].' mnt');
 $values[]=source_label(attendance_source($r));
 $values[]=$r['catatan']??'';
 foreach($values as $i=>$value)$pdf->Cell($widths[$i],8,fit_text($pdf,(string)$value,$widths[$i]),1);
 $pdf->Ln();
}
if(!$reportRows)$pdf->Cell(array_sum($widths),12,'Belum ada catatan pada periode ini.',1,1,'C');
$pdf->SetFont('Helvetica','',8);$pdf->Ln(4);$pdf->Cell(0,5,'Terlambat dihitung dari jadwal masuk + toleransi; tanda - berarti belum dapat dinilai. Nama/keterangan panjang disingkat; unduh CSV/Excel untuk teks lengkap.',0,1);
$pdf->Output('D','absensi_'.$tahun.'_'.sprintf('%02d',$bulan).'.pdf');
