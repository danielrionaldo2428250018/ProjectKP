<?php
require __DIR__.'/../domain_bootstrap.php';
if(PHP_SAPI!=='cli')exit;

if(!str_ends_with((string)setting('DB_NAME'),'_test'))throw new RuntimeException('Test database only.');
$passed=0;
function ok($v,$s){global $passed;if(!$v)throw new RuntimeException('FAIL '.$s);$passed++;echo "PASS $s\n";}
function reject($fn,$label){try{$fn();}catch(InvalidArgumentException $e){ok(true,$label);return;}ok(false,$label);}
ok(latest_payday(25,8,new DateTimeImmutable('2026-09-25'))==='2026-08-25','Payday within current year');
ok(latest_payday(25,12,new DateTimeImmutable('2027-01-10'))==='2026-12-25','January crosses year correctly');
ok(latest_payday(25,9,new DateTimeImmutable('2026-09-10'))==='2025-09-25','Future month/day resolves to previous year');
ok(latest_payday(25,9,new DateTimeImmutable('2026-09-25'))==='2026-09-25','Today is a valid payday');
ok(latest_payday(29,2,new DateTimeImmutable('2026-09-25'))==='2024-02-29','February 29 uses most recent valid leap year');
ok(latest_payday(29,2,new DateTimeImmutable('2103-09-25'))==='2096-02-29','Non-leap century handled');
foreach([[31,2],[31,4],[0,1],[1,13]]as[$d,$m])reject(fn()=>latest_payday($d,$m,new DateTimeImmutable()),'Invalid day/month rejected');
ok(payroll_amount('Rp3.000.000')===3000000,'Rupiah input parsed');
foreach(['0','-20','1e6','3,000,000','1.2','1000000000000']as$a)reject(fn()=>payroll_amount($a),'Invalid amount rejected');
$records=[];foreach(['2026-08-25','2026-08-26','2026-08-27','2026-08-28','2026-08-31','2026-09-01','2026-09-02','2026-09-03','2026-09-04','2026-09-05','2026-09-07','2026-09-08','2026-09-10']as$d)$records[]=['tanggal'=>$d,'status'=>'HADIR'];
$r=payroll_calculation(3000000,'2026-08-25','2026-09-10',$records,[]);
ok($r['total']===1283870&&$r['counted_days']===13,'Exact user example matches floor daily rates');
ok($r['months'][0]['rate']===96774&&$r['months'][1]['rate']===100000,'Each month has its own calendar divisor');
$records[]=['tanggal'=>'2026-09-05','status'=>'HADIR'];
$holidays=[['tanggal'=>'2026-09-05','status'=>'libur','payroll_paid'=>1,'payroll_approved_by'=>1],['tanggal'=>'2026-09-06','status'=>'libur','payroll_paid'=>0,'payroll_approved_by'=>null]];
$r=payroll_calculation(3000000,'2026-08-25','2026-09-10',$records,$holidays);
ok($r['total']===1283870&&$r['holiday_days']===1&&$r['overlap_days']===1,'Hadir and paid holiday on same day counted once');
ok($r['counted_days']===13,'Duplicate attendance and ordinary Sunday add no days');
$holidays[1]['payroll_paid']=1;$holidays[1]['payroll_approved_by']=1;
$r=payroll_calculation(3000000,'2026-08-25','2026-09-10',$records,$holidays);ok($r['total']===1383870,'Explicitly paid Sunday adds one day');
$r=payroll_calculation(2900000,'2024-02-28','2024-03-01',[['tanggal'=>'2024-02-29','status'=>'HADIR']],[]);ok($r['months'][0]['calendar_days']===29&&$r['total']===100000,'Leap February divisor');
$r=payroll_calculation(2800000,'2025-02-28','2025-02-28',[['tanggal'=>'2025-02-28','status'=>'HADIR']],[]);ok($r['total']===100000,'Non-leap February divisor and inclusive single day');
$r=payroll_calculation(3000000,'2026-09-01','2026-09-03',[['tanggal'=>'2026-09-01','status'=>'IZIN'],['tanggal'=>'2026-09-02','status'=>'SAKIT'],['tanggal'=>'2026-09-03','status'=>'ALPA']],[]);ok($r['total']===0,'Izin sakit and alpa not attendance days');
$r=payroll_calculation(3000000,'2026-09-01','2026-09-03',[['tanggal'=>'2026-09-01','status'=>'HADIR'],['tanggal'=>'2026-09-03','status'=>'HADIR']],[],['employment_start'=>'2026-09-02']);ok($r['total']===100000,'Employment start respected');
$_SESSION=['payroll_estimate'=>['user_id'=>1,'expires_at'=>time()+10,'to'=>date('Y-m-d')]];ok(payroll_session_result(2)===null,'Session owner enforced');
$_SESSION=['payroll_estimate'=>['user_id'=>1,'expires_at'=>time()-1,'to'=>date('Y-m-d')]];ok(payroll_session_result(1)===null,'Expired result removed');
$_SESSION=['payroll_estimate'=>['user_id'=>1,'expires_at'=>time()+10,'to'=>date('Y-m-d',time()-86400)]];ok(payroll_session_result(1)===null,'Yesterday result not reused');
ok(str_contains(payroll_explanation(null),'Kalkulator Gaji'),'No result directs employee to calculator');
echo "$passed pengujian kalkulator lulus.\n";
