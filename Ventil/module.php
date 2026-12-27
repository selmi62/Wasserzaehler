<?php
require_once __DIR__.'/Logic.php';
class HausWasserVentil extends IPSModule {
 use \WasserzaehlerLogic\WaterMeterLogic;
 public function Create(){
  parent::Create();
  $this->SetVisualizationType(1);
  $this->RegisterPropertyInteger('SourceID',0);
  $this->RegisterPropertyString('Address','');
  $this->RegisterPropertyBoolean('UsePicture',false);
  $this->RegisterPropertyInteger('Picture',0);
  $this->RegisterPropertyInteger('Opacity',75);
  $this->RegisterPropertyBoolean('Control',false);
  $this->RegisterPropertyBoolean('AutoClose',false);
  $this->RegisterPropertyString('FloodSensors','[]');
  $this->RegisterTimer('Abfrage',0,'HHWV_Refresh($_IPS["TARGET"]);');
 }
 public function ApplyChanges(){
  parent::ApplyChanges();
  $this->SetBuffer('pending','');
  foreach($this->GetMessageList() as $i=>$messages)$this->UnregisterMessage($i,VM_UPDATE);
  foreach($this->GetReferenceList() as $i)$this->UnregisterReference($i);
  foreach(['SourceID','Picture'] as $key){
   $ref=$this->ReadPropertyInteger($key);
   if($ref && IPS_ObjectExists($ref))$this->RegisterReference($ref);
  }
  foreach($this->sensors() as $id)if($this->isFlood($id)){
   $this->RegisterReference($id);
   if($this->ReadPropertyBoolean('AutoClose'))$this->RegisterMessage($id,VM_UPDATE);
  }
  $this->SetTimerInterval('Abfrage',15000);
 }
 private function source(){
  $id=$this->ReadPropertyInteger('SourceID');
  if(!$id||!IPS_InstanceExists($id)||IPS_GetInstance($id)['ModuleInfo']['ModuleName']!=='ShellyXT1Device')return 0;
  return IPS_GetProperty($id,'XMODServiceType')==='neo-water-valve-advanced'?$id:0;
 }
 private function address(){
  $ip=trim($this->ReadPropertyString('Address'));
  if(!filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4)||!preg_match('~^(?:10\.|172\.(?:1[6-9]|2[0-9]|3[01])\.|192\.168\.)~D',$ip))
   throw new Exception('Lokale IPv4-Adresse prüfen');
  return $ip;
 }
 private function picture(){
  $id=$this->ReadPropertyInteger('Picture');
  if(!$id||!IPS_MediaExists($id)||IPS_GetMedia($id)['MediaType']!==1)return '';
  try{
   $s=IPS_GetMediaContent($id);
   if(!is_string($s)||strlen($s)>4000000||!preg_match('~^[a-zA-Z0-9+/=]+$~D',$s))return '';
   $b=base64_decode($s,true);
   if(!$b)return '';
   $type=match(true){
    str_starts_with($b,"\xFF\xD8\xFF")=>'jpeg',
    str_starts_with($b,"\x89PNG\r\n\x1a\n")=>'png',
    str_starts_with($b,'RIFF')&&substr($b,8,4)==='WEBP'=>'webp',
    default=>''
   };
   return $type?'data:image/'.$type.';base64,'.$s:'';
  }catch(Throwable $e){return '';}
 }
 private function sensors(){
  $rows=json_decode($this->ReadPropertyString('FloodSensors'),true)?:[];
  return array_unique(array_map(fn($row)=>(int)($row['AlarmID']??0),$rows));
 }
 private function isFlood($id){
  if(!$id||!IPS_VariableExists($id)||IPS_GetVariable($id)['VariableType']!==0)return false;
  $o=IPS_GetObject($id);
  return $o['ObjectIdent']==='flood_0_alarm' && IPS_InstanceExists($o['ParentID']) &&
   IPS_GetInstance($o['ParentID'])['ModuleInfo']['ModuleName']==='ShellyDevice';
 }
 public function MessageSink($TimeStamp,$SenderID,$Message,$Data){
  if($Message===VM_UPDATE && $this->ReadPropertyBoolean('AutoClose') && in_array($SenderID,$this->sensors(),true))
   $this->process('Read','');
 }
 private function rpc($method,$params=[]){
  $body=json_encode(['id'=>81,'method'=>$method,'params'=>(object)$params]);
  $ctx=stream_context_create(['http'=>['method'=>'POST','content'=>$body,'header'=>"Content-Type: application/json\r\nConnection: close",'timeout'=>2,'follow_location'=>0]]);
  $r=json_decode((string)@file_get_contents('http://'.$this->address().'/rpc',false,$ctx),true);
  if(($r['id']??null)!==81 || isset($r['error']) || !array_key_exists('result',$r))throw new Exception('Keine Antwort');
  return $r['result'];
 }
 private function readValve(){
  $id=$this->source();
  if(!$id)throw new Exception('Quelle fehlt');
  $expected=trim(IPS_GetProperty($id,'MQTTTopic'));
  if(!preg_match('/^neowatervalve-[a-f0-9]{12}$/D',$expected)||($this->rpc('Shelly.GetDeviceInfo')['id']??'')!==$expected)throw new Exception('Gerätezuordnung prüfen');
  $r=$this->rpc('Boolean.GetStatus',['id'=>200]);
  if(!is_bool($r['value']??null)||empty($r['last_update_ts']))throw new Exception('Stellung unbekannt');
  return $r;
 }
 private function message($v,$extra=[]){
  $values=[];$ids=[];$last=0;$source=$this->source();
  foreach(['flow_rate','water_pressure','water_temperature','water_consumption'] as $ident){
   $id=$source?@IPS_GetObjectIDByIdent($ident,$source):0;
   $ids[]=$id && IPS_VariableExists($id)?$id:0;
   $t=$id && IPS_VariableExists($id)?IPS_GetVariable($id)['VariableUpdated']:0;
   $last=max($last,$t);
   $values[]=$t?str_replace(['m3','.'],['m³',','],GetValueFormatted($id)):'–';
  }
  $reach=$source?@IPS_GetObjectIDByIdent('Reachable',$source):0;
  $online=$reach && IPS_VariableExists($reach) && IPS_GetVariable($reach)['VariableUpdated']?GetValue($reach):null;
  $stamp=$last?'Messwert · '.date(date('Ymd',$last)===date('Ymd')?'H:i':'d.m. H:i',$last):'Keine Messdaten';
  return json_encode(['state'=>$v,'ids'=>$ids,'control'=>$this->ReadPropertyBoolean('Control'),'values'=>$values,'stamp'=>$stamp,'online'=>$online,'time'=>time()]+$this->protection()+$extra,JSON_INVALID_UTF8_SUBSTITUTE);
 }
 public function GetVisualizationTile(){
  try{$v=$this->readValve()['value'];}catch(Throwable $e){$v=null;}
  $h=file_get_contents(__DIR__.'/module.html');
  $img=$this->ReadPropertyBoolean('UsePicture') && $this->ReadPropertyInteger('Opacity')>0?$this->picture():'';
  return str_replace(['__MODE__','__IMAGE__','__OPACITY__'],[$img?'photo':'theme',$img,max(0,min(100,$this->ReadPropertyInteger('Opacity')))/100],$h).'<script>handleMessage('.json_encode($this->message($v),JSON_HEX_TAG).');</script>';
 }
}
