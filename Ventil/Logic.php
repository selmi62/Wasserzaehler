<?php
namespace WasserzaehlerLogic;
use Throwable;
trait WaterMeterLogic {
 private function protection(){
  if(!$this->ReadPropertyBoolean('AutoClose'))return ['auto'=>false,'alarm'=>false,'guard'=>'Automatik aus'];
  $ids=$this->sensors();$missing=!$ids;$wet=[];
  foreach($ids as $id){
   if(!$this->isFlood($id)||!IPS_GetVariable($id)['VariableUpdated']){$missing=true;continue;}
   if(GetValueBoolean($id))$wet[]=IPS_GetName($id);
  }
  return ['auto'=>true,'alarm'=>(bool)$wet,'guard'=>$wet?'Wasseralarm · '.implode(', ',$wet):
   ($missing?'Melder prüfen':'Automatik an · '.count($ids).' Melder')];
 }
 public function Refresh(){ $this->process('Read',''); }
 public function RequestAction($Ident,$Value){
  if(in_array($Ident,['Ask','Confirm','Cancel'],true)&&is_string($Value))$this->process($Ident,$Value);
 }
 private function process($action,$input){
  $key='HHWV'.$this->InstanceID;
  if(!IPS_SemaphoreEnter($key,1000))return;
  try{
   $p=json_decode($this->GetBuffer('pending'),true);
   if($action==='Cancel'){
    if($p && $p['token']===$input)$this->SetBuffer('pending','');
    return;
   }
   if($action==='Confirm'){
    if(!$p || $input!==$p['token'])return;
    $this->SetBuffer('pending','');
   }
   $r=$this->readValve();$v=$r['value'];$extra=[];
   if($this->protection()['alarm']){
    $this->SetBuffer('pending','');
    if($v && time()-(int)$this->GetBuffer('lastClose')>=30){
     $this->SetBuffer('lastClose',(string)time());
     $this->rpc('Boolean.Set',['id'=>200,'value'=>false]);
     $v=$this->readValve()['value'];
    }
    $extra=['notice'=>$v?'Schliessung nicht bestätigt':'Öffnen gesperrt'];
   }elseif($action!=='Read'&&!$this->ReadPropertyBoolean('Control')){
    $this->SetBuffer('pending','');
    $extra=['notice'=>'Nur Anzeige'];
   }elseif($action==='Ask'){
    if(!preg_match('/^(open|close):[a-z0-9]{10,40}$/D',$input))return;
    $this->SetBuffer('pending','');
    if(($v?'close':'open')===explode(':',$input)[0]){
     $token=bin2hex(random_bytes(16));
     $this->SetBuffer('pending',json_encode(['token'=>$token,'at'=>microtime(true),'r'=>$r]));
     $extra=['ask'=>$input,'token'=>$token];
    }else $extra=['notice'=>'Stellung geändert. Bitte neu prüfen.'];
   }elseif($action==='Confirm'){
    $age=microtime(true)-$p['at'];
    if(!$this->ReadPropertyBoolean('Control') || (!$v && $this->protection()['alarm']) || $age<1 || $age>20 || $p['r']['value']!==$v || $p['r']['last_update_ts']!==$r['last_update_ts']){
     $extra=['notice'=>'Nicht geschaltet. Bitte neu prüfen.'];
    }else{
     $this->UpdateVisualizationValue($this->message(null,['notice'=>'Ventil wird gestellt …']));
     $this->rpc('Boolean.Set',['id'=>200,'value'=>!$v]);
     $target=!$v;
     $v=$this->readValve()['value'];
     $extra=['notice'=>$v===$target?'Shelly meldet '.($v?'offen':'geschlossen'):'Stellung noch nicht bestätigt'];
    }
   }
   $this->UpdateVisualizationValue($this->message($v,$extra));
  }catch(Throwable $e){
   $this->SetBuffer('pending','');
   $this->UpdateVisualizationValue($this->message(null,['notice'=>'Stellung unbekannt']));
  }finally{IPS_SemaphoreLeave($key);}
 }

}
