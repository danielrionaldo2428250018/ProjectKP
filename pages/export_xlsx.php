<?php
require_once __DIR__.'/../config/report.php';

function xlsx_escape(string $value): string {
    $value=preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u','',$value) ?? '';
    return htmlspecialchars($value,ENT_QUOTES|ENT_XML1,'UTF-8');
}
function xlsx_column(int $index): string { $name=''; while($index>0){$index--;$name=chr(65+$index%26).$name;$index=intdiv($index,26);} return $name; }
function xlsx_text(string $ref,string $value,int $style): string {
    return '<c r="'.$ref.'" s="'.$style.'" t="inlineStr"><is><t xml:space="preserve">'.xlsx_escape($value).'</t></is></c>';
}
function xlsx_number(string $ref,int $value,int $style): string { return '<c r="'.$ref.'" s="'.$style.'"><v>'.$value.'</v></c>'; }

$columns=[['key'=>'nama','label'=>'Nama karyawan','width'=>30],['key'=>'hari','label'=>'Hari','width'=>11],['key'=>'tanggal','label'=>'Tanggal','width'=>12],['key'=>'status','label'=>'Status','width'=>12],['key'=>'masuk','label'=>'Jam masuk','width'=>11]];
if(checkout_enabled())$columns[]=['key'=>'pulang','label'=>'Jam pulang','width'=>11];
$columns[]=['key'=>'late','label'=>'Terlambat (menit)','width'=>13];
$columns[]=['key'=>'sumber','label'=>'Sumber','width'=>18];
$columns[]=['key'=>'catatan','label'=>'Keterangan','width'=>44,'wrap'=>true];
$columns[]=['key'=>'libur','label'=>'Hari libur','width'=>10];
$columnCount=count($columns);
$lastCol=xlsx_column($columnCount);
$rows=[];
foreach($reportRows as $r){
    $late=late_status($r['tanggal'],$r['jam_masuk'],$r['status']);
    $row=['nama'=>$r['nama'],'hari'=>day_name($r['tanggal']),'tanggal'=>$r['tanggal'],'status'=>labelStatus($r['status']),'masuk'=>$r['jam_masuk']??'','late'=>$late['minutes']===null?'':(string)$late['minutes'],'sumber'=>source_label(attendance_source($r)),'catatan'=>$r['catatan']??'','libur'=>isHariLibur($conn,$r['tanggal'])?'Ya':'Tidak'];
    if(checkout_enabled())$row['pulang']=$r['jam_pulang']??'';
    $rows[]=$row;
}
$title='LAPORAN KEHADIRAN KARYAWAN';
$subtitle='Mitra Mas Motor · '.$period.' · dicetak '.date('d-m-Y H:i').' WIB';
$baseName='absensi_'.$tahun.'_'.sprintf('%02d',$bulan);

if(!class_exists('ZipArchive')){
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename="'.$baseName.'.xls"');
    header('Cache-Control: no-store');
    echo '<html><head><meta charset="utf-8"><style>body{font-family:Calibri,Arial,sans-serif;font-size:11px}table{border-collapse:collapse}th{background:#123e38;color:#fff;border:1px solid #cdd8d3;padding:7px;text-align:left}td{border:1px solid #d9e2de;padding:6px}tr:nth-child(even) td{background:#f2f7f4}h1{font-size:16px;color:#123e38;margin:0 0 4px}p{color:#5d6863;margin:0 0 14px}</style></head><body><h1>'.$title.'</h1><p>'.$subtitle.'</p><table><thead><tr>';
    foreach($columns as $c)echo '<th>'.e($c['label']).'</th>';
    echo '</tr></thead><tbody>';
    if(!$rows)echo '<tr><td colspan="'.$columnCount.'">Belum ada catatan pada periode ini.</td></tr>';
    foreach($rows as $row){ echo '<tr>'; foreach($columns as $c)echo '<td>'.e($row[$c['key']]).'</td>'; echo '</tr>'; }
    echo '</tbody></table><p style="margin-top:12px">Keterlambatan dihitung dari jadwal masuk kerja + toleransi.</p></body></html>';
    exit;
}

$headerRow=4;$firstDataRow=5;$lastRow=$rows?$headerRow+count($rows):$firstDataRow;
$sheetData='';
$sheetData.='<row r="1" ht="27" customHeight="1">'.xlsx_text('A1',$title,6).'</row>';
$sheetData.='<row r="2" ht="19" customHeight="1">'.xlsx_text('A2',$subtitle,7).'</row>';
$sheetData.='<row r="3" ht="7" customHeight="1"/>';
$sheetData.='<row r="'.$headerRow.'" ht="30" customHeight="1">';
$col=1;foreach($columns as $c){$sheetData.=xlsx_text(xlsx_column($col).$headerRow,$c['label'],1);$col++;}
$sheetData.='</row>';
if(!$rows){
    $sheetData.='<row r="'.$firstDataRow.'">'.xlsx_text('A'.$firstDataRow,'Belum ada catatan pada periode ini.',2).'</row>';
}else{
    $rowNumber=$firstDataRow;
    foreach($rows as $row){
        $alt=$rowNumber%2===0;$textStyle=$alt?4:2;$wrapStyle=$alt?5:3;
        $sheetData.='<row r="'.$rowNumber.'">';
        $col=1;
        foreach($columns as $c){
            $ref=xlsx_column($col).$rowNumber;$value=$row[$c['key']];
            if($c['key']==='late'){
                $sheetData.=$value===''?'<c r="'.$ref.'" s="'.$textStyle.'"/>':xlsx_number($ref,(int)$value,8);
            }else{
                $sheetData.=xlsx_text($ref,$value,!empty($c['wrap'])?$wrapStyle:$textStyle);
            }
            $col++;
        }
        $sheetData.='</row>';
        $rowNumber++;
    }
}
$footerRow=$lastRow+2;
$sheetData.='<row r="'.$footerRow.'">'.xlsx_text('A'.$footerRow,'Keterlambatan dihitung dari jam masuk kerja + toleransi. Tanda kosong berarti jadwal belum diatur atau bukan status Hadir.',7).'</row>';

$colsXml='';$col=1;foreach($columns as $c){$colsXml.='<col min="'.$col.'" max="'.$col.'" width="'.$c['width'].'" customWidth="1"/>';$col++;}
$sheet='<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
    .'<dimension ref="A1:'.$lastCol.$footerRow.'"/>'
    .'<sheetViews><sheetView showGridLines="0" tabSelected="1" workbookViewId="0"><pane ySplit="'.$headerRow.'" topLeftCell="A'.$firstDataRow.'" activePane="bottomLeft" state="frozen"/><selection pane="bottomLeft" activeCell="A'.$firstDataRow.'" sqref="A'.$firstDataRow.'"/></sheetView></sheetViews>'
    .'<sheetFormatPr defaultRowHeight="18"/>'
    .'<cols>'.$colsXml.'</cols>'
    .'<sheetData>'.$sheetData.'</sheetData>'
    .'<autoFilter ref="A'.$headerRow.':'.$lastCol.$lastRow.'"/>'
    .'<mergeCells count="2"><mergeCell ref="A1:'.$lastCol.'1"/><mergeCell ref="A2:'.$lastCol.'2"/></mergeCells>'
    .'<pageMargins left="0.4" right="0.4" top="0.5" bottom="0.5" header="0.3" footer="0.3"/>'
    .'</worksheet>';

$styles='<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
<fonts count="4">
<font><sz val="11"/><name val="Calibri"/></font>
<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>
<font><b/><sz val="16"/><color rgb="FF123E38"/><name val="Calibri"/></font>
<font><sz val="10"/><color rgb="FF5D6863"/><name val="Calibri"/></font>
</fonts>
<fills count="4">
<fill><patternFill patternType="none"/></fill>
<fill><patternFill patternType="gray125"/></fill>
<fill><patternFill patternType="solid"><fgColor rgb="FF123E38"/><bgColor indexed="64"/></patternFill></fill>
<fill><patternFill patternType="solid"><fgColor rgb="FFF2F7F4"/><bgColor indexed="64"/></patternFill></fill>
</fills>
<borders count="2">
<border><left/><right/><top/><bottom/><diagonal/></border>
<border><left style="thin"><color rgb="FFD9E2DE"/></left><right style="thin"><color rgb="FFD9E2DE"/></right><top style="thin"><color rgb="FFD9E2DE"/></top><bottom style="thin"><color rgb="FFD9E2DE"/></bottom><diagonal/></border>
</borders>
<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>
<cellXfs count="9">
<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>
<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>
<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment vertical="top"/></xf>
<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf>
<xf numFmtId="0" fontId="0" fillId="3" borderId="1" xfId="0" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="top"/></xf>
<xf numFmtId="0" fontId="0" fillId="3" borderId="1" xfId="0" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf>
<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment vertical="center"/></xf>
<xf numFmtId="0" fontId="3" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>
<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="top"/></xf>
</cellXfs>
<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>
</styleSheet>';

$contentTypes='<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>';
$rootRels='<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>';
$workbook='<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Absensi" sheetId="1" r:id="rId1"/></sheets></workbook>';
$workbookRels='<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>';

$temporary=tempnam(sys_get_temp_dir(),'hadir_xlsx_');
if($temporary===false){http_response_code(500);exit('Berkas Excel tidak dapat dibuat. Periksa folder sementara PHP.');}
$zip=new ZipArchive();
if($zip->open($temporary,ZipArchive::CREATE|ZipArchive::OVERWRITE)!==true){
    if(is_file($temporary))unlink($temporary);
    http_response_code(500);exit('Berkas Excel tidak dapat dibuat. Periksa izin folder sementara PHP.');
}
$zip->addFromString('[Content_Types].xml',$contentTypes);
$zip->addFromString('_rels/.rels',$rootRels);
$zip->addFromString('xl/workbook.xml',$workbook);
$zip->addFromString('xl/_rels/workbook.xml.rels',$workbookRels);
$zip->addFromString('xl/styles.xml',$styles);
$zip->addFromString('xl/worksheets/sheet1.xml',$sheet);
$zip->close();

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="'.$baseName.'.xlsx"');
header('Content-Length: '.filesize($temporary));
header('Cache-Control: no-store');
readfile($temporary);
unlink($temporary);
