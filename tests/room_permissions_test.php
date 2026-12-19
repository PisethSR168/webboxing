<?php
declare(strict_types=1);
// No database connection: exercise the real room service against in-memory PDO stand-ins.
require dirname(__DIR__).'/lib/booking.php';
require dirname(__DIR__).'/lib/room_management.php';
final class RoomTestPDO extends PDO {
    public array $rooms; public array $guests=[]; private ?array $snapshot=null;
    public function __construct(){ $this->rooms=[1=>['id'=>1,'hotel_id'=>10,'status'=>'available','image'=>null,'capacity'=>3],2=>['id'=>2,'hotel_id'=>20,'status'=>'available','image'=>null,'capacity'=>2]]; }
    public function prepare(string $query,array $options=[]):PDOStatement|false{return new RoomTestStatement($this,$query);}
    public function beginTransaction():bool{$this->snapshot=$this->rooms;return true;}
    public function commit():bool{$this->snapshot=null;return true;}
    public function rollBack():bool{if($this->snapshot!==null)$this->rooms=$this->snapshot;$this->snapshot=null;return true;}
    public function inTransaction():bool{return $this->snapshot!==null;}
}
final class RoomTestStatement extends PDOStatement {
    private array $params=[];
    public function __construct(private RoomTestPDO $db,private string $sql){}
    public function execute(?array $params=null):bool{
        $this->params=$params??[];
        if(str_starts_with($this->sql,'UPDATE rooms SET')){
            $id=(int)$this->params[0];$this->db->rooms[$id]['image']=null;
            if(str_contains($this->sql,"status='inactive'"))$this->db->rooms[$id]['status']='inactive';
        }
        return true;
    }
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed{return $this->db->rooms[(int)($this->params[0]??0)]??false;}
    public function fetchColumn(int $column=0):mixed{
        if(str_contains($this->sql,'MAX(adults+children)'))return $this->db->guests[(int)$this->params[0]]??0;
        if(str_contains($this->sql,'COUNT(*)'))return 0;
        return false;
    }
}
$count=0;
function expectRoom(bool $value):void{global $count;++$count;if(!$value)throw new RuntimeException('Assertion '.$count.' failed');}
function deniedRoom(callable $work,int $status):void{try{$work();}catch(WbDomainError $error){expectRoom($error->http===$status);return;}throw new RuntimeException('Expected rejection '.$status);}
$db=new RoomTestPDO();$manager=['id'=>10,'role'=>'manager','hotel_id'=>10];$staff=['id'=>11,'role'=>'staff','hotel_id'=>10];$customer=['id'=>12,'role'=>'user','hotel_id'=>10];$admin=['id'=>13,'role'=>'admin','hotel_id'=>0];
expectRoom(wbRoomScoped($db,1,$manager)['id']===1);
expectRoom(wbRoomScoped($db,1,$staff)['id']===1);
expectRoom(wbRoomScoped($db,2,$admin)['id']===2);
deniedRoom(fn()=>wbRoomScoped($db,2,$manager),403);
deniedRoom(fn()=>wbRoomScoped($db,2,$staff),403);
deniedRoom(fn()=>wbRoomScoped($db,1,$customer),403);
deniedRoom(fn()=>wbRoomScoped($db,1,['role'=>'staff','hotel_id'=>0]),403);
$db->guests[1]=2;
deniedRoom(fn()=>wbRoomArchive($db,1,$staff),409);
expectRoom($db->rooms[1]['status']==='available');
deniedRoom(fn()=>wbRoomValidateChange($db,$db->rooms[1],['capacity'=>1]),422);
deniedRoom(fn()=>wbRoomValidateChange($db,$db->rooms[1],['status'=>'maintenance']),409);
wbRoomRemovePhoto($db,1,$staff);expectRoom($db->rooms[1]['image']===null&&$db->guests[1]===2);
$db->guests[1]=0;$db->rooms[1]['status']='occupied';deniedRoom(fn()=>wbRoomArchive($db,1,$manager),409);
$db->rooms[1]['status']='available';wbRoomArchive($db,1,$staff);expectRoom($db->rooms[1]['status']==='inactive'&&isset($db->rooms[1]));
expectRoom($db->rooms[2]['status']==='available');
echo "Room permission/service checks passed: {$count}\n";
