<?php
// Eigenständiger CLI-Test mit simuliertem Ventil. Kein Netzwerk, kein Symcon erforderlich.
namespace WasserzaehlerLogic;
use Exception;
use Throwable;
function IPS_SemaphoreEnter($key,$timeout){return true;}
function IPS_SemaphoreLeave($key){}
function IPS_GetVariable($id){return ['VariableUpdated'=>1];}
function IPS_GetName($id){return 'Testmelder';}
function GetValueBoolean($id){return $GLOBALS['wet'];}
function check($value,$name){if(!$value)throw new Exception($name);}
class FakeDevice {
    public $InstanceID=1,$open=true,$auto=false,$manual=false,$sent=[],$buf=[],$stamp=5;
    function ReadPropertyBoolean($key){return $key==='AutoClose'?$this->auto:$this->manual;}
    function sensors(){return [1];}
    function isFlood($id){return true;}
    function GetBuffer($key){return $this->buf[$key]??'';}
    function SetBuffer($key,$value){$this->buf[$key]=$value;}
    function readValve(){return ['value'=>$this->open,'last_update_ts'=>$this->stamp];}
    function rpc($method,$args){$this->sent[]=$args['value'];$this->open=$args['value'];}
    function message($state,$extra=[]){return $extra;}
    function UpdateVisualizationValue($message){}
}
require_once __DIR__.'/../Ventil/Logic.php';
class TestValve extends FakeDevice { use WaterMeterLogic; }
$x=new TestValve();
$GLOBALS['wet']=true;
$x->Refresh();
$x->RequestAction('Ask','close:123456789012');
check(!$x->sent&&!$x->GetBuffer('pending'),'default');
$x->manual=true;
$x->auto=true;
$GLOBALS['wet']=false;
$x->RequestAction('Ask','close:123456789012');
$p=json_decode($x->GetBuffer('pending'),true);
check(isset($p['token'])&&!$x->sent,'confirmation required');
$x->RequestAction('Cancel',$p['token']);
$x->RequestAction('Confirm',$p['token']);
check(!$x->sent,'cancel');
$x->RequestAction('Ask','close:123456789012');
$GLOBALS['wet']=true;
$x->Refresh();
check($x->sent===[false]&&!$x->GetBuffer('pending'),'automatic close');
$x->RequestAction('Ask','open:123456789012');
check(!$x->GetBuffer('pending'),'alarm lock');
$GLOBALS['wet']=false;
$x->Refresh();
check(!$x->open&&$x->sent===[false],'no automatic opening');
echo "OK\n";
