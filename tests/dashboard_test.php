<?php
declare(strict_types=1);
require dirname(__DIR__).'/lib/booking.php';require dirname(__DIR__).'/lib/dashboard.php';
final class ChartPDO extends PDO {
 public array $calls=[];
 public function __construct(){}
 public function prepare(string $query,array $options=[]):PDOStatement|false{return new ChartStatement($this,$query);}
}
final class ChartStatement extends PDOStatement {
 public function __construct(private ChartPDO $db,private string $sql){}
 public function execute(?array $params=null):bool{$this->db->calls[]=[$this->sql,$params];return true;}
 public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array {
  if(str_contains($this->sql,'GROUP BY status'))return [['status'=>'available','total'=>'3'],['status'=>'occupied','total'=>'1']];
  $month=(new DateTimeImmutable('first day of this month'))->format('Y-m');
  return str_contains($this->sql,'SUM(p.amount)')?[['month'=>$month,'revenue'=>'42.50']]:[['month'=>$month,'bookings'=>'2']];
 }
}
$admin=['id'=>1,'role'=>'admin','hotel_id'=>0];$manager=['id'=>2,'role'=>'manager','hotel_id'=>12];
$db=new ChartPDO();$charts=wbDashboardCharts($db,$admin);
if(count($charts['monthly'])!==6||$charts['monthly'][0]['bookings']!==0||$charts['monthly'][5]['bookings']!==2||$charts['monthly'][5]['revenue']!==42.5)throw new RuntimeException('Zero fill or numeric conversion failed');
if(count($charts['room_status'])!==5||$charts['room_status'][0]['total']!==3||$charts['room_status'][1]['total']!==0)throw new RuntimeException('Room buckets failed');
foreach($db->calls as [$sql,$params])if(str_contains($sql,'hotel_id=?'))throw new RuntimeException('Admin unexpectedly scoped');
$db=new ChartPDO();wbDashboardCharts($db,$manager);foreach($db->calls as [$sql,$params])if(!str_contains($sql,'hotel_id=?')||end($params)!==12)throw new RuntimeException('Manager scope failed');
try{wbDashboardCharts(new ChartPDO(),['id'=>3,'role'=>'user','hotel_id'=>0]);throw new RuntimeException('Customer accepted');}catch(WbDomainError $e){if($e->http!==403)throw $e;}
echo "Dashboard chart regression checks passed".PHP_EOL;
