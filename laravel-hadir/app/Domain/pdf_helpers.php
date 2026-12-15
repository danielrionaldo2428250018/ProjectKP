<?php
function pdf_text(string $value): string { return iconv('UTF-8','windows-1252//TRANSLIT//IGNORE',$value)?:''; }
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